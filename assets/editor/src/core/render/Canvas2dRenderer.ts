import { previewDetail, shrink } from './Paint';
import { areaPath2D, areaSafePath2D } from '../geometry/AreaShape';
import type { PixelFilter, Renderer, SnapGuide } from './Renderer';
import type { DocumentStore } from '../state/DocumentStore';
import type { Viewport } from './Viewport';
import type { ImageCache } from '../../engine/image/ImageCache';
import type { MockupCompositor } from '../../engine/mockup/MockupCompositor';
import type { PrintAreaDto } from '../../types/config';
import type { Layer } from '../../types/document';
import { paintLayer } from './LayerPainter';
import { selectionHandles } from './SelectionHandles';
import { isTransformFixed } from '../state/LayerConstraints';
import { layerCorners } from '../geometry/Matrix';

export interface RendererDeps {
  areaFor: (viewId: string) => PrintAreaDto | undefined;
  assetUrl: (assetId: string) => string | null;
  frameHint?: () => string | null;
}

const MM_TO_PT = 72 / 25.4;

type LayerPaintContext = Parameters<typeof paintLayer>[2];

/**
 * Single requestAnimationFrame loop. Anything that changes calls invalidate();
 * the frame is painted at most once per display refresh. During pointer
 * interaction "proxy" mode skips expensive effects, then a full frame is
 * scheduled on idle.
 */
export class Canvas2dRenderer implements Renderer {
  readonly backend = 'canvas2d' as const;
  /** Extra screen space painter run after the selection (collaborator cursors). */
  overlayPainter: ((ctx: CanvasRenderingContext2D) => void) | null = null;
  guides: SnapGuide[] = [];
  editingId: string | null = null;
  gridMm = 0;
  private frames = 0;
  private totalMs = 0;
  private maxMs = 0;

  stats(): { frames: number; avgMs: number; maxMs: number } {
    const s = { frames: this.frames, avgMs: this.frames ? this.totalMs / this.frames : 0, maxMs: this.maxMs };
    this.frames = 0;
    this.totalMs = 0;
    this.maxMs = 0;
    return s;
  }

  private ctx: CanvasRenderingContext2D;
  private dirty = true;
  private raf = 0;
  private running = false;
  public proxy = false;
  private shadeMs = 0;
  public hoverId: string | null = null;
  public showGuides = true;
  public accent = '#2563eb';
  public pixelFilter: PixelFilter | null = null;
  private idleTimer = 0;
  private artwork: HTMLCanvasElement | null = null;

  constructor(private canvas: HTMLCanvasElement, private store: DocumentStore, private viewport: Viewport, private images: ImageCache, private mockup: MockupCompositor, private deps: RendererDeps) {
    const ctx = canvas.getContext('2d', { alpha: true });
    if (!ctx) throw new Error('Canvas 2D unavailable');
    this.ctx = ctx;
    store.subscribe(() => this.invalidate());
    images.onChange(() => this.invalidate());
  }

  invalidate(): void {
    this.dirty = true;
  }

  setProxy(on: boolean): void {
    this.proxy = on;
    if (!on) {
      window.clearTimeout(this.idleTimer);
      this.idleTimer = window.setTimeout(() => this.invalidate(), 16);
    }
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
        this.paint();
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
  }

  resize(): void {
    const rect = this.canvas.getBoundingClientRect();
    const dpr = Math.min(3, window.devicePixelRatio || 1);
    this.viewport.width = rect.width;
    this.viewport.height = rect.height;
    this.viewport.dpr = dpr;
    this.canvas.width = Math.max(1, Math.round(rect.width * dpr));
    this.canvas.height = Math.max(1, Math.round(rect.height * dpr));
    this.invalidate();
  }

