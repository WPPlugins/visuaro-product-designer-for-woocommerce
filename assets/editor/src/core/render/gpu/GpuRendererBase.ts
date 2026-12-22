import { previewDetail, shrink } from '../Paint';
import type { PixelFilter, Renderer, SnapGuide } from '../Renderer';
import type { DocumentStore } from '../../state/DocumentStore';
import type { Viewport } from '../Viewport';
import type { ImageCache } from '../../../engine/image/ImageCache';
import type { MockupCompositor } from '../../../engine/mockup/MockupCompositor';
import type { PrintAreaDto } from '../../../types/config';
import type { Layer } from '../../../types/document';
import { LayerTextureCache } from './LayerTextureCache';
import { layerMatrix, layerCorners } from '../../geometry/Matrix';
import { selectionHandles } from '../SelectionHandles';
import { isTransformFixed } from '../../state/LayerConstraints';
import { paintLayer } from '../LayerPainter';
import { areaPath2D, areaSafePath2D } from '../../geometry/AreaShape';

const MM_TO_PT = 72 / 25.4;

export interface GpuDeps {
  areaFor: (viewId: string) => PrintAreaDto | undefined;
  assetUrl: (assetId: string) => string | null;
  frameHint?: () => string | null;
}

/**
 * Three stacked canvases: a 2D canvas for the mockup underneath, a GPU
 * canvas for the design layers, and a 2D overlay for occlusion, guides and
 * selection. Subclasses implement the GPU compositing of layer tiles.
 */
export abstract class GpuRendererBase implements Renderer {
  proxy = false;
  hoverId: string | null = null;
  showGuides = true;
  accent = '#2563eb';
  pixelFilter: PixelFilter | null = null;
  overlayPainter: ((ctx: CanvasRenderingContext2D) => void) | null = null;
  guides: SnapGuide[] = [];
  editingId: string | null = null;
  gridMm = 0;
  abstract readonly backend: 'webgl2' | 'webgpu';
  protected below: HTMLCanvasElement;
  protected overlay: HTMLCanvasElement;
  protected tiles: LayerTextureCache;
  private dirty = true;
  private raf = 0;
  private running = false;
  private frames = 0;
  private totalMs = 0;
  private maxMs = 0;

  constructor(protected canvas: HTMLCanvasElement, protected store: DocumentStore, protected viewport: Viewport, protected images: ImageCache, protected mockup: MockupCompositor, protected deps: GpuDeps) {
    const parent = canvas.parentElement!;
    this.below = document.createElement('canvas');
    this.overlay = document.createElement('canvas');
    for (const c of [this.below, this.overlay]) {
      c.className = 'dsgn-canvas dsgn-canvas--stacked';
      c.style.position = 'absolute';
      c.style.inset = '0';
      c.style.pointerEvents = 'none';
    }
    parent.insertBefore(this.below, canvas);
    parent.appendChild(this.overlay);
    canvas.style.position = 'relative';
    this.tiles = new LayerTextureCache({ images, assetUrl: deps.assetUrl, proxy: false, get frameHint() { return deps.frameHint?.() ?? null; } });
    store.subscribe(() => this.invalidate());
    images.onChange(() => { this.tiles.invalidateImages(); this.invalidate(); });
  }

  invalidate(): void {
    this.dirty = true;
  }

  setProxy(on: boolean): void {
    this.proxy = on;
    this.invalidate();
  }

  start(): void {
    if (this.running) return;
    this.running = true;
    const loop = (): void => {
      if (!this.running) return;
      if (this.dirty) {
        this.dirty = false;
        const t0 = performance.now();
        this.frame();
        const dt = performance.now() - t0;
        this.frames++;
        this.totalMs += dt;
        this.maxMs = Math.max(this.maxMs, dt);
      }
      this.raf = requestAnimationFrame(loop);
    };
    this.raf = requestAnimationFrame(loop);
  }

  stop(): void {
    this.running = false;
    cancelAnimationFrame(this.raf);
    this.below.remove();
    this.overlay.remove();
  }

