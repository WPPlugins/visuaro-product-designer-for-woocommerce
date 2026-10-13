/**
 * Automatic garment mask for product photos (JPEG or opaque PNG) without a
 * colour mask. The fabric colour is sampled inside the print area, which the
 * merchant places on the garment; the main colour cluster there is the fabric
 * (a printed logo is a minority). The region then grows outward through
 * pixels of similar chroma and brightness and stops at sharp edges, so skin,
 * hair and background stay untouched while folds and shadows are included.
 * Shadowed skin can share the fabric's hue, so pixels must also match the
 * fabric's saturation for their brightness. A light neutral product on a
 * similar background (a white mug on white) cannot be told apart by colour,
 * so there the background is flooded in from the image border instead and
 * the product is whatever is left around the print area. Small holes inside
 * the product (buttons, an existing logo) are filled; large background
 * coloured openings ringed by a clear edge (a mug handle) stay background.
 * The outline is smoothed and feathered.
 */

/** Rectangle in fractions (0..1) of the image. */
export interface SeedRect { x: number; y: number; w: number; h: number }

export interface GarmentMaskOptions {
  /** 1 is the default; higher grows further across shading, lower stays tighter. */
  tolerance?: number;
}

export interface GarmentMaskResult {
  /** Soft coverage per pixel, 0 to 255. */
  mask: Uint8Array;
  /** Share of the image covered, 0 to 1. */
  coverage: number;
}

/**
 * @param px RGBA pixels (ImageData.data).
 * @returns Null when no plausible garment region was found (callers fall back to another method).
 */
export function detectGarment(px: Uint8ClampedArray, width: number, height: number, seed: SeedRect, options: GarmentMaskOptions = {}): GarmentMaskResult | null {
  const tolerance = options.tolerance ?? 1;
  const n = width * height;
  if (n < 16 || px.length < n * 4) return null;
  const Y = new Float32Array(n);
  const U = new Float32Array(n);
  const V = new Float32Array(n);
  for (let i = 0, p = 0; i < n; i++, p += 4) {
    const r = px[p]!;
    const g = px[p + 1]!;
    const b = px[p + 2]!;
    Y[i] = 0.299 * r + 0.587 * g + 0.114 * b;
    U[i] = -0.1687 * r - 0.3313 * g + 0.5 * b;
    V[i] = 0.5 * r - 0.4187 * g - 0.0813 * b;
  }
  // Smooth fabric texture and JPEG noise so the edge test sees shapes, not weave.
  for (const channel of [Y, U, V]) boxBlur(channel, width, height);

  const x0 = clamp(Math.floor(seed.x * width), 0, width - 1);
  const y0 = clamp(Math.floor(seed.y * height), 0, height - 1);
  const x1 = clamp(Math.ceil((seed.x + seed.w) * width), x0 + 1, width);
  const y1 = clamp(Math.ceil((seed.y + seed.h) * height), y0 + 1, height);
  const step = Math.max(1, Math.floor(Math.sqrt(((x1 - x0) * (y1 - y0)) / 6000)));
  const bins = new Map<number, number[]>();
  for (let y = y0; y < y1; y += step) {
    for (let x = x0; x < x1; x += step) {
      const i = y * width + x;
      const key = ((Math.round(U[i]! / 10) + 64) * 256 + Math.round(V[i]! / 10) + 64) * 16 + Math.floor(Y[i]! / 40);
      const list = bins.get(key);
      if (list) list.push(i); else bins.set(key, [i]);
    }
  }
  let fabric: number[] = [];
  for (const list of bins.values()) if (list.length > fabric.length) fabric = list;
  if (fabric.length === 0) return null;
  const bg = borderColour(Y, U, V, width, height);
  const refY = median(fabric.map((i) => Y[i]!));
  const refU = median(fabric.map((i) => U[i]!));
  const refV = median(fabric.map((i) => V[i]!));
  const neutral = Math.hypot(refU, refV) < 12;
  const chromaTol = (neutral ? 9 : 14 + Math.hypot(refU, refV) * 0.2) * tolerance;
  const lo = neutral ? refY * 0.6 - 8 * tolerance : refY * 0.35 - 6 * tolerance;
  const hi = neutral ? refY * 1.3 + 14 * tolerance : refY * 1.9 + 30 * tolerance;
  const stepMax = (neutral ? 14 : 24) * tolerance;
  // Saturation for the brightness: fabric folds scale colour and light together, while shadowed skin of a similar hue is far less saturated.
  const refRatio = Math.hypot(refU, refV) / (refY + 25);
  const ratioTol = Math.max(0.12, refRatio * 0.45) * tolerance;
  const accept = (i: number): boolean => {
    if (Y[i]! < lo || Y[i]! > hi || Math.hypot(U[i]! - refU, V[i]! - refV) > chromaTol) return false;
    return neutral || Math.abs(Math.hypot(U[i]!, V[i]!) / (Y[i]! + 25) - refRatio) <= ratioTol;
  };

  const queue = new Int32Array(n);
  const bgLike = (i: number): boolean => Math.abs(Y[i]! - bg.y) <= 6 && Math.hypot(U[i]! - bg.u, V[i]! - bg.v) <= 6;
  const lightOnLight = neutral && Math.hypot(bg.u, bg.v) < 12 && refY <= bg.y + 20 && refY >= bg.y - 90;
  // Flat photo backgrounds are nearly exact; a strict test keeps near white highlights on the product.
  const bgExact = (i: number): boolean => Math.abs(Y[i]! - bg.y) <= 1.5 && Math.hypot(U[i]! - bg.u, V[i]! - bg.v) <= 3;
  const region = lightOnLight ? objectRegion(width, height, fabric, bgExact, queue) : new Uint8Array(n);
  let head = 0;
  let tail = 0;
  for (const i of lightOnLight ? [] : fabric) {
    if (!region[i] && accept(i)) {
      region[i] = 1;
      queue[tail++] = i;
    }
  }
  while (head < tail) {
    const i = queue[head++]!;
    const x = i % width;
    const neighbours = [x > 0 ? i - 1 : -1, x < width - 1 ? i + 1 : -1, i - width, i + width];
    for (const j of neighbours) {
      if (j < 0 || j >= n || region[j] || !accept(j)) continue;
      if (bgLike(j) && !bgLike(i)) continue;
      if (Math.abs(Y[j]! - Y[i]!) + 1.5 * (Math.abs(U[j]! - U[i]!) + Math.abs(V[j]! - V[i]!)) > stepMax) continue;
      region[j] = 1;
      queue[tail++] = j;
    }
  }
  // On light-on-light photos the product edge fades into the background, so any large background patch counts as an opening.
  fillHoles(region, width, height, queue, (i) => Math.abs(Y[i]! - bg.y) + Math.hypot(U[i]! - bg.u, V[i]! - bg.v), (i) => Math.abs(Y[i]! - bg.y), lightOnLight ? 0 : 18, lightOnLight ? 0.01 : 0.002);
  if (lightOnLight) closeRegion(region, width, height, Math.max(2, Math.round(Math.max(width, height) / 100)));
  // Small or heavily compressed photos have blocky edges; smooth and feather more on those.
  const softness = Math.max(0, Math.round((1600 - Math.max(width, height)) / 350));
  smoothRegion(region, width, height, 2 + softness);
  let count = 0;
  for (let i = 0; i < n; i++) count += region[i]!;
  if (count < n * 0.003 || count > n * 0.97) return null;
  const mask = new Uint8Array(n);
  for (let i = 0; i < n; i++) mask[i] = region[i]! * 255;
  featherMask(mask, width, height, 2 + Math.ceil(softness / 2));
  return { mask, coverage: count / n };
}

