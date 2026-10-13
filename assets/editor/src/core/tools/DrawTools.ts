import type { Tool, ToolHost, ToolPointer } from './Tool';
import type { PathLayer } from '../../types/document';
import { createPath } from '../state/LayerFactory';
import { Snapper } from './Snapper';

interface Anchor {
  x: number;
  y: number;
  /** Outgoing handle offset (incoming is mirrored). */
  hx: number;
  hy: number;
}

const n = (v: number): string => String(Math.round(v * 100) / 100);

/** Builds a path layer from absolute path data and its bounding box, padding for the stroke. */
function pathLayerFrom(d: (ox: number, oy: number) => string, box: { minX: number; minY: number; maxX: number; maxY: number }, pad: number, name: string): PathLayer {
  const x = box.minX - pad;
  const y = box.minY - pad;
  const w = Math.max(1, box.maxX - box.minX + pad * 2);
  const h = Math.max(1, box.maxY - box.minY + pad * 2);
  const layer = createPath(d(x, y), [0, 0, w, h], Math.max(w, h));
  layer.x = x;
  layer.y = y;
  layer.width = w;
  layer.height = h;
  layer.name = name;
  return layer;
}

/**
 * Pen tool (P): click for corner points, drag for smooth curves, click the
 * first point to close. Enter or double click finishes an open path,
 * Backspace removes the last point, Esc finishes or cancels.
 */
export class PenTool implements Tool {
  readonly id = 'pen' as const;
  readonly hintKey = 'hintPen';
  private anchors: Anchor[] = [];
  private pointer: { x: number; y: number } | null = null;
  private dragging = false;
  private snapper: Snapper;

  constructor(private host: ToolHost) {
    this.snapper = new Snapper(host);
  }

  cursor(): string {
    return 'crosshair';
  }

  private nearFirst(p: ToolPointer): boolean {
    const first = this.anchors[0];
    if (!first || this.anchors.length < 3) return false;
    const s = this.host.viewport.docToScreen(first.x, first.y);
    return Math.hypot(s.x - p.sx, s.y - p.sy) < 9;
  }

  down(p: ToolPointer): void {
    if (this.nearFirst(p)) {
      this.finish(true);
      return;
    }
    const snapped = this.snapper.point(p.x, p.y, [], p.mod);
    this.anchors.push({ x: snapped.x, y: snapped.y, hx: 0, hy: 0 });
    this.dragging = true;
    this.host.renderer.invalidate();
  }

  move(p: ToolPointer, dragging: boolean): void {
    this.pointer = { x: p.x, y: p.y };
    const last = this.anchors[this.anchors.length - 1];
    if (dragging && this.dragging && last) {
      last.hx = p.x - last.x;
      last.hy = p.y - last.y;
    }
    this.host.renderer.invalidate();
  }

  up(): void {
    this.dragging = false;
  }

  dblclick(): boolean {
    this.anchors.pop();
    this.finish(false);
    return true;
  }

  key(e: KeyboardEvent): boolean {
    if (!this.anchors.length) return false;
    if (e.key === 'Enter') {
      this.finish(false);
      return true;
    }
    if (e.key === 'Escape') {
      if (this.anchors.length >= 2) this.finish(false);
      else this.cancel();
      return true;
    }
    if (e.key === 'Backspace' || e.key === 'Delete') {
      this.anchors.pop();
      this.host.renderer.invalidate();
      return true;
    }
    return false;
  }

  cancel(): void {
    if (this.anchors.length >= 2) this.finish(false);
    this.anchors = [];
    this.pointer = null;
    this.host.renderer.invalidate();
  }