  stats(): { frames: number; avgMs: number; maxMs: number } {
    const s = { frames: this.frames, avgMs: this.frames ? this.totalMs / this.frames : 0, maxMs: this.maxMs };
    this.frames = 0;
    this.totalMs = 0;
    this.maxMs = 0;
    return s;
  }

  resize(): void {
    const rect = this.canvas.getBoundingClientRect();
    const dpr = Math.min(3, window.devicePixelRatio || 1);
    this.viewport.width = rect.width;
    this.viewport.height = rect.height;
    this.viewport.dpr = dpr;
    for (const c of [this.canvas, this.below, this.overlay]) {
      c.width = Math.max(1, Math.round(rect.width * dpr));
      c.height = Math.max(1, Math.round(rect.height * dpr));
    }
    this.onResize();
    this.invalidate();
  }

  protected abstract onResize(): void;

  /** Composite the visible layers of the active view. Implemented per backend. */
  protected abstract composite(layers: Layer[], area: PrintAreaDto): void;

  private frame(): void {
    const view = this.store.view();
    const area = view ? this.deps.areaFor(view.id) : undefined;
    const { viewport } = this;
    const b = this.below.getContext('2d')!;
    b.setTransform(viewport.dpr, 0, 0, viewport.dpr, 0, 0);
    b.clearRect(0, 0, viewport.width, viewport.height);
    const o = this.overlay.getContext('2d')!;
    o.setTransform(viewport.dpr, 0, 0, viewport.dpr, 0, 0);
    o.clearRect(0, 0, viewport.width, viewport.height);
    if (!view || !area) return;
    b.save();
    b.translate(viewport.panX, viewport.panY);
    b.scale(viewport.zoom, viewport.zoom);
    this.mockup.drawBelow(b, view.id, area);
    if (!this.mockup.hasMockup(view.id)) {
      b.fillStyle = '#ffffff';
      b.fillRect(0, 0, area.widthPt, area.heightPt);
    }
    if (view.background && view.background !== 'transparent') {
      b.fillStyle = view.background;
      b.fillRect(0, 0, area.widthPt, area.heightPt);
    }
    this.paintGridAndGuides(b, area, 'grid');
    b.restore();
    this.composite(view.layers.filter((l) => l.visible), area);
    this.maskOutside(o, area, view.id);
    o.save();
    o.translate(viewport.panX, viewport.panY);
    o.scale(viewport.zoom, viewport.zoom);
    this.paintShade(o, area);
    this.mockup.drawAbove(o, view.id, area);
    if (this.showGuides) this.paintGuides(o, area);
    this.paintGridAndGuides(o, area, 'guides');
    o.restore();
    this.paintSelection(o);
    if (this.overlayPainter) this.overlayPainter(o);
  }

  /** The product photo's light and shade over the design. Reads the GPU canvas in the same task it was drawn, while its pixels are still there. */
  private paintShade(o: CanvasRenderingContext2D, area: PrintAreaDto): void {
    if (!this.mockup.shades(area)) return;
    const { viewport } = this;
    const clip = this.clipRect(area);
    const x = Math.max(0, Math.floor(clip.x));
    const y = Math.max(0, Math.floor(clip.y));
    const w = Math.min(this.canvas.width, Math.ceil(clip.x + clip.w)) - x;
    const h = Math.min(this.canvas.height, Math.ceil(clip.y + clip.h)) - y;
    if (w < 1 || h < 1) return;
    const at = viewport.screenToDoc(x / viewport.dpr, y / viewport.dpr);
    const unit = viewport.zoom * viewport.dpr;
    o.save();
    o.clip(areaPath2D(area, area.bleedMm * MM_TO_PT));
    this.mockup.shadeOver(o, area, this.canvas, { x, y, w, h }, { x: at.x, y: at.y, w: w / unit, h: h / unit });
    o.restore();
  }

  /** Document space clip rectangle for a layer draw (print area plus bleed), in screen pixels. */
  protected clipRect(area: PrintAreaDto): { x: number; y: number; w: number; h: number } {
    const bleed = area.bleedMm * MM_TO_PT;
    const tl = this.viewport.docToScreen(-bleed, -bleed);
    const br = this.viewport.docToScreen(area.widthPt + bleed, area.heightPt + bleed);
    const dpr = this.viewport.dpr;
    return { x: tl.x * dpr, y: tl.y * dpr, w: (br.x - tl.x) * dpr, h: (br.y - tl.y) * dpr };
  }

