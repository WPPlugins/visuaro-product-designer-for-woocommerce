import type { PrintAreaDto, TemplateDto, TemplateLayerDto } from '../../types/config';
import type { ImageCache } from '../image/ImageCache';
import { detectGarment } from './GarmentMask';
import { keepsPhoto, measureRelief, recolorPixels, shadePixels, soften, type Relief } from './Fabric';

type Bitmap = ImageBitmap | HTMLImageElement;

/** Room around the print area, as a share of its longer side, for artwork that is moved to follow the product. */
const MARGIN = 0.05;
const SHADE_SIDE = 900;

/** Brightness of the photo behind a print area, with a margin around it. */
export interface AreaRelief {
  luma: Float32Array;
  width: number;
  height: number;
  /** Margin on every side in document points. */
  margin: number;
}

/**
 * Reshapes finished artwork for previews (an extension point). The canvas
 * covers the print area plus the relief's margin; `scale` is pixels per point.
 */
export type ArtworkFilter = (artwork: HTMLCanvasElement, area: PrintAreaDto, relief: AreaRelief | null, scale: number, category: string) => HTMLCanvasElement;

/**
 * Draws the product mockup behind (and occlusion in front of) the design.
 * Document space is the print area, so the base image is positioned such
 * that its print area rectangle (fractions of the image) lands on (0,0)-(w,h).
 *
 * Colorways:
 *  1. Product photos (a base without transparency, such as a JPEG) are
 *     recolored with their luminance kept, so folds survive. Only the garment
 *     changes: the uploaded colour mask marks it when present, otherwise it is
 *     detected from the print area outward (see GarmentMask), so faces, skin
 *     and backgrounds keep their colours.
 *  2. Transparent product art with a "colorable" mask (white silhouette) is
 *     tinted with multiply; without a mask its alpha shape is recolored.
 *
 * Realistic print: on product photos the light and shade of the photo also
 * falls across the design, in the editor and in previews. Print files are made
 * from the design alone and never contain it.
 */
export class MockupCompositor {
  private colorway: string | null = null;
  /** Workspace toggle: hide the product photo to see the artwork alone. */
  visible = true;
  /** Settings, General, Realistic print. */
  realistic = true;
  /** Set by an extension to reshape artwork in previews. */
  artworkFilter: ArtworkFilter | null = null;
  private reliefCache = new Map<string, AreaRelief | null>();
  private shadeCache = new Map<string, HTMLCanvasElement | null>();
  private photoCache = new Map<string, boolean>();
  private recolorCache = new Map<string, HTMLCanvasElement>();
  private lumaCache = new Map<string, Analysis>();

  constructor(private template: TemplateDto | null, private images: ImageCache) {}

  setColorway(hex: string | null): void {
    this.colorway = hex;
  }

  hasMockup(viewId: string, force = false): boolean {
    if (!force && !this.visible) return false;
    return !!this.template?.layers.some((l) => (l.view === viewId || l.view === '*') && l.url);
  }

  private hasMask(viewId: string): boolean {
    return !!this.template?.layers.some((l) => l.role === 'colorable' && (l.view === viewId || l.view === '*') && l.url);
  }

  /**
   * Rectangle of the base image in document units for a view, or null when the template has no placement.
   * The print area sits inside the box the merchant drew on the photo, at its true proportions and centred,
   * and the photo keeps its own proportions. A box whose shape differs from the area's millimetres therefore
   * never stretches the product and never pushes the area outside the box, matching the template editor.
   */
  imageRect(area: PrintAreaDto): { x: number; y: number; w: number; h: number } | null {
    const m = area.mockup;
    if (!m || !m.w || !m.h) return null;
    const base = this.template?.layers.find((l) => l.role === 'base' && (l.view === area.viewId || l.view === '*') && l.url);
    const size = base?.url ? this.images.size(base.url) : null;
    if (!size || !size.width || !size.height) {
      const w = area.widthPt / m.w;
      const h = area.heightPt / m.h;
      return { x: -(m.x ?? 0) * w, y: -(m.y ?? 0) * h, w, h };
    }
    const boxW = m.w * size.width;
    const boxH = m.h * size.height;
    const scale = Math.min(boxW / area.widthPt, boxH / area.heightPt);
    const left = (m.x ?? 0) * size.width + (boxW - area.widthPt * scale) / 2;
    const top = (m.y ?? 0) * size.height + (boxH - area.heightPt * scale) / 2;
    return { x: -left / scale, y: -top / scale, w: size.width / scale, h: size.height / scale };
  }