/**
 * Fills enclosed gaps in the region. Small gaps (buttons, logo letters) and
 * gaps that fade smoothly into the product (highlights) are filled; a large
 * gap that looks like the background and is ringed by a clear edge (a handle
 * opening) is left out.
 */
function fillHoles(region: Uint8Array, width: number, height: number, queue: Int32Array, bgDistance: (i: number) => number, edgeContrast: (i: number) => number, edgeMin: number, minShare: number): void {
  const n = width * height;
  const outside = new Uint8Array(n);
  let head = 0;
  let tail = 0;
  const push = (i: number): void => {
    if (!region[i] && !outside[i]) {
      outside[i] = 1;
      queue[tail++] = i;
    }
  };
  for (let x = 0; x < width; x++) { push(x); push(n - 1 - x); }
  for (let y = 0; y < height; y++) { push(y * width); push(y * width + width - 1); }
  while (head < tail) {
    const i = queue[head++]!;
    const x = i % width;
    if (x > 0) push(i - 1);
    if (x < width - 1) push(i + 1);
    if (i >= width) push(i - width);
    if (i + width < n) push(i + width);
  }
  const seen = new Uint8Array(n);
  const minSize = n * minShare;
  for (let start = 0; start < n; start++) {
    if (region[start] || outside[start] || seen[start]) continue;
    head = 0;
    tail = 0;
    queue[tail++] = start;
    seen[start] = 1;
    let distance = 0;
    let edge = 0;
    let edges = 0;
    while (head < tail) {
      const i = queue[head++]!;
      distance += bgDistance(i);
      const x = i % width;
      for (const j of [x > 0 ? i - 1 : -1, x < width - 1 ? i + 1 : -1, i >= width ? i - width : -1, i + width < n ? i + width : -1]) {
        if (j < 0) continue;
        if (region[j]) {
          edge += edgeContrast(j);
          edges++;
        } else if (!seen[j] && !outside[j]) {
          seen[j] = 1;
          queue[tail++] = j;
        }
      }
    }
    const opening = tail >= minSize && distance / tail < 12 && edges > 0 && edge / edges >= edgeMin;
    if (!opening) {
      for (let k = 0; k < tail; k++) region[queue[k]!] = 1;
    }
  }
}

/**
 * Light product on a light background: flood the background from the border
 * through background coloured pixels, then keep the remaining object that
 * touches the print area.
 */
