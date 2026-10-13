import type { ShapeLayer } from '../../types/document';

const n = (v: number): string => (Math.round(v * 1000) / 1000).toString();
const K = 0.552284749831;

/** SVG path data for a shape layer in its local (0,0)-(w,h) box. Mirrors the PHP ShapeFactory exactly. */
export function shapePath(layer: Pick<ShapeLayer, 'shape' | 'width' | 'height' | 'cornerRadius' | 'sides' | 'innerRadius'>): string {
  const w = Math.max(0, layer.width);
  const h = Math.max(0, layer.height);
  switch (layer.shape) {
    case 'ellipse':
      return ellipse(w, h);
    case 'triangle':
      return `M${n(w / 2)} 0 L${n(w)} ${n(h)} L0 ${n(h)} Z`;
    case 'polygon':
      return polygon(w, h, Math.max(3, layer.sides));
    case 'star':
      return star(w, h, Math.max(3, layer.sides), layer.innerRadius);
    case 'line':
      return `M0 ${n(h / 2)} L${n(w)} ${n(h / 2)}`;
    case 'arrow':
      return arrow(w, h);
    case 'heart':
      return heart(w, h);
    default:
      return rect(w, h, layer.cornerRadius);
  }
}

export function rect(w: number, h: number, radius: number): string {
  const r = Math.min(radius, w / 2, h / 2);
  if (r <= 0) return `M0 0 L${n(w)} 0 L${n(w)} ${n(h)} L0 ${n(h)} Z`;
  const k = K * r;
  return [
    `M${n(r)} 0`,
    `L${n(w - r)} 0`,
    `C${n(w - r + k)} 0 ${n(w)} ${n(r - k)} ${n(w)} ${n(r)}`,
    `L${n(w)} ${n(h - r)}`,
    `C${n(w)} ${n(h - r + k)} ${n(w - r + k)} ${n(h)} ${n(w - r)} ${n(h)}`,
    `L${n(r)} ${n(h)}`,
    `C${n(r - k)} ${n(h)} 0 ${n(h - r + k)} 0 ${n(h - r)}`,
    `L0 ${n(r)}`,
    `C0 ${n(r - k)} ${n(r - k)} 0 ${n(r)} 0 Z`,
  ].join(' ');
}

export function ellipse(w: number, h: number): string {
  const rx = w / 2;
  const ry = h / 2;
  const kx = K * rx;
  const ky = K * ry;
  return [
    `M${n(rx)} 0`,
    `C${n(rx + kx)} 0 ${n(w)} ${n(ry - ky)} ${n(w)} ${n(ry)}`,
    `C${n(w)} ${n(ry + ky)} ${n(rx + kx)} ${n(h)} ${n(rx)} ${n(h)}`,
    `C${n(rx - kx)} ${n(h)} 0 ${n(ry + ky)} 0 ${n(ry)}`,
    `C0 ${n(ry - ky)} ${n(rx - kx)} 0 ${n(rx)} 0 Z`,
  ].join(' ');
}

function polygon(w: number, h: number, sides: number): string {
  const pts: string[] = [];
  for (let i = 0; i < sides; i++) {
    const a = -Math.PI / 2 + (i * 2 * Math.PI) / sides;
    pts.push(`${n(w / 2 + (w / 2) * Math.cos(a))} ${n(h / 2 + (h / 2) * Math.sin(a))}`);
  }
  return `M${pts.join(' L')} Z`;
}

function star(w: number, h: number, points: number, inner: number): string {
  const ir = Math.max(0.05, Math.min(0.95, inner));
  const pts: string[] = [];
  for (let i = 0; i < points * 2; i++) {
    const a = -Math.PI / 2 + (i * Math.PI) / points;
    const s = i % 2 === 0 ? 1 : ir;
    pts.push(`${n(w / 2 + (w / 2) * s * Math.cos(a))} ${n(h / 2 + (h / 2) * s * Math.sin(a))}`);
  }
  return `M${pts.join(' L')} Z`;
}