  private finish(closed: boolean): void {
    const pts = this.anchors;
    this.anchors = [];
    if (pts.length < 2) return;
    const ws = this.host.workspace.s;
    const xs: number[] = [];
    const ys: number[] = [];
    for (const a of pts) {
      xs.push(a.x, a.x + a.hx, a.x - a.hx);
      ys.push(a.y, a.y + a.hy, a.y - a.hy);
    }
    const fill = closed && ws.penFill;
    const stroke = fill ? 0 : ws.penStroke;
    const d = (ox: number, oy: number): string => {
      const seg = (a: Anchor, b: Anchor): string => `C${n(a.x + a.hx - ox)} ${n(a.y + a.hy - oy)} ${n(b.x - b.hx - ox)} ${n(b.y - b.hy - oy)} ${n(b.x - ox)} ${n(b.y - oy)}`;
      let out = `M${n(pts[0]!.x - ox)} ${n(pts[0]!.y - oy)}`;
      for (let i = 1; i < pts.length; i++) out += ` ${seg(pts[i - 1]!, pts[i]!)}`;
      if (closed) out += ` ${seg(pts[pts.length - 1]!, pts[0]!)} Z`;
      return out;
    };
    const layer = pathLayerFrom(d, { minX: Math.min(...xs), minY: Math.min(...ys), maxX: Math.max(...xs), maxY: Math.max(...ys) }, stroke / 2 + 1, this.host.t('penPath'));
    layer.fill = fill ? ws.foreground : 'transparent';
    layer.stroke = fill ? undefined : ws.foreground;
    layer.strokeWidth = stroke;
    this.host.addLayer(layer, true);
    this.host.renderer.invalidate();
  }

  overlay(ctx: CanvasRenderingContext2D): void {
    if (!this.anchors.length) return;
    const { viewport, renderer } = this.host;
    const s = (x: number, y: number): { x: number; y: number } => viewport.docToScreen(x, y);
    ctx.save();
    ctx.strokeStyle = renderer.accent;
    ctx.lineWidth = 1.5;
    ctx.beginPath();
    const first = s(this.anchors[0]!.x, this.anchors[0]!.y);
    ctx.moveTo(first.x, first.y);
    for (let i = 1; i < this.anchors.length; i++) {
      const a = this.anchors[i - 1]!;
      const b = this.anchors[i]!;
      const c1 = s(a.x + a.hx, a.y + a.hy);
      const c2 = s(b.x - b.hx, b.y - b.hy);
      const e = s(b.x, b.y);
      ctx.bezierCurveTo(c1.x, c1.y, c2.x, c2.y, e.x, e.y);
    }
    if (this.pointer && !this.dragging) {
      const last = this.anchors[this.anchors.length - 1]!;
      const c1 = s(last.x + last.hx, last.y + last.hy);
      const e = s(this.pointer.x, this.pointer.y);
      ctx.bezierCurveTo(c1.x, c1.y, e.x, e.y, e.x, e.y);
    }
    ctx.stroke();
    for (const a of this.anchors) {
      const p = s(a.x, a.y);
      if (a.hx || a.hy) {
        const h1 = s(a.x + a.hx, a.y + a.hy);
        const h2 = s(a.x - a.hx, a.y - a.hy);
        ctx.beginPath();
        ctx.moveTo(h2.x, h2.y);
        ctx.lineTo(h1.x, h1.y);
        ctx.stroke();
        for (const hp of [h1, h2]) {
          ctx.beginPath();
          ctx.arc(hp.x, hp.y, 3, 0, Math.PI * 2);
          ctx.fillStyle = renderer.accent;
          ctx.fill();
        }
      }
      ctx.fillStyle = '#fff';
      ctx.fillRect(p.x - 4, p.y - 4, 8, 8);
      ctx.strokeRect(p.x - 4, p.y - 4, 8, 8);
    }
    ctx.restore();
  }
}

/** Douglas Peucker simplification in document units. */
function simplify(points: { x: number; y: number }[], epsilon: number): { x: number; y: number }[] {
  if (points.length < 3) return points;
  let max = 0;
  let index = 0;
  const a = points[0]!;
  const b = points[points.length - 1]!;
  const len = Math.hypot(b.x - a.x, b.y - a.y) || 1;
  for (let i = 1; i < points.length - 1; i++) {
    const p = points[i]!;
    const dist = Math.abs((b.y - a.y) * p.x - (b.x - a.x) * p.y + b.x * a.y - b.y * a.x) / len;
    if (dist > max) {
      max = dist;
      index = i;
    }
  }
  if (max <= epsilon) return [a, b];
  return [...simplify(points.slice(0, index + 1), epsilon).slice(0, -1), ...simplify(points.slice(index), epsilon)];
}

/** Brush (B): freehand strokes smoothed into vector curves that print sharp. [ and ] change the size. */
export class BrushTool implements Tool {
  readonly id = 'brush' as const;
  readonly hintKey = 'hintBrush';
  private points: { x: number; y: number }[] = [];
  private pointer: { sx: number; sy: number } | null = null;