  drawBelow(ctx: CanvasRenderingContext2D, viewId: string, area: PrintAreaDto, force = false): void {
    if (force || this.visible) this.draw(ctx, viewId, area, ['base', 'colorable', 'shadow', 'highlight', 'texture']);
  }

  drawAbove(ctx: CanvasRenderingContext2D, viewId: string, area: PrintAreaDto, force = false): void {
    if (force || this.visible) this.draw(ctx, viewId, area, ['overprint', 'occlusion']);
  }

  /** Loads every image of a view, so a preview of a side that was never opened is complete. */
  async ready(viewId: string): Promise<void> {
    await Promise.all((this.template?.layers ?? []).filter((l) => l.url && (l.view === viewId || l.view === '*')).map((l) => this.images.load(l.url!)));
  }

  private baseOf(viewId: string): TemplateLayerDto | undefined {
    return this.template?.layers.find((l) => l.role === 'base' && (l.view === viewId || l.view === '*') && l.url);
  }

  /** A photo has no transparent pixels; drawn product art does. */
  private isPhoto(url: string, image: Bitmap): boolean {
    let photo = this.photoCache.get(url);
    if (photo === undefined) {
      const px = pixelsOf(image, 64, 64);
      photo = true;
      for (let p = 3; p < px.length; p += 4) if (px[p]! < 250) { photo = false; break; }
      this.photoCache.set(url, photo);
    }
    return photo;
  }

  /** Brightness behind the print area, or null for drawn mockups, missing photos and photos the browser may not read. */
  private relief(area: PrintAreaDto): AreaRelief | null {
    const base = this.baseOf(area.viewId);
    const image = base ? this.images.get(base.url!) : null;
    const rect = image ? this.imageRect(area) : null;
    if (!image || !rect) return null;
    const key = `${base!.url}|${area.key}|${rect.x.toFixed(2)},${rect.y.toFixed(2)},${rect.w.toFixed(2)}`;
    const hit = this.reliefCache.get(key);
    if (hit !== undefined) return hit;
    let result: AreaRelief | null = null;
    try {
      if (this.isPhoto(base!.url!, image)) {
        const margin = Math.max(area.widthPt, area.heightPt) * MARGIN;
        const w = area.widthPt + 2 * margin;
        const h = area.heightPt + 2 * margin;
        const scale = Math.min(SHADE_SIDE / Math.max(w, h), (image.width / rect.w) * 1.5);
        const width = Math.max(2, Math.round(w * scale));
        const height = Math.max(2, Math.round(h * scale));
        const off = document.createElement('canvas');
        off.width = width;
        off.height = height;
        const octx = off.getContext('2d', { willReadFrequently: true })!;
        octx.setTransform(width / w, 0, 0, height / h, 0, 0);
        octx.drawImage(image, rect.x + margin, rect.y + margin, rect.w, rect.h);
        const px = octx.getImageData(0, 0, width, height).data;
        const luma = new Float32Array(width * height);
        for (let i = 0, p = 0; i < luma.length; i++, p += 4) luma[i] = 0.2126 * px[p]! + 0.7152 * px[p + 1]! + 0.0722 * px[p + 2]!;
        result = { luma, width, height, margin };
      }
    } catch {
      result = null;
    }
    this.reliefCache.set(key, result);
    return result;
  }

  private shade(area: PrintAreaDto): { image: HTMLCanvasElement; margin: number } | null {
    const relief = this.realistic ? this.relief(area) : null;
    if (!relief) return null;
    const key = `${this.baseOf(area.viewId)!.url}|${area.key}|${relief.width}x${relief.height}`;
    let image = this.shadeCache.get(key);
    if (image === undefined) {
      image = document.createElement('canvas');
      image.width = relief.width;
      image.height = relief.height;
      const luma = soften(relief.luma.slice(), relief.width, relief.height, 1);
      const data = image.getContext('2d')!.createImageData(relief.width, relief.height);
      data.data.set(shadePixels(luma, measureRelief(luma)));
      image.getContext('2d')!.putImageData(data, 0, 0);
      this.shadeCache.set(key, image);
    }
    return image ? { image, margin: relief.margin } : null;
  }

