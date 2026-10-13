import type { Tool, ToolHost, ToolPointer } from '../tools/Tool';
import { hitTest } from '../scene/HitTester';

export interface RouterHost extends ToolHost {
  tool(): Tool;
  onContextMenu(x: number, y: number, layerId: string | null): void;
  onCursor(doc: { x: number; y: number } | null): void;
  onDropFiles(files: File[], at: { x: number; y: number }): void;
}

const isTyping = (t: EventTarget | null): boolean => t instanceof HTMLInputElement || t instanceof HTMLTextAreaElement || t instanceof HTMLSelectElement || (t instanceof HTMLElement && t.isContentEditable);

/**
 * Routes canvas input to the active tool. Owns the gestures every tool
 * shares: two finger pinch zoom, middle button or Space drag to pan, wheel
 * pan and Ctrl, Cmd or Alt wheel zoom, double click and double tap,
 * context menu, and dropping image files onto the canvas.
 */
export class PointerRouter {
  private pointers = new Map<number, { x: number; y: number }>();
  private pressed = false;
  private pan: { sx: number; sy: number; panX: number; panY: number } | null = null;
  private pinch: { distance: number; cx: number; cy: number } | null = null;
  private spaceDown = false;
  private lastTap = { at: 0, x: 0, y: 0 };

  constructor(private canvas: HTMLCanvasElement, private host: RouterHost) {}

  attach(): void {
    const c = this.canvas;
    c.style.touchAction = 'none';
    c.addEventListener('pointerdown', this.onDown);
    c.addEventListener('pointermove', this.onMove);
    c.addEventListener('pointerup', this.onUp);
    c.addEventListener('pointercancel', this.onUp);
    c.addEventListener('pointerleave', this.onLeave);
    c.addEventListener('wheel', this.onWheel, { passive: false });
    c.addEventListener('dblclick', this.onDouble);
    c.addEventListener('contextmenu', this.onContext);
    c.addEventListener('dragover', this.onDragOver);
    c.addEventListener('drop', this.onDrop);
    window.addEventListener('keydown', this.onKey);
    window.addEventListener('keyup', this.onKey);
  }

  detach(): void {
    const c = this.canvas;
    c.removeEventListener('pointerdown', this.onDown);
    c.removeEventListener('pointermove', this.onMove);
    c.removeEventListener('pointerup', this.onUp);
    c.removeEventListener('pointercancel', this.onUp);
    c.removeEventListener('pointerleave', this.onLeave);
    c.removeEventListener('wheel', this.onWheel);
    c.removeEventListener('dblclick', this.onDouble);
    c.removeEventListener('contextmenu', this.onContext);
    c.removeEventListener('dragover', this.onDragOver);
    c.removeEventListener('drop', this.onDrop);
    window.removeEventListener('keydown', this.onKey);
    window.removeEventListener('keyup', this.onKey);
  }

  get isPanning(): boolean {
    return this.spaceDown || !!this.pan;
  }

  private info(e: PointerEvent | MouseEvent): ToolPointer {
    const rect = this.canvas.getBoundingClientRect();
    const sx = e.clientX - rect.left;
    const sy = e.clientY - rect.top;
    const doc = this.host.viewport.screenToDoc(sx, sy);
    return { sx, sy, x: doc.x, y: doc.y, shift: e.shiftKey, alt: e.altKey, mod: e.ctrlKey || e.metaKey, button: e.button, touch: 'pointerType' in e && (e as PointerEvent).pointerType === 'touch' };
  }

  private setCursor(p: ToolPointer | null): void {
    this.canvas.style.cursor = this.pan ? 'grabbing' : this.spaceDown ? 'grab' : this.host.tool().cursor(p);
  }

  private onKey = (e: KeyboardEvent): void => {
    if (e.code !== 'Space' || isTyping(e.target)) return;
    const down = e.type === 'keydown';
    if (down === this.spaceDown) return;
    this.spaceDown = down;
    if (down) e.preventDefault();
    this.setCursor(null);
  };

