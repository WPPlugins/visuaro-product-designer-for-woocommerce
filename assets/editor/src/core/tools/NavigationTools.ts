import type { Tool, ToolHost, ToolPointer } from './Tool';

/** Hand tool (H, or hold Space): drag to pan. */
export class HandTool implements Tool {
  readonly id = 'hand' as const;
  readonly hintKey = 'hintHand';
  private start: { sx: number; sy: number; panX: number; panY: number } | null = null;

  constructor(private host: ToolHost) {}

  cursor(): string {
    return this.start ? 'grabbing' : 'grab';
  }

  down(p: ToolPointer): void {
    this.start = { sx: p.sx, sy: p.sy, panX: this.host.viewport.panX, panY: this.host.viewport.panY };
  }

  move(p: ToolPointer, dragging: boolean): void {
    if (!dragging || !this.start) return;
    this.host.viewport.panX = this.start.panX + (p.sx - this.start.sx);
    this.host.viewport.panY = this.start.panY + (p.sy - this.start.sy);
    this.host.renderer.invalidate();
    this.host.viewportChanged();
  }

  up(): void {
    this.start = null;
  }
}

/** Zoom tool (Z): click to zoom in, Alt click to zoom out, drag a rectangle to zoom into it. */
export class ZoomTool implements Tool {
  readonly id = 'zoom' as const;
  readonly hintKey = 'hintZoom';
  private start: { sx: number; sy: number } | null = null;
  private end: { sx: number; sy: number } | null = null;
  private alt = false;

  constructor(private host: ToolHost) {}

  cursor(p: ToolPointer | null): string {
    return p?.alt ? 'zoom-out' : 'zoom-in';
  }

  down(p: ToolPointer): void {
    this.start = { sx: p.sx, sy: p.sy };
    this.end = null;
    this.alt = p.alt;
  }

  move(p: ToolPointer, dragging: boolean): void {
    if (!dragging || !this.start) return;
    this.end = { sx: p.sx, sy: p.sy };
    this.host.renderer.invalidate();
  }

  up(p: ToolPointer): void {
    const { viewport, renderer } = this.host;
    const s = this.start;
    const e = this.end;
    this.start = null;
    this.end = null;
    if (s && e && Math.abs(e.sx - s.sx) > 8 && Math.abs(e.sy - s.sy) > 8) {
      const a = viewport.screenToDoc(Math.min(s.sx, e.sx), Math.min(s.sy, e.sy));
      const b = viewport.screenToDoc(Math.max(s.sx, e.sx), Math.max(s.sy, e.sy));
      const zoom = Math.max(0.02, Math.min(40, Math.min(viewport.width / (b.x - a.x), viewport.height / (b.y - a.y))));
      viewport.zoom = zoom;
      viewport.panX = viewport.width / 2 - ((a.x + b.x) / 2) * zoom;
      viewport.panY = viewport.height / 2 - ((a.y + b.y) / 2) * zoom;
    } else {
      viewport.zoomAt(this.alt || p.alt ? 0.5 : 2, p.sx, p.sy);
    }
    renderer.invalidate();
    this.host.viewportChanged();
  }

  overlay(ctx: CanvasRenderingContext2D): void {
    if (!this.start || !this.end) return;
    ctx.save();
    ctx.strokeStyle = this.host.renderer.accent;
    ctx.setLineDash([4, 3]);
    ctx.strokeRect(Math.min(this.start.sx, this.end.sx) + 0.5, Math.min(this.start.sy, this.end.sy) + 0.5, Math.abs(this.end.sx - this.start.sx), Math.abs(this.end.sy - this.start.sy));
    ctx.restore();
  }
}

/** Eyedropper (I): shows a loupe with the colour under the pointer; click to pick it into the foreground and the selection. */
export class EyedropperTool implements Tool {
  readonly id = 'eyedropper' as const;
  readonly hintKey = 'hintEyedropper';
  private hover: { sx: number; sy: number; hex: string } | null = null;
  private frame = 0;

  constructor(private host: ToolHost) {}

  cursor(): string {
    return 'crosshair';
  }

  down(p: ToolPointer): void {
    const hex = this.host.sampleColor(p.x, p.y);
    if (hex) this.host.applyColor(hex);
  }

  move(p: ToolPointer): void {
    cancelAnimationFrame(this.frame);
    this.frame = requestAnimationFrame(() => {
      const hex = this.host.sampleColor(p.x, p.y);
      this.hover = hex ? { sx: p.sx, sy: p.sy, hex } : null;
      this.host.renderer.invalidate();
    });
  }

  up(): void {
    /* picking happens on down */
  }

  cancel(): void {
    this.hover = null;
  }

  overlay(ctx: CanvasRenderingContext2D): void {
    if (!this.hover) return;
    const { sx, sy, hex } = this.hover;
    ctx.save();
    ctx.lineWidth = 6;
    ctx.strokeStyle = hex;
    ctx.beginPath();
    ctx.arc(sx, sy, 26, 0, Math.PI * 2);
    ctx.stroke();
    ctx.lineWidth = 1;
    ctx.strokeStyle = 'rgba(0,0,0,.35)';
    ctx.beginPath();
    ctx.arc(sx, sy, 29.5, 0, Math.PI * 2);
    ctx.stroke();
    ctx.font = '600 11px Inter, system-ui, sans-serif';
    ctx.fillStyle = 'rgba(17,24,39,.9)';
    const w = ctx.measureText(hex).width + 12;
    ctx.beginPath();
    ctx.roundRect(sx - w / 2, sy + 36, w, 20, 5);
    ctx.fill();
    ctx.fillStyle = '#fff';
    ctx.textAlign = 'center';
    ctx.fillText(hex.toUpperCase(), sx, sy + 50);
    ctx.restore();
  }
}