  /** Screen space quad corners (device pixels) for a layer. */
  protected quad(layer: Layer, pad = 0): Float32Array {
    const m = layerMatrix(layer);
    const pts = [m.apply(-pad, -pad), m.apply(layer.width + pad, -pad), m.apply(-pad, layer.height + pad), m.apply(layer.width + pad, layer.height + pad)];
    const out = new Float32Array(8);
    pts.forEach((p, i) => {
      const s = this.viewport.docToScreen(p.x, p.y);
      out[i * 2] = s.x * this.viewport.dpr;
      out[i * 2 + 1] = s.y * this.viewport.dpr;
    });
    return out;
  }


  /** Grid (behind the design) and smart guides (in front), both in document space. */
  protected paintGridAndGuides(ctx: CanvasRenderingContext2D, area: PrintAreaDto, phase: 'grid' | 'guides'): void {
    const { viewport } = this;
    const px = 1 / viewport.zoom;
    if (phase === 'grid' && this.gridMm > 0) {
      const step = this.gridMm * MM_TO_PT;
      ctx.save();
      ctx.strokeStyle = 'rgba(37,99,235,0.18)';
      ctx.lineWidth = px;
      ctx.beginPath();
      for (let x = 0; x <= area.widthPt + 0.01; x += step) { ctx.moveTo(x, 0); ctx.lineTo(x, area.heightPt); }
      for (let y = 0; y <= area.heightPt + 0.01; y += step) { ctx.moveTo(0, y); ctx.lineTo(area.widthPt, y); }
      ctx.stroke();
      ctx.restore();
    }
    if (phase === 'guides' && this.guides.length) {
      ctx.save();
      ctx.strokeStyle = '#ec4899';
      ctx.lineWidth = px;
      ctx.setLineDash([6 * px, 4 * px]);
      ctx.beginPath();
      const big = 1e4;
      for (const g of this.guides) {
        if (g.axis === 'x') { ctx.moveTo(g.pos, -big); ctx.lineTo(g.pos, big); } else { ctx.moveTo(-big, g.pos); ctx.lineTo(big, g.pos); }
      }
      ctx.stroke();
      ctx.restore();
    }
  }

  private paintGuides(ctx: CanvasRenderingContext2D, area: PrintAreaDto): void {
    const px = 1 / this.viewport.zoom;
    const safe = area.safeMm * MM_TO_PT;
    const bleed = area.bleedMm * MM_TO_PT;
    ctx.lineWidth = px;
    if (bleed > 0) {
      ctx.strokeStyle = 'rgba(239,68,68,0.6)';
      ctx.setLineDash([4 * px, 3 * px]);
      ctx.stroke(areaPath2D(area, bleed));
    }
    ctx.setLineDash([]);
    ctx.strokeStyle = 'rgba(30,41,59,0.55)';
    ctx.stroke(areaPath2D(area, 0));
    if (safe > 0) {
      ctx.strokeStyle = 'rgba(34,197,94,0.7)';
      ctx.setLineDash([5 * px, 4 * px]);
      ctx.stroke(areaSafePath2D(area, safe));
      ctx.setLineDash([]);
    }
  }

  /** Non rectangular areas: punch out everything outside the outline on the overlay so the GPU pass stays a simple scissor. */
  private maskOutside(ctx: CanvasRenderingContext2D, area: PrintAreaDto, viewId: string): void {
    if (area.shape === 'rect' || (area.shape === 'path' && !area.path)) return;
    const bleed = area.bleedMm * MM_TO_PT;
    const { viewport } = this;
    ctx.save();
    ctx.setTransform(viewport.dpr, 0, 0, viewport.dpr, 0, 0);
    ctx.translate(viewport.panX, viewport.panY);
    ctx.scale(viewport.zoom, viewport.zoom);
    const rect = this.mockup.imageRect(area);
    const outer = new Path2D();
    const big = 1e5;
    outer.rect(-big, -big, 2 * big, 2 * big);
    outer.addPath(areaPath2D(area, bleed));
    ctx.clip(outer, 'evenodd');
    ctx.clearRect(-big, -big, 2 * big, 2 * big);
    this.mockup.drawBelow(ctx, viewId, area);
    if (!this.mockup.hasMockup(viewId)) {
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(rect?.x ?? -bleed, rect?.y ?? -bleed, rect?.w ?? area.widthPt + 2 * bleed, rect?.h ?? area.heightPt + 2 * bleed);
    }
    ctx.restore();
  }