  /** True when the photo's light and shade should fall across the design. */
  shades(area: PrintAreaDto, force = false): boolean {
    return (force || this.visible) && !!this.shade(area);
  }

  /**
   * Lays the photo's light and shade over artwork that is already painted.
   * `art` holds the artwork alone; `from` is the part of it to use in pixels
   * and `to` where that part sits in document points. Only pixels the artwork
   * covers are touched.
   */
  shadeOver(ctx: CanvasRenderingContext2D, area: PrintAreaDto, art: CanvasImageSource, from: Box, to: Box, force = false): void {
    const shade = force || this.visible ? this.shade(area) : null;
    const width = Math.round(from.w);
    const height = Math.round(from.h);
    if (!shade || width < 1 || height < 1) return;
    if (!this.scratch) this.scratch = document.createElement('canvas');
    const off = this.scratch;
    if (off.width !== width || off.height !== height) {
      off.width = width;
      off.height = height;
    }
    const octx = off.getContext('2d')!;
    octx.setTransform(1, 0, 0, 1, 0, 0);
    octx.globalCompositeOperation = 'copy';
    octx.drawImage(art, from.x, from.y, from.w, from.h, 0, 0, width, height);
    octx.globalCompositeOperation = 'source-in';
    const sx = width / to.w;
    const sy = height / to.h;
    octx.drawImage(shade.image, (-shade.margin - to.x) * sx, (-shade.margin - to.y) * sy, (area.widthPt + 2 * shade.margin) * sx, (area.heightPt + 2 * shade.margin) * sy);
    octx.globalCompositeOperation = 'source-over';
    ctx.drawImage(off, 0, 0, width, height, to.x, to.y, to.w, to.h);
  }
  private scratch: HTMLCanvasElement | null = null;

  /**
   * Draws the design for a preview: painted once, reshaped by the extension
   * when there is one, then shaded. `scale` is pixels per document point.
   * Layers that blend with the product keep doing so, which rules out reshaping.
   */
  drawArtwork(ctx: CanvasRenderingContext2D, area: PrintAreaDto, scale: number, blends: boolean, paint: (ctx: CanvasRenderingContext2D) => void): void {
    const shaded = this.shades(area, true);
    const filter = blends || !this.realistic ? null : this.artworkFilter;
    if (!shaded && !filter) { paint(ctx); return; }
    const margin = Math.max(area.widthPt, area.heightPt) * MARGIN;
    const to = { x: -margin, y: -margin, w: area.widthPt + 2 * margin, h: area.heightPt + 2 * margin };
    let art = document.createElement('canvas');
    art.width = Math.max(1, Math.round(to.w * scale));
    art.height = Math.max(1, Math.round(to.h * scale));
    const actx = art.getContext('2d')!;
    actx.setTransform(art.width / to.w, 0, 0, art.height / to.h, 0, 0);
    actx.translate(margin, margin);
    paint(actx);
    if (filter) {
      art = filter(art, area, this.relief(area), scale, this.template?.category ?? '');
      ctx.drawImage(art, to.x, to.y, to.w, to.h);
    } else {
      paint(ctx);
    }
    this.shadeOver(ctx, area, art, { x: 0, y: 0, w: art.width, h: art.height }, to, true);
  }

