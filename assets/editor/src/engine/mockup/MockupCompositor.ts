import type { PrintAreaDto, TemplateDto, TemplateLayerDto } from '../../types/config';
import type { ImageCache } from '../image/ImageCache';
import { detectGarment } from './GarmentMask';

type Bitmap = ImageBitmap | HTMLImageElement;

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
 */
export class MockupCompositor {
  private colorway: string | null = null;
  /** Workspace toggle: hide the product photo to see the artwork alone. */
  visible = true;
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
    if (force || this.visible) this.draw(ctx, viewId, area, ['occlusion']);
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
    const data = octx.getImageData(0, 0, analysis.width, analysis.height);
    const px = data.data;
    const { luma, mask } = analysis;
    // Target luminance so mid tones of the photo map to the chosen color, highlights stay lighter, shadows darker.
    const targetLuma = 0.2126 * target.r + 0.7152 * target.g + 0.0722 * target.b;
    for (let i = 0, p = 0; i < luma.length; i++, p += 4) {
      if (!mask[i]) continue;
      const l = luma[i]!;
      // Shade factor around the garment's own mid luminance, clamped so white and black targets still show folds.
      const shade = l / Math.max(0.05, analysis.mid);
      let r: number;
      let g: number;
      let b: number;
      if (shade <= 1) {
        r = target.r * shade;
        g = target.g * shade;
        b = target.b * shade;
      } else {
        const t = Math.min(1, (shade - 1) / 1.2);
        r = target.r + (255 - target.r) * t * 0.9;
        g = target.g + (255 - target.g) * t * 0.9;
        b = target.b + (255 - target.b) * t * 0.9;
      }
      if (targetLuma < 40) {
        const lift = (l - analysis.mid) * 0.35;
        r = Math.max(0, r + lift);
        g = Math.max(0, g + lift);
        b = Math.max(0, b + lift);
      }
      const a = mask[i]! / 255;
      px[p] = Math.round(px[p]! * (1 - a) + Math.min(255, r) * a);
      px[p + 1] = Math.round(px[p + 1]! * (1 - a) + Math.min(255, g) * a);
      px[p + 2] = Math.round(px[p + 2]! * (1 - a) + Math.min(255, b) * a);
    }
    octx.putImageData(data, 0, 0);
    this.remember(key, off);
    return off;
  }

  /**
   * One time analysis of a base image: per pixel luminance, a soft garment
   * mask and the garment's mid luminance. Transparent art uses its alpha;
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
    let sum = 0;
    let count = 0;
    for (let i = 0; i < n; i++) {
      if (mask[i]! > 128) {
        sum += luma[i]!;
        count++;
      }
    }
    const result: Analysis = { key, luma, mask, width, height, mid: count ? sum / count : 128, photo: !alphaBased };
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

interface Analysis { key: string; luma: Float32Array; mask: Uint8Array; width: number; height: number; mid: number; photo: boolean }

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