  private paintSelection(ctx: CanvasRenderingContext2D): void {
    const { viewport } = this;
    const layers = this.store.selectedLayers();
    const hover = this.hoverId && !this.store.selection.includes(this.hoverId) ? this.store.layer(this.hoverId) : undefined;
    const outline = (layer: Layer, alpha: number, width: number): { x: number; y: number }[] => {
      const pts = layerCorners(layer).map((p) => viewport.docToScreen(p.x, p.y));
      ctx.strokeStyle = this.accent;
      ctx.globalAlpha = alpha;
      ctx.lineWidth = width;
      ctx.beginPath();
      pts.forEach((p, i) => (i ? ctx.lineTo(p.x, p.y) : ctx.moveTo(p.x, p.y)));
      ctx.closePath();
      ctx.stroke();
      ctx.globalAlpha = 1;
      return pts;
    };
    if (hover) outline(hover, 0.5, 1);
    for (const layer of layers) {
      const pts = outline(layer, 1, 1.5);
      if (layers.length !== 1 || isTransformFixed(layer)) continue;
      for (const handle of selectionHandles(layer, viewport)) {
        ctx.beginPath();
        if (handle.type === 'rotate') {
          ctx.moveTo((pts[0]!.x + pts[1]!.x) / 2, (pts[0]!.y + pts[1]!.y) / 2);
          ctx.lineTo(handle.x, handle.y);
          ctx.stroke();
          ctx.beginPath();
          ctx.arc(handle.x, handle.y, 6, 0, Math.PI * 2);
        } else {
          ctx.rect(handle.x - 5, handle.y - 5, 10, 10);
        }
        ctx.fillStyle = '#fff';
        ctx.fill();
        ctx.stroke();
      }
    }
  }

  async snapshot(viewId: string, maxSize = 600, withMockup = true): Promise<string | null> {
    const view = this.store.view(viewId);
    const area = view ? this.deps.areaFor(view.id) : undefined;
    if (!view || !area) return null;
    if (withMockup) await this.mockup.ready(view.id);
    const rect = withMockup ? this.mockup.imageRect(area) : null;
    const box = rect && this.mockup.hasMockup(view.id, true) ? rect : { x: 0, y: 0, w: area.widthPt, h: area.heightPt };
    const fine = previewDetail(maxSize);
    const scale = (maxSize / Math.max(box.w, box.h)) * fine;
    const off = document.createElement('canvas');
    off.width = Math.max(1, Math.round(box.w * scale));
    off.height = Math.max(1, Math.round(box.h * scale));
    const ctx = off.getContext('2d');
    if (!ctx) return null;
    ctx.scale(scale, scale);
    ctx.translate(-box.x, -box.y);
    if (withMockup) this.mockup.drawBelow(ctx, view.id, area, true);
    if (!this.mockup.hasMockup(view.id, true) || !withMockup) {
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, area.widthPt, area.heightPt);
    }
    const paint = (c: CanvasRenderingContext2D): void => {
      c.save();
      c.clip(areaPath2D(area, 0));
      for (const layer of view.layers) paintLayer(c, layer, { images: this.images, assetUrl: this.deps.assetUrl, proxy: false });
      c.restore();
    };
    if (withMockup) this.mockup.drawArtwork(ctx, area, scale, view.layers.some((l) => l.visible && l.blendMode !== 'normal'), paint);
    else paint(ctx);
    if (withMockup) this.mockup.drawAbove(ctx, view.id, area, true);
    try {
      return shrink(off, fine).toDataURL('image/png');
    } catch {
      return null;
    }
  }
}