function arrow(w: number, h: number): string {
  const shaft = h * 0.3;
  const head = Math.min(w * 0.4, h);
  return `M0 ${n(h / 2 - shaft / 2)} L${n(w - head)} ${n(h / 2 - shaft / 2)} L${n(w - head)} 0 L${n(w)} ${n(h / 2)} L${n(w - head)} ${n(h)} L${n(w - head)} ${n(h / 2 + shaft / 2)} L0 ${n(h / 2 + shaft / 2)} Z`;
}

function heart(w: number, h: number): string {
  const p = (x: number, y: number): string => `${n((x * w) / 100)} ${n((y * h) / 100)}`;
  return `M${p(50, 92)} C${p(20, 70)} ${p(0, 52)} ${p(0, 30)} C${p(0, 12)} ${p(12, 0)} ${p(27, 0)} C${p(38, 0)} ${p(47, 7)} ${p(50, 16)} C${p(53, 7)} ${p(62, 0)} ${p(73, 0)} C${p(88, 0)} ${p(100, 12)} ${p(100, 30)} C${p(100, 52)} ${p(80, 70)} ${p(50, 92)} Z`;
}

/** The custom shape library offered in the Shapes panel (id, label, viewBox, path). */
export const SHAPE_LIBRARY: { id: string; label: string; viewBox: [number, number, number, number]; d: string }[] = [
  { id: 'badge', label: 'Badge', viewBox: [0, 0, 100, 100], d: 'M50 2 L61 14 L77 10 L82 26 L98 33 L91 48 L98 63 L82 70 L77 86 L61 82 L50 94 L39 82 L23 86 L18 70 L2 63 L9 48 L2 33 L18 26 L23 10 L39 14 Z' },
  { id: 'speech', label: 'Speech bubble', viewBox: [0, 0, 100, 100], d: 'M10 10 H90 Q98 10 98 18 V62 Q98 70 90 70 H45 L25 92 L28 70 H10 Q2 70 2 62 V18 Q2 10 10 10 Z' },
  { id: 'ribbon', label: 'Ribbon', viewBox: [0, 0, 100, 40], d: 'M0 5 H100 L88 20 L100 35 H0 L12 20 Z' },
  { id: 'cross', label: 'Cross', viewBox: [0, 0, 100, 100], d: 'M35 0 H65 V35 H100 V65 H65 V100 H35 V65 H0 V35 H35 Z' },
  { id: 'diamond', label: 'Diamond', viewBox: [0, 0, 100, 100], d: 'M50 0 L100 50 L50 100 L0 50 Z' },
  { id: 'hexagon', label: 'Hexagon', viewBox: [0, 0, 100, 88], d: 'M25 0 H75 L100 44 L75 88 H25 L0 44 Z' },
  { id: 'lightning', label: 'Lightning', viewBox: [0, 0, 60, 100], d: 'M35 0 L0 55 H25 L18 100 L60 40 H35 Z' },
  { id: 'moon', label: 'Moon', viewBox: [0, 0, 100, 100], d: 'M60 0 A50 50 0 1 0 60 100 A40 40 0 1 1 60 0 Z' },
  { id: 'check', label: 'Check mark', viewBox: [0, 0, 100, 80], d: 'M0 45 L15 30 L38 52 L85 0 L100 15 L38 80 Z' },
  { id: 'paw', label: 'Paw', viewBox: [0, 0, 100, 100], d: 'M50 55 C30 55 15 70 15 82 C15 92 25 97 35 92 C42 88 58 88 65 92 C75 97 85 92 85 82 C85 70 70 55 50 55 Z M22 45 A10 12 0 1 0 22 21 A10 12 0 1 0 22 45 Z M78 45 A10 12 0 1 0 78 21 A10 12 0 1 0 78 45 Z M40 30 A9 12 0 1 0 40 6 A9 12 0 1 0 40 30 Z M60 30 A9 12 0 1 0 60 6 A9 12 0 1 0 60 30 Z' },
];
