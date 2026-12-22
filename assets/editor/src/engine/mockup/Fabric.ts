/**
 * Pixel maths for product photos: how strongly folds show when the product
 * is recoloured, and the light and shade that falls across a printed design.
 * Pure functions on plain arrays, no canvas, so they can be tested alone.
 */

export interface Relief {
  /** The product's own middle brightness, 0 to 255. */
  mid: number;
  /** How much a brightness step is amplified. High for evenly lit white products, low for contrasty photos. */
  gain: number;
}

const MAX_GAIN = 3.2;
const MIN_GAIN = 1.1;
/** Average distance from the middle brightness up to which folds count as faint. */
const FAINT = 10;

/** Middle brightness and fold gain of the pixels a mask covers (all pixels without a mask). */
export function measureRelief(luma: Float32Array, mask: Uint8Array | null = null): Relief {
  const bins = new Uint32Array(256);
  let count = 0;
  for (let i = 0; i < luma.length; i++) {
    if (mask && mask[i]! < 200) continue;
    bins[Math.max(0, Math.min(255, Math.round(luma[i]!)))]!++;
    count++;
  }
  if (!count) return { mid: 128, gain: MIN_GAIN };
  let mid = 0;
  for (let seen = 0; mid < 255; mid++) {
    seen += bins[mid]!;
    if (seen * 2 >= count) break;
  }
  let spread = 0;
  for (let v = 0; v < 256; v++) spread += Math.abs(v - mid) * bins[v]!;
  spread /= count;
  return { mid, gain: Math.max(MIN_GAIN, Math.min(MAX_GAIN, (MAX_GAIN * FAINT) / Math.max(FAINT, spread))) };
}

export interface Rgb { r: number; g: number; b: number }

const lumaOf = (c: Rgb): number => 0.2126 * c.r + 0.7152 * c.g + 0.0722 * c.b;

/** A white product keeps its photo when white is chosen: repainting it could only lose detail. */
export function keepsPhoto(target: Rgb, relief: Relief): boolean {
  return lumaOf(target) >= 250 && relief.mid >= 215;
}

/** Repaints the masked pixels of an RGBA buffer in the target colour, keeping folds, seams and highlights. */
export function recolorPixels(px: Uint8ClampedArray, luma: Float32Array, mask: Uint8Array, relief: Relief, target: Rgb): void {
  const light = lumaOf(target) / 255;
  const gain = Math.max(MIN_GAIN, relief.gain * (1 - 0.44 * light));
  const lift = 0.55 + 0.6 * (1 - light);
  for (let i = 0, p = 0; i < luma.length; i++, p += 4) {
    if (!mask[i]) continue;
    const d = ((luma[i]! - relief.mid) / 255) * gain;
    const shade = d < 0 ? Math.exp(d) : 1;
    const shine = d > 0 ? Math.min(0.35, d * lift) : 0;
    const a = mask[i]! / 255;
    const mix = (from: number, to: number): number => {
      const c = to * shade;
      return from * (1 - a) + (c + (255 - c) * shine) * a;
    };
    px[p] = mix(px[p]!, target.r);
    px[p + 1] = mix(px[p + 1]!, target.g);
    px[p + 2] = mix(px[p + 2]!, target.b);
  }
}

/** The same folds as a see-through overlay for the printed design: black where the product is in shade, white where it catches light. */
export function shadePixels(luma: Float32Array, relief: Relief): Uint8ClampedArray {
  const out = new Uint8ClampedArray(luma.length * 4);
  const gain = relief.gain * 0.8;
  for (let i = 0, p = 0; i < luma.length; i++, p += 4) {
    const d = ((luma[i]! - relief.mid) / 255) * gain;
    if (d < 0) {
      out[p + 3] = Math.min(0.7, 1 - Math.exp(d)) * 255;
    } else {
      out[p] = out[p + 1] = out[p + 2] = 255;
      out[p + 3] = Math.min(0.22, d * 0.6) * 255;
    }
  }
  return out;
}

/** Two pass box blur in place, so grain and weave do not turn into noise. */
export function soften(values: Float32Array, width: number, height: number, radius: number): Float32Array {
  const r = Math.max(0, Math.round(radius));
  if (!r) return values;
  const line = new Float32Array(Math.max(width, height));
  const pass = (start: number, step: number, n: number): void => {
    let sum = 0;
    for (let i = -r; i <= r; i++) sum += values[start + Math.max(0, Math.min(n - 1, i)) * step]!;
    for (let i = 0; i < n; i++) {
      line[i] = sum / (2 * r + 1);
      sum += values[start + Math.min(n - 1, i + r + 1) * step]! - values[start + Math.max(0, i - r) * step]!;
    }
    for (let i = 0; i < n; i++) values[start + i * step] = line[i]!;
  };
  for (let y = 0; y < height; y++) pass(y * width, 1, width);
  for (let x = 0; x < width; x++) pass(x, width, height);
  return values;
}
