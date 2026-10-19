export type AreaKind = 'rect' | 'rounded' | 'ellipse' | 'polygon' | 'arc' | 'pen' | 'svg';

export interface AreaParams {
  kind: AreaKind;
  radius?: number;
  sides?: number;
  bend?: number;
  smooth?: boolean;
  /** Normalised points (0..1 of the area box) for pen shapes. */
  points?: [number, number][];
  /** Raw SVG path data normalised into the box for pasted shapes. */
  d?: string;
}

export interface Area {
  key: string;
  viewId: string;
  name: string;
  widthMm: number;
  heightMm: number;
  bleedMm: number;
  safeMm: number;
  targetDpi: number;
  shape: 'rect' | 'ellipse' | 'path';
  path: string | null;
  params: AreaParams;
  methods: string[];
  mockup: { x: number; y: number; w: number; h: number; rotation?: number };
}

export interface View {
  id: string;
  name: string;
}

export interface LayerImage {
  role: string;
  view: string;
  url: string;
  src: string;
}

export interface Colorway {
  name: string;
  hex: string;
}

export interface TemplateData {
  id: number;
  name: string;
  category: string;
  views: View[];
  layers: LayerImage[];
  areas: Area[];
  colorways: Colorway[];
  physical: { width_mm?: number; height_mm?: number };
  methods: string[];
}

const K = 0.552284749831;

function n(v: number): string {
  return String(Math.round(v * 1000) / 1000);
}

/** Path data in millimetres for a shape inside a w by h box. Rect returns null (writers use the box). */
export function areaPath(params: AreaParams, w: number, h: number): string | null {
  switch (params.kind) {
    case 'rect':
      return null;
    case 'rounded': {
      const r = Math.max(0, Math.min(params.radius ?? 10, w / 2, h / 2));
      const k = K * r;
      return `M${n(r)} 0 L${n(w - r)} 0 C${n(w - r + k)} 0 ${n(w)} ${n(r - k)} ${n(w)} ${n(r)} L${n(w)} ${n(h - r)} C${n(w)} ${n(h - r + k)} ${n(w - r + k)} ${n(h)} ${n(w - r)} ${n(h)} L${n(r)} ${n(h)} C${n(r - k)} ${n(h)} 0 ${n(h - r + k)} 0 ${n(h - r)} L0 ${n(r)} C0 ${n(r - k)} ${n(r - k)} 0 ${n(r)} 0 Z`;
    }
    case 'ellipse': {
      const rx = w / 2;
      const ry = h / 2;
      const cx = rx;
      const cy = ry;
      return `M${n(cx + rx)} ${n(cy)} C${n(cx + rx)} ${n(cy + ry * K)} ${n(cx + rx * K)} ${n(cy + ry)} ${n(cx)} ${n(cy + ry)} C${n(cx - rx * K)} ${n(cy + ry)} ${n(cx - rx)} ${n(cy + ry * K)} ${n(cx - rx)} ${n(cy)} C${n(cx - rx)} ${n(cy - ry * K)} ${n(cx - rx * K)} ${n(cy - ry)} ${n(cx)} ${n(cy - ry)} C${n(cx + rx * K)} ${n(cy - ry)} ${n(cx + rx)} ${n(cy - ry * K)} ${n(cx + rx)} ${n(cy)} Z`;
    }
    case 'polygon': {
      const sides = Math.max(3, Math.min(24, Math.round(params.sides ?? 6)));
      const pts: string[] = [];
      for (let i = 0; i < sides; i++) {
        const a = -Math.PI / 2 + (i * 2 * Math.PI) / sides;
        pts.push(`${i ? 'L' : 'M'}${n(w / 2 + (w / 2) * Math.cos(a))} ${n(h / 2 + (h / 2) * Math.sin(a))}`);
      }
      return pts.join(' ') + ' Z';
    }
    case 'arc': {
      // A band whose top and bottom edges bow by "bend" (-1 .. 1). Positive bends downwards like a chest arch.
      const bend = Math.max(-1, Math.min(1, params.bend ?? 0.4));
      const depth = bend * h * 0.5;
      const top = depth > 0 ? 0 : -depth;
      const bottom = depth > 0 ? h - depth : h;
      const cy1 = top + depth * 1.333;
      const cy2 = bottom + depth * 1.333;
      return `M0 ${n(top)} C${n(w / 3)} ${n(cy1)} ${n((2 * w) / 3)} ${n(cy1)} ${n(w)} ${n(top)} L${n(w)} ${n(bottom)} C${n((2 * w) / 3)} ${n(cy2)} ${n(w / 3)} ${n(cy2)} 0 ${n(bottom)} Z`;
    }
    case 'pen': {
      const pts = (params.points ?? []).map(([x, y]) => [x * w, y * h] as [number, number]);
      if (pts.length < 3) return null;
      if (!params.smooth) return pts.map(([x, y], i) => `${i ? 'L' : 'M'}${n(x)} ${n(y)}`).join(' ') + ' Z';
      return smoothClosed(pts);
    }
    case 'svg':
      return params.d ? fitPath(params.d, w, h) : null;
    default:
      return null;
  }
}