  private paint(): void {
    const { ctx, viewport } = this;
    const view = this.store.view();
    const area = view ? this.deps.areaFor(view.id) : undefined;
    ctx.setTransform(viewport.dpr, 0, 0, viewport.dpr, 0, 0);
    ctx.clearRect(0, 0, viewport.width, viewport.height);
    if (!view || !area) return;
    ctx.save();
    ctx.translate(viewport.panX, viewport.panY);
    ctx.scale(viewport.zoom, viewport.zoom);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = this.proxy ? 'low' : 'high';

    this.mockup.drawBelow(ctx, view.id, area);
    if (!this.mockup.hasMockup(view.id)) {
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, area.widthPt, area.heightPt);
    }
    if (view.background && view.background !== 'transparent') {
      ctx.fillStyle = view.background;
      ctx.fillRect(0, 0, area.widthPt, area.heightPt);
    }
    const paintCtx = { images: this.images, assetUrl: this.deps.assetUrl, proxy: this.proxy, skipId: this.editingId, frameHint: this.deps.frameHint?.() ?? null };
    const bleed = area.bleedMm * MM_TO_PT;
    const proofing = !!this.pixelFilter && this.pixelFilter.active && !this.proxy;
    this.paintGridAndGuides(ctx, area, 'grid');
    if (proofing) {
      this.paintProofed(view.layers, area, bleed, paintCtx);
    } else {
      ctx.save();
      ctx.clip(areaPath2D(area, bleed));
      for (const layer of view.layers) paintLayer(ctx, layer, paintCtx);
      ctx.restore();
    }
    // Skipped while dragging: it needs the artwork on its own, so it paints twice.
    // The shade stays while something is dragged, unless this device is too slow for it.
    if ((!this.proxy || this.shadeMs < 10) && this.mockup.shades(area)) {
      const started = performance.now();
      this.paintShade(view.layers, area, bleed, paintCtx, proofing);
      this.shadeMs = performance.now() - started;
    }
    this.mockup.drawAbove(ctx, view.id, area);
    if (this.showGuides) this.paintGuides(area);
    this.paintGridAndGuides(ctx, area, 'guides');
    ctx.restore();
    this.paintSelection();
    if (this.overlayPainter) {
      ctx.save();
      ctx.setTransform(this.viewport.dpr, 0, 0, this.viewport.dpr, 0, 0);
      this.overlayPainter(ctx);
      ctx.restore();
    }
  }

  /** The product photo's light and shade over the design. */
  private paintShade(layers: Layer[], area: PrintAreaDto, bleed: number, paintCtx: LayerPaintContext, painted: boolean): void {
    if (!painted && !this.paintArtwork(layers, area, bleed, paintCtx)) return;
    const art = this.artwork!;
    this.ctx.save();
    this.ctx.clip(areaPath2D(area, bleed));
    this.mockup.shadeOver(this.ctx, area, art, { x: 0, y: 0, w: art.width, h: art.height }, { x: -bleed, y: -bleed, w: area.widthPt + 2 * bleed, h: area.heightPt + 2 * bleed });
    this.ctx.restore();
  }

  /** Paints the layers alone into the offscreen buffer at screen resolution. */
  private paintArtwork(layers: Layer[], area: PrintAreaDto, bleed: number, paintCtx: LayerPaintContext): CanvasRenderingContext2D | null {
    const { viewport } = this;
    const w = Math.max(1, Math.round((area.widthPt + 2 * bleed) * viewport.zoom * viewport.dpr));
    const h = Math.max(1, Math.round((area.heightPt + 2 * bleed) * viewport.zoom * viewport.dpr));
    if (!this.artwork) this.artwork = document.createElement('canvas');
    if (this.artwork.width !== w || this.artwork.height !== h) {
      this.artwork.width = w;
      this.artwork.height = h;
    }
    const octx = this.artwork.getContext('2d', { willReadFrequently: true });
    if (!octx) return null;
    octx.setTransform(1, 0, 0, 1, 0, 0);
    octx.clearRect(0, 0, w, h);
    octx.scale(viewport.zoom * viewport.dpr, viewport.zoom * viewport.dpr);
    octx.translate(bleed, bleed);
    for (const layer of layers) paintLayer(octx, layer, paintCtx);
    return octx;
  }

  /** Renders the artwork to an offscreen buffer at screen resolution, runs the pixel filter over it, then composites it. */
  private paintProofed(layers: Layer[], area: PrintAreaDto, bleed: number, paintCtx: LayerPaintContext): void {
    const octx = this.paintArtwork(layers, area, bleed, paintCtx);
    if (!octx || !this.artwork) return;
    const { width: w, height: h } = this.artwork;
    if (w * h <= 4_000_000) {
      const data = octx.getImageData(0, 0, w, h);
      this.pixelFilter!.apply(data);
      octx.putImageData(data, 0, 0);
    }
    this.ctx.save();
    this.ctx.clip(areaPath2D(area, bleed));
    this.ctx.drawImage(this.artwork, -bleed, -bleed, area.widthPt + 2 * bleed, area.heightPt + 2 * bleed);
    this.ctx.restore();
  }


  /** Grid (behind the design) and smart guides (in front), both in document space. */
  private paintGridAndGuides(ctx: CanvasRenderingContext2D, area: PrintAreaDto, phase: 'grid' | 'guides'): void {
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

  private paintGuides(area: PrintAreaDto): void {
    const { ctx, viewport } = this;
    const px = 1 / viewport.zoom;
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


  private paintSelection(): void {
    const { ctx, viewport } = this;
    const layers = this.store.selectedLayers();
    const hover = this.hoverId && !this.store.selection.includes(this.hoverId) ? this.store.layer(this.hoverId) : undefined;
    if (hover) {
      const pts = layerCorners(hover).map((p) => viewport.docToScreen(p.x, p.y));
      ctx.strokeStyle = this.accent;
      ctx.globalAlpha = 0.5;
      ctx.lineWidth = 1;
      ctx.beginPath();
      pts.forEach((p, i) => (i ? ctx.lineTo(p.x, p.y) : ctx.moveTo(p.x, p.y)));
      ctx.closePath();
      ctx.stroke();
      ctx.globalAlpha = 1;
    }
    for (const layer of layers) {
      const pts = layerCorners(layer).map((p) => viewport.docToScreen(p.x, p.y));
      ctx.strokeStyle = this.accent;
      ctx.lineWidth = 1.5;
      ctx.beginPath();
      pts.forEach((p, i) => (i ? ctx.lineTo(p.x, p.y) : ctx.moveTo(p.x, p.y)));
      ctx.closePath();
      ctx.stroke();
      if (layers.length !== 1 || isTransformFixed(layer)) continue;
      for (const handle of selectionHandles(layer, viewport)) {
        ctx.beginPath();
        if (handle.type === 'rotate') {
          ctx.moveTo(pts[0]!.x + (pts[1]!.x - pts[0]!.x) / 2, pts[0]!.y + (pts[1]!.y - pts[0]!.y) / 2);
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

  /** Renders a view to a PNG data URL for thumbnails, without guides or selection. */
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