  private draw(ctx: CanvasRenderingContext2D, viewId: string, area: PrintAreaDto, roles: string[]): void {
    if (!this.template) return;
    const rect = this.imageRect(area);
    if (!rect) return;
    const useRecolor = !!this.colorway && !this.hasMask(viewId);
    const base = this.template.layers.find((l) => l.role === 'base' && (l.view === viewId || l.view === '*') && l.url);
    const maskLayer = this.template.layers.find((l) => l.role === 'colorable' && (l.view === viewId || l.view === '*') && l.url);
    const baseImage = base ? this.images.get(base.url!) : null;
    const maskImage = maskLayer ? this.images.get(maskLayer.url!) : null;
    // A mask still loading means one frame without recolour; the image cache redraws when it arrives.
    const photoMode = !!this.colorway && !!baseImage && (!maskLayer || !!maskImage) && this.analyse(base!.url!, baseImage, area, maskLayer && maskImage ? { url: maskLayer.url!, image: maskImage } : null).photo;
    for (const layer of this.template.layers) {
      if (!layer.url || !roles.includes(layer.role) || (layer.view !== viewId && layer.view !== '*')) continue;
      const image = this.images.get(layer.url);
      if (!image) continue;
      ctx.save();
      ctx.globalAlpha = layer.opacity;
      const blend = layer.role === 'shadow' ? 'multiply' : layer.role === 'highlight' ? 'screen' : layer.role === 'texture' ? 'overlay' : layer.blend;
      ctx.globalCompositeOperation = (blend as GlobalCompositeOperation) || 'source-over';
      if (layer.role === 'colorable') {
        if (this.colorway && !photoMode) {
          ctx.globalCompositeOperation = 'multiply';
          ctx.drawImage(this.tintedMask(layer, image, this.colorway), rect.x, rect.y, rect.w, rect.h);
        }
      } else if (layer.role === 'overprint') {
        // Parts of the photo that lie on top of the print, such as drawstrings. The layer marks them; the pixels come from the photo in its current colour.
        if (base && baseImage) ctx.drawImage(this.cutFromPhoto(layer, image, base, baseImage, photoMode ? this.recolored(base, baseImage, this.colorway!, area, maskLayer && maskImage ? { url: maskLayer.url!, image: maskImage } : null) : null), rect.x, rect.y, rect.w, rect.h);
      } else if (layer.role === 'base' && photoMode) {
        ctx.drawImage(this.recolored(layer, image, this.colorway!, area, maskLayer && maskImage ? { url: maskLayer.url!, image: maskImage } : null), rect.x, rect.y, rect.w, rect.h);
      } else if (layer.role === 'base' && useRecolor) {
        ctx.drawImage(this.recolored(layer, image, this.colorway!, area, null), rect.x, rect.y, rect.w, rect.h);
      } else {
        ctx.drawImage(image, rect.x, rect.y, rect.w, rect.h);
      }
      ctx.restore();
    }
  }

  private cutFromPhoto(layer: TemplateLayerDto, shape: Bitmap, base: TemplateLayerDto, photo: Bitmap, recolored: HTMLCanvasElement | null): HTMLCanvasElement {
    const key = `cut:${layer.url}:${base.url}:${recolored ? this.colorway : ''}`;
    const hit = this.recolorCache.get(key);
    if (hit) return hit;
    const off = document.createElement('canvas');
    off.width = Math.max(1, Math.round(shape.width));
    off.height = Math.max(1, Math.round(shape.height));
    const octx = off.getContext('2d')!;
    octx.drawImage(shape, 0, 0);
    octx.globalCompositeOperation = 'source-in';
    octx.drawImage(recolored ?? photo, 0, 0, off.width, off.height);
    this.remember(key, off);
    return off;
  }

  private tintedMask(layer: TemplateLayerDto, image: Bitmap, hex: string): HTMLCanvasElement {
    const key = `mask:${layer.url}:${hex}`;
    const hit = this.recolorCache.get(key);
    if (hit) return hit;
    const off = document.createElement('canvas');
    off.width = Math.max(1, Math.round(image.width));
    off.height = Math.max(1, Math.round(image.height));
    const octx = off.getContext('2d')!;
    octx.drawImage(image, 0, 0);
    octx.globalCompositeOperation = 'source-in';
    octx.fillStyle = hex;
    octx.fillRect(0, 0, off.width, off.height);
    this.remember(key, off);
    return off;
  }

  /** Luminance preserving recolor of the base photo inside the garment mask (uploaded or detected). */
  private recolored(layer: TemplateLayerDto, image: Bitmap, hex: string, area: PrintAreaDto, maskSource: MaskSource | null): HTMLCanvasElement {
    const analysis = this.analyse(layer.url!, image, area, maskSource);
    const key = `recolor:${analysis.key}:${hex}`;
    const hit = this.recolorCache.get(key);
    if (hit) return hit;
    const off = document.createElement('canvas');
    off.width = analysis.width;
    off.height = analysis.height;
    const octx = off.getContext('2d')!;
    octx.drawImage(image, 0, 0, analysis.width, analysis.height);
    const target = hexToRgb(hex);
    if (!analysis.photo || !keepsPhoto(target, analysis.relief)) {
      const data = octx.getImageData(0, 0, analysis.width, analysis.height);
      recolorPixels(data.data, analysis.luma, analysis.mask, analysis.relief, target);
      octx.putImageData(data, 0, 0);
    }
    this.remember(key, off);
    return off;
  }