  constructor(private host: ToolHost) {}

  cursor(): string {
    return 'none';
  }

  down(p: ToolPointer): void {
    this.points = [{ x: p.x, y: p.y }];
  }

  move(p: ToolPointer, dragging: boolean): void {
    this.pointer = { sx: p.sx, sy: p.sy };
    if (dragging && this.points.length) {
      const last = this.points[this.points.length - 1]!;
      if (Math.hypot(p.x - last.x, p.y - last.y) * this.host.viewport.zoom > 1.5) this.points.push({ x: p.x, y: p.y });
    }
    this.host.renderer.invalidate();
  }

  up(): void {
    const raw = this.points;
    this.points = [];
    if (!raw.length) return;
    const ws = this.host.workspace.s;
    const size = ws.brushSize;
    const pts = raw.length === 1 ? [raw[0]!, { x: raw[0]!.x + 0.01, y: raw[0]!.y }] : simplify(raw, (0.25 + ws.brushSmoothing * 2.5) / this.host.viewport.zoom);
    const xs = pts.map((q) => q.x);
    const ys = pts.map((q) => q.y);
    const d = (ox: number, oy: number): string => {
      let out = `M${n(pts[0]!.x - ox)} ${n(pts[0]!.y - oy)}`;
      if (pts.length === 2) return `${out} L${n(pts[1]!.x - ox)} ${n(pts[1]!.y - oy)}`;
      for (let i = 0; i < pts.length - 1; i++) {
        const p0 = pts[Math.max(0, i - 1)]!;
        const p1 = pts[i]!;
        const p2 = pts[i + 1]!;
        const p3 = pts[Math.min(pts.length - 1, i + 2)]!;
        out += ` C${n(p1.x + (p2.x - p0.x) / 6 - ox)} ${n(p1.y + (p2.y - p0.y) / 6 - oy)} ${n(p2.x - (p3.x - p1.x) / 6 - ox)} ${n(p2.y - (p3.y - p1.y) / 6 - oy)} ${n(p2.x - ox)} ${n(p2.y - oy)}`;
      }
      return out;
    };
    const layer = pathLayerFrom(d, { minX: Math.min(...xs), minY: Math.min(...ys), maxX: Math.max(...xs), maxY: Math.max(...ys) }, size / 2 + 1, this.host.t('brushStroke'));
    layer.fill = 'transparent';
    layer.stroke = ws.foreground;
    layer.strokeWidth = size;
    this.host.addLayer(layer, false);
  }

  key(e: KeyboardEvent): boolean {
    const size = this.host.workspace.s.brushSize;
    if (e.key === '[') {
      this.host.workspace.set({ brushSize: Math.max(1, Math.round(size / 1.2)) });
      return true;
    }
    if (e.key === ']') {
      this.host.workspace.set({ brushSize: Math.min(200, Math.round(size * 1.2) + 1) });
      return true;
    }
    return false;
  }

  overlay(ctx: CanvasRenderingContext2D): void {
    const { viewport, workspace } = this.host;
    const ws = workspace.s;
    if (this.points.length > 1) {
      ctx.save();
      ctx.strokeStyle = ws.foreground;
      ctx.lineWidth = ws.brushSize * viewport.zoom;
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';
      ctx.beginPath();
      this.points.forEach((q, i) => {
        const s = viewport.docToScreen(q.x, q.y);
        if (i) ctx.lineTo(s.x, s.y);
        else ctx.moveTo(s.x, s.y);
      });
      ctx.stroke();
      ctx.restore();
    }
    if (this.pointer) {
      ctx.save();
      ctx.strokeStyle = 'rgba(255,255,255,.9)';
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.arc(this.pointer.sx, this.pointer.sy, Math.max(2, (ws.brushSize * viewport.zoom) / 2), 0, Math.PI * 2);
      ctx.stroke();
      ctx.strokeStyle = 'rgba(0,0,0,.6)';
      ctx.beginPath();
      ctx.arc(this.pointer.sx, this.pointer.sy, Math.max(2, (ws.brushSize * viewport.zoom) / 2) + 1, 0, Math.PI * 2);
      ctx.stroke();
      ctx.restore();
    }
  }

  cancel(): void {
    this.pointer = null;
  }
}
