import type { Tool, ToolHost, ToolPointer } from './Tool';
import { drawBadge } from './Tool';
import { createShape, createText } from '../state/LayerFactory';
import { shapePath } from '../../engine/vector/ShapeFactory';
import { hitTest } from '../scene/HitTester';
import { Snapper } from './Snapper';
import { fmtPt, unitLabel } from '../units';

const mm = (pt: number): string => fmtPt(pt);

/** Text tool (T): click a text layer to edit it, click anywhere else to start typing a new one. */
export class TextTool implements Tool {
  readonly id = 'text' as const;
  readonly hintKey = 'hintText';

  constructor(private host: ToolHost) {}

  cursor(): string {
    return 'text';
  }

  down(p: ToolPointer): void {
    const { store } = this.host;
    const view = store.view();
    const hit = view ? hitTest(view, p.x, p.y) : null;
    if (hit && (hit.type === 'text' || hit.type === 'field')) {
      store.select([hit.id]);
      this.host.setTool('select');
      this.host.editText(hit.id);
      return;
    }
    const area = this.host.activeArea();
    const layer = createText(this.host.t('typeHere'), this.host.defaultFont(), area?.widthPt ?? 300);
    layer.fontSize = Math.max(10, Math.round((area?.widthPt ?? 300) / 12));
    layer.height = layer.fontSize * 1.3;
    layer.width = Math.max(layer.fontSize * 4, (area?.widthPt ?? 300) * 0.5);
    layer.align = 'left';
    layer.fill = this.host.workspace.s.foreground;
    layer.x = p.x;
    layer.y = p.y - layer.height / 2;
    this.host.addLayer(layer, true);
    this.host.setTool('select');
    this.host.editText(layer.id);
  }

  move(): void {
    /* no drag behaviour */
  }

  up(): void {
    /* nothing */
  }
}

/** Shape tool (U): drag to draw the current shape. Shift keeps it regular, Alt draws from the centre. */
export class ShapeTool implements Tool {
  readonly id = 'shape' as const;
  readonly hintKey = 'hintShape';
  private start: { x: number; y: number } | null = null;
  private end: { x: number; y: number } | null = null;
  private snapper: Snapper;
  private mods = { shift: false, alt: false };

  constructor(private host: ToolHost) {
    this.snapper = new Snapper(host);
  }

  cursor(): string {
    return 'crosshair';
  }

  down(p: ToolPointer): void {
    const snapped = this.snapper.point(p.x, p.y, [], p.mod);
    this.start = { x: snapped.x, y: snapped.y };
    this.end = this.start;
  }

  move(p: ToolPointer, dragging: boolean): void {
    if (!dragging || !this.start) return;
    const snapped = this.snapper.point(p.x, p.y, [], p.mod);
    this.end = { x: snapped.x, y: snapped.y };
    this.mods = { shift: p.shift, alt: p.alt };
    this.host.renderer.guides = snapped.guides;
    this.host.renderer.invalidate();
  }

  private rect(): { x: number; y: number; w: number; h: number } | null {
    if (!this.start || !this.end) return null;
    let w = this.end.x - this.start.x;
    let h = this.end.y - this.start.y;
    const kind = this.host.workspace.s.shapeKind;
    if (this.mods.shift && kind !== 'line') {
      const m = Math.max(Math.abs(w), Math.abs(h));
      w = Math.sign(w || 1) * m;
      h = Math.sign(h || 1) * m;
    }
    if (this.mods.alt) return { x: this.start.x - Math.abs(w), y: this.start.y - Math.abs(h), w: Math.abs(w) * 2, h: Math.abs(h) * 2 };
    return { x: Math.min(this.start.x, this.start.x + w), y: Math.min(this.start.y, this.start.y + h), w: Math.abs(w), h: Math.abs(h) };
  }

  up(): void {
    const r = this.rect();
    this.host.renderer.guides = [];
    const kind = this.host.workspace.s.shapeKind;
    const area = this.host.activeArea();
    const tiny = !r || r.w * this.host.viewport.zoom < 4 || r.h * this.host.viewport.zoom < 4;
    const size = Math.min(area?.widthPt ?? 300, area?.heightPt ?? 300) * 0.3;
    const layer = createShape(kind, tiny ? size : r!.w);
    if (tiny) {
      layer.x = (this.start?.x ?? 0) - layer.width / 2;
      layer.y = (this.start?.y ?? 0) - layer.height / 2;
    } else {
      layer.x = r!.x;
      layer.y = r!.y;
      layer.width = r!.w;
      layer.height = kind === 'line' ? Math.max(2, layer.height) : r!.h;
    }
    layer.fill = this.host.workspace.s.foreground;
    this.start = null;
    this.end = null;
    this.host.addLayer(layer, true);
    this.host.setTool('select');
  }

  cancel(): void {
    this.start = null;
    this.end = null;
  }

  overlay(ctx: CanvasRenderingContext2D): void {
    const r = this.rect();
    if (!r || r.w === 0) return;
    const { viewport, renderer, workspace } = this.host;
    const a = viewport.docToScreen(r.x, r.y);
    const kind = workspace.s.shapeKind;
    const d = shapePath({ shape: kind, width: r.w * viewport.zoom, height: kind === 'line' ? Math.max(2, r.h * viewport.zoom) : r.h * viewport.zoom, cornerRadius: 0, sides: 5, innerRadius: 0.5 });
    ctx.save();
    ctx.translate(a.x, a.y);
    const path = new Path2D(d);
    ctx.fillStyle = `${workspace.s.foreground}55`;
    ctx.strokeStyle = renderer.accent;
    ctx.lineWidth = 1;
    if (kind !== 'line') ctx.fill(path);
    ctx.stroke(path);
    ctx.restore();
    drawBadge(ctx, `${mm(r.w)} × ${mm(r.h)} ${unitLabel()}`, a.x + (r.w * viewport.zoom) / 2, a.y + r.h * viewport.zoom + 8, renderer.accent);
  }
}