/** Closed Catmull-Rom spline converted to cubic Beziers. */
function smoothClosed(p: [number, number][]): string {
  const len = p.length;
  let d = `M${n(p[0]![0])} ${n(p[0]![1])}`;
  for (let i = 0; i < len; i++) {
    const p0 = p[(i - 1 + len) % len]!;
    const p1 = p[i]!;
    const p2 = p[(i + 1) % len]!;
    const p3 = p[(i + 2) % len]!;
    const c1x = p1[0] + (p2[0] - p0[0]) / 6;
    const c1y = p1[1] + (p2[1] - p0[1]) / 6;
    const c2x = p2[0] - (p3[0] - p1[0]) / 6;
    const c2y = p2[1] - (p3[1] - p1[1]) / 6;
    d += ` C${n(c1x)} ${n(c1y)} ${n(c2x)} ${n(c2y)} ${n(p2[0])} ${n(p2[1])}`;
  }
  return d + ' Z';
}

/** Parses absolute M/L/C/Q/Z path data (relative commands are converted) and scales it into a w by h box. */
export function fitPath(d: string, w: number, h: number): string | null {
  const tokens = d.match(/[MLCQZmlcqzHhVv]|-?\d*\.?\d+(?:e-?\d+)?/g);
  if (!tokens) return null;
  const segs: { cmd: string; v: number[] }[] = [];
  let cmd = '';
  let cx = 0;
  let cy = 0;
  let i = 0;
  const num = (): number => parseFloat(tokens[i++] ?? '0');
  while (i < tokens.length) {
    const t = tokens[i]!;
    if (/[A-Za-z]/.test(t)) {
      cmd = t;
      i++;
      if (cmd === 'Z' || cmd === 'z') { segs.push({ cmd: 'Z', v: [] }); continue; }
    }
    const rel = cmd === cmd.toLowerCase();
    const up = cmd.toUpperCase();
    if (up === 'M' || up === 'L') {
      const x = num() + (rel ? cx : 0);
      const y = num() + (rel ? cy : 0);
      segs.push({ cmd: up === 'M' && segs.length && segs[segs.length - 1]!.cmd !== 'Z' ? 'L' : up, v: [x, y] });
      cx = x; cy = y;
      if (up === 'M') cmd = rel ? 'l' : 'L';
    } else if (up === 'H') { const x = num() + (rel ? cx : 0); segs.push({ cmd: 'L', v: [x, cy] }); cx = x; }
    else if (up === 'V') { const y = num() + (rel ? cy : 0); segs.push({ cmd: 'L', v: [cx, y] }); cy = y; }
    else if (up === 'C') {
      const v = [num(), num(), num(), num(), num(), num()].map((val, k) => val + (rel ? (k % 2 ? cy : cx) : 0));
      segs.push({ cmd: 'C', v }); cx = v[4]!; cy = v[5]!;
    } else if (up === 'Q') {
      const qx = num() + (rel ? cx : 0), qy = num() + (rel ? cy : 0), x = num() + (rel ? cx : 0), y = num() + (rel ? cy : 0);
      segs.push({ cmd: 'C', v: [cx + (2 / 3) * (qx - cx), cy + (2 / 3) * (qy - cy), x + (2 / 3) * (qx - x), y + (2 / 3) * (qy - y), x, y] }); cx = x; cy = y;
    } else { i++; }
  }
  const xs = segs.flatMap((s) => s.v.filter((_, k) => k % 2 === 0));
  const ys = segs.flatMap((s) => s.v.filter((_, k) => k % 2 === 1));
  if (!xs.length) return null;
  const minX = Math.min(...xs), maxX = Math.max(...xs), minY = Math.min(...ys), maxY = Math.max(...ys);
  const sx = w / Math.max(1e-6, maxX - minX);
  const sy = h / Math.max(1e-6, maxY - minY);
  return segs.map((s) => (s.cmd === 'Z' ? 'Z' : s.cmd + s.v.map((val, k) => n(k % 2 ? (val - minY) * sy : (val - minX) * sx)).join(' '))).join(' ');
}

/** Recomputes shape and path from params, keeping the record consistent. */
export function syncShape(area: Area): void {
  const kind = area.params.kind;
  if (kind === 'rect') { area.shape = 'rect'; area.path = null; return; }
  if (kind === 'ellipse') { area.shape = 'ellipse'; area.path = null; return; }
  const d = areaPath(area.params, area.widthMm, area.heightMm);
  if (!d) { area.shape = 'rect'; area.path = null; return; }
  area.shape = 'path';
  area.path = d;
}

/** The store's Default DPI (Settings, Print output), passed in the admin script data. */
function defaultDpi(): number {
  const dpi = Number((window as unknown as { VisuaroAdmin?: { defaultDpi?: number } }).VisuaroAdmin?.defaultDpi);
  return dpi >= 36 ? dpi : 300;
}

export function newArea(viewId: string, name: string): Area {
  return { key: `area-${Date.now().toString(36)}`, viewId, name, widthMm: 200, heightMm: 250, bleedMm: 0, safeMm: 3, targetDpi: defaultDpi(), shape: 'rect', path: null, params: { kind: 'rect' }, methods: [], mockup: { x: 0.3, y: 0.25, w: 0.4, h: 0.5 } };
}

/** Payload shape expected by POST /templates/{id}/print-areas. */
export function toPayload(areas: Area[]): unknown[] {
  return areas.map((a) => ({ id: a.key, view: a.viewId, name: a.name, shape: a.shape, path: a.path, params: a.params, bounds_mm: { w: a.widthMm, h: a.heightMm }, bleed_mm: a.bleedMm, safe_mm: a.safeMm, target_dpi: a.targetDpi, mockup: a.mockup, print_methods: a.methods }));
}