  /**
   * One time analysis of a base image: per pixel luminance, a soft garment
   * mask and how strongly its folds show. Transparent art uses its alpha;
   * photos use the uploaded mask, else the garment detected from the print
   * area, else (nothing plausible found) distance from the corner background.
   */
  private analyse(url: string, image: Bitmap, area: PrintAreaDto, maskSource: MaskSource | null): Analysis {
    const m = area.mockup ?? {};
    const seed = { x: m.x ?? 0, y: m.y ?? 0, w: m.w ?? 1, h: m.h ?? 1 };
    const key = `${url}|${maskSource?.url ?? `${seed.x.toFixed(4)},${seed.y.toFixed(4)},${seed.w.toFixed(4)},${seed.h.toFixed(4)}`}`;
    const cached = this.lumaCache.get(key);
    if (cached) return cached;
    const maxSide = 1400;
    const scale = Math.min(1, maxSide / Math.max(image.width, image.height));
    const width = Math.max(1, Math.round(image.width * scale));
    const height = Math.max(1, Math.round(image.height * scale));
    const px = pixelsOf(image, width, height);
    const n = width * height;
    const luma = new Float32Array(n);
    let mask: Uint8Array = new Uint8Array(n);
    let alphaBased = false;
    for (let p = 3; p < px.length; p += 4) if (px[p]! < 250) { alphaBased = true; break; }
    for (let i = 0, p = 0; i < n; i++, p += 4) luma[i] = 0.2126 * px[p]! + 0.7152 * px[p + 1]! + 0.0722 * px[p + 2]!;
    if (alphaBased) {
      for (let i = 0; i < n; i++) mask[i] = px[i * 4 + 3]!;
    } else if (maskSource) {
      const mp = pixelsOf(maskSource.image, width, height);
      let maskAlpha = false;
      for (let p = 3; p < mp.length; p += 4) if (mp[p]! < 250) { maskAlpha = true; break; }
      for (let i = 0, p = 0; i < n; i++, p += 4) mask[i] = maskAlpha ? mp[p + 3]! : Math.round(0.2126 * mp[p]! + 0.7152 * mp[p + 1]! + 0.0722 * mp[p + 2]!);
    } else {
      const found = area.mockup?.w && area.mockup.h ? detectGarment(px, width, height, seed) : null;
      if (found) {
        mask = found.mask;
      } else {
        const corners = [0, (width - 1) * 4, (height - 1) * width * 4, (n - 1) * 4];
        const bg = corners.map((c) => [px[c]!, px[c + 1]!, px[c + 2]!] as const);
        for (let i = 0, p = 0; i < n; i++, p += 4) {
          let minDist = 1e9;
          for (const c of bg) minDist = Math.min(minDist, Math.abs(px[p]! - c[0]) + Math.abs(px[p + 1]! - c[1]) + Math.abs(px[p + 2]! - c[2]));
          mask[i] = Math.max(0, Math.min(255, (minDist - 24) * 6));
        }
      }
    }
    const result: Analysis = { key, luma, mask, width, height, relief: measureRelief(luma, mask), photo: !alphaBased };
    if (this.lumaCache.size > 8) {
      const first = this.lumaCache.keys().next().value;
      if (first) this.lumaCache.delete(first);
    }
    this.lumaCache.set(key, result);
    return result;
  }

  private remember(key: string, canvas: HTMLCanvasElement): void {
    if (this.recolorCache.size > 24) {
      const first = this.recolorCache.keys().next().value;
      if (first) this.recolorCache.delete(first);
    }
    this.recolorCache.set(key, canvas);
  }
}

interface MaskSource { url: string; image: Bitmap }

interface Box { x: number; y: number; w: number; h: number }

interface Analysis { key: string; luma: Float32Array; mask: Uint8Array; width: number; height: number; relief: Relief; photo: boolean }

function pixelsOf(image: Bitmap, width: number, height: number): Uint8ClampedArray {
  const off = document.createElement('canvas');
  off.width = width;
  off.height = height;
  const octx = off.getContext('2d', { willReadFrequently: true })!;
  octx.drawImage(image, 0, 0, width, height);
  return octx.getImageData(0, 0, width, height).data;
}

function hexToRgb(hex: string): { r: number; g: number; b: number } {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex.trim());
  if (!m) return { r: 128, g: 128, b: 128 };
  const v = parseInt(m[1]!, 16);
  return { r: (v >> 16) & 255, g: (v >> 8) & 255, b: v & 255 };
}