  private onDown = (e: PointerEvent): void => {
    this.canvas.setPointerCapture(e.pointerId);
    this.canvas.focus({ preventScroll: true });
    const p = this.info(e);
    this.pointers.set(e.pointerId, { x: p.sx, y: p.sy });
    if (this.pointers.size === 2) {
      if (this.pressed) this.host.tool().up(p);
      this.pressed = false;
      const [a, b] = Array.from(this.pointers.values());
      this.pinch = { distance: Math.hypot(a!.x - b!.x, a!.y - b!.y), cx: (a!.x + b!.x) / 2, cy: (a!.y + b!.y) / 2 };
      this.host.renderer.setProxy(true);
      return;
    }
    if (e.button === 1 || this.spaceDown) {
      this.pan = { sx: p.sx, sy: p.sy, panX: this.host.viewport.panX, panY: this.host.viewport.panY };
      this.setCursor(p);
      return;
    }
    if (e.button !== 0) return;
    if (p.touch) {
      const now = Date.now();
      if (now - this.lastTap.at < 320 && Math.hypot(p.sx - this.lastTap.x, p.sy - this.lastTap.y) < 24 && this.host.tool().dblclick?.(p)) {
        this.lastTap.at = 0;
        return;
      }
      this.lastTap = { at: now, x: p.sx, y: p.sy };
    }
    this.pressed = true;
    this.host.tool().down(p);
    this.setCursor(p);
  };

  private onMove = (e: PointerEvent): void => {
    const p = this.info(e);
    if (this.pointers.has(e.pointerId)) this.pointers.set(e.pointerId, { x: p.sx, y: p.sy });
    const { viewport, renderer } = this.host;
    if (this.pinch) {
      const [a, b] = Array.from(this.pointers.values());
      if (!a || !b) return;
      const distance = Math.hypot(a.x - b.x, a.y - b.y);
      const cx = (a.x + b.x) / 2;
      const cy = (a.y + b.y) / 2;
      viewport.zoomAt(distance / Math.max(1, this.pinch.distance), cx, cy);
      viewport.panX += cx - this.pinch.cx;
      viewport.panY += cy - this.pinch.cy;
      this.pinch = { distance, cx, cy };
      renderer.invalidate();
      this.host.viewportChanged();
      return;
    }
    if (this.pan) {
      viewport.panX = this.pan.panX + (p.sx - this.pan.sx);
      viewport.panY = this.pan.panY + (p.sy - this.pan.sy);
      renderer.invalidate();
      this.host.viewportChanged();
      return;
    }
    this.host.onCursor({ x: p.x, y: p.y });
    this.host.tool().move(p, this.pressed);
    this.setCursor(p);
  };

  private onUp = (e: PointerEvent): void => {
    this.pointers.delete(e.pointerId);
    if (this.canvas.hasPointerCapture(e.pointerId)) this.canvas.releasePointerCapture(e.pointerId);
    const p = this.info(e);
    if (this.pinch) {
      if (this.pointers.size < 2) {
        this.pinch = null;
        this.host.renderer.setProxy(false);
      }
      return;
    }
    if (this.pan) {
      this.pan = null;
      this.setCursor(p);
      return;
    }
    if (this.pressed) {
      this.pressed = false;
      this.host.tool().up(p);
    }
    this.setCursor(p);
  };

  private onLeave = (): void => {
    if (!this.pressed) this.host.onCursor(null);
  };

  private onWheel = (e: WheelEvent): void => {
    e.preventDefault();
    const p = this.info(e);
    const { viewport, renderer } = this.host;
    if (e.ctrlKey || e.metaKey || e.altKey) {
      viewport.zoomAt(Math.exp(-e.deltaY * (e.ctrlKey && !e.metaKey && Math.abs(e.deltaY) < 50 ? 0.02 : 0.004)), p.sx, p.sy);
    } else if (e.shiftKey) {
      viewport.panX -= e.deltaY || e.deltaX;
    } else {
      viewport.panX -= e.deltaX;
      viewport.panY -= e.deltaY;
    }
    renderer.invalidate();
    this.host.viewportChanged();
  };

  private onDouble = (e: MouseEvent): void => {
    this.host.tool().dblclick?.(this.info(e));
  };

  private onContext = (e: MouseEvent): void => {
    e.preventDefault();
    const p = this.info(e);
    const view = this.host.store.view();
    const hit = view ? hitTest(view, p.x, p.y) : null;
    if (hit && !this.host.store.selection.includes(hit.id)) this.host.store.select([hit.id]);
    this.host.onContextMenu(e.clientX, e.clientY, hit?.id ?? null);
  };

  private onDragOver = (e: DragEvent): void => {
    if (e.dataTransfer?.types.includes('Files')) {
      e.preventDefault();
      e.dataTransfer.dropEffect = 'copy';
    }
  };

  private onDrop = (e: DragEvent): void => {
    const files = Array.from(e.dataTransfer?.files ?? []).filter((f) => /^image\//.test(f.type) || /\.svg$/i.test(f.name));
    if (!files.length) return;
    e.preventDefault();
    const p = this.info(e);
    this.host.onDropFiles(files, { x: p.x, y: p.y });
  };
}