function objectRegion(width: number, height: number, seeds: number[], bgLike: (i: number) => boolean, queue: Int32Array): Uint8Array {
  const n = width * height;
  const background = new Uint8Array(n);
  let head = 0;
  let tail = 0;
  const flood = (i: number): void => {
    if (!background[i] && bgLike(i)) {
      background[i] = 1;
      queue[tail++] = i;
    }
  };
  for (let x = 0; x < width; x++) { flood(x); flood(n - 1 - x); }
  for (let y = 0; y < height; y++) { flood(y * width); flood(y * width + width - 1); }
  while (head < tail) {
    const i = queue[head++]!;
    const x = i % width;
    if (x > 0) flood(i - 1);
    if (x < width - 1) flood(i + 1);
    if (i >= width) flood(i - width);
    if (i + width < n) flood(i + width);
  }
  const region = new Uint8Array(n);
  head = 0;
  tail = 0;
  for (const i of seeds) {
    if (!background[i] && !bgLike(i) && !region[i]) {
      region[i] = 1;
      queue[tail++] = i;
    }
  }
  while (head < tail) {
    const i = queue[head++]!;
    const x = i % width;
    for (const j of [x > 0 ? i - 1 : -1, x < width - 1 ? i + 1 : -1, i - width, i + width]) {
      if (j >= 0 && j < n && !region[j] && !background[j] && !bgLike(j)) {
        region[j] = 1;
        queue[tail++] = j;
      }
    }
  }
  return region;
}

/** Median colour of the image border, the usual product photo background. */
function borderColour(Y: Float32Array, U: Float32Array, V: Float32Array, width: number, height: number): { y: number; u: number; v: number } {
  const picks: number[] = [];
  const step = Math.max(1, Math.floor((width + height) / 400));
  for (let x = 0; x < width; x += step) picks.push(x, (height - 1) * width + x);
  for (let y = 0; y < height; y += step) picks.push(y * width, y * width + width - 1);
  return { y: median(picks.map((i) => Y[i]!)), u: median(picks.map((i) => U[i]!)), v: median(picks.map((i) => V[i]!)) };
}

/** Morphological closing (dilate, then erode): fills thin streaks inside the outline, never openings wider than 2r. */
function closeRegion(region: Uint8Array, width: number, height: number, r: number): void {
  const closed = morph(morph(morph(morph(region, width, height, r, true, false), width, height, r, false, false), width, height, r, true, true), width, height, r, false, true);
  region.set(closed);
}

/** One separable pass of a binary square dilation (any set) or erosion (all set; outside the image counts as set). */
function morph(src: Uint8Array, width: number, height: number, r: number, horizontal: boolean, erode: boolean): Uint8Array {
  const out = new Uint8Array(src.length);
  const len = horizontal ? width : height;
  const lines = horizontal ? height : width;
  const prefix = new Int32Array(len + 1);
  for (let line = 0; line < lines; line++) {
    for (let k = 0; k < len; k++) prefix[k + 1] = prefix[k]! + src[horizontal ? line * width + k : k * width + line]!;
    for (let k = 0; k < len; k++) {
      const a = Math.max(0, k - r);
      const b = Math.min(len - 1, k + r);
      const ones = prefix[b + 1]! - prefix[a]!;
      out[horizontal ? line * width + k : k * width + line] = erode ? (ones === b - a + 1 ? 1 : 0) : (ones > 0 ? 1 : 0);
    }
  }
  return out;
}

/** Majority smoothing of the 0/1 region, removing the stair steps block compression leaves on edges. */
function smoothRegion(region: Uint8Array, width: number, height: number, passes: number): void {
  const f = Float32Array.from(region);
  for (let p = 0; p < passes; p++) boxBlur(f, width, height);
  for (let i = 0; i < region.length; i++) region[i] = f[i]! >= 0.5 ? 1 : 0;
}

/** Repeated 3x3 box passes on the 0/255 mask: a soft edge a few pixels wide. */
function featherMask(mask: Uint8Array, width: number, height: number, passes: number): void {
  const f = Float32Array.from(mask);
  for (let p = 0; p < passes; p++) boxBlur(f, width, height);
  for (let i = 0; i < mask.length; i++) mask[i] = Math.round(f[i]!);
}

function boxBlur(a: Float32Array, width: number, height: number): void {
  const tmp = new Float32Array(a.length);
  for (let y = 0; y < height; y++) {
    const row = y * width;
    for (let x = 0; x < width; x++) {
      const l = x > 0 ? a[row + x - 1]! : a[row + x]!;
      const r = x < width - 1 ? a[row + x + 1]! : a[row + x]!;
      tmp[row + x] = (l + a[row + x]! + r) / 3;
    }
  }
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      const i = y * width + x;
      const u = y > 0 ? tmp[i - width]! : tmp[i]!;
      const d = y < height - 1 ? tmp[i + width]! : tmp[i]!;
      a[i] = (u + tmp[i]! + d) / 3;
    }
  }
}

function median(values: number[]): number {
  values.sort((p, q) => p - q);
  return values[Math.floor(values.length / 2)] ?? 0;
}

function clamp(v: number, lo: number, hi: number): number {
  return Math.max(lo, Math.min(hi, v));
}
