import { fillStyleFor } from './Paint';
import type { Layer, ImageLayer, PlaceholderLayer, QrLayer, BarcodeLayer, ShapeLayer, PathLayer } from '../../types/document';
import { assertNever } from '../../types/document';
import { shapePath } from '../../engine/vector/ShapeFactory';
import { drawText, drawField } from '../../engine/text/TextEngine';
import { encodeQr } from '../../engine/generator/QrCode';
import { encodeBarcode } from '../../engine/generator/Barcodes';
import type { ImageCache } from '../../engine/image/ImageCache';
import { layerMatrix } from '../geometry/Matrix';

export interface PaintContext {
  images: ImageCache;
  assetUrl: (assetId: string) => string | null;
  /** True during interaction: cheaper paths (no shadows, no filters). */
  proxy: boolean;
  /** Layer to leave out (the text being edited in place). */
  skipId?: string | null;
  /**
   * Text in empty photo frames ("Add your photo"), live designer only. Without
   * it (thumbnails, downloads) an empty frame paints nothing, like the print file.
   */
  frameHint?: string | null;
}

const pathCache = new Map<string, Path2D>();
const qrCache = new Map<string, boolean[][] | null>();

function cachedPath(key: string, d: string): Path2D {
  let path = pathCache.get(key);
  if (!path) {
    path = new Path2D(d);
    if (pathCache.size > 2000) pathCache.clear();
    pathCache.set(key, path);
  }
  return path;
}

/** Paints one layer (and its children) in document space. */
export function paintLayer(ctx: CanvasRenderingContext2D, layer: Layer, paint: PaintContext): void {
  if (!layer.visible || (paint.skipId && layer.id === paint.skipId)) return;
  if (layer.type === 'group') {
    ctx.save();
    ctx.globalAlpha *= layer.opacity;
    if (layer.blendMode !== 'normal') ctx.globalCompositeOperation = layer.blendMode as GlobalCompositeOperation;
    for (const child of layer.children) paintLayer(ctx, child, paint);
    ctx.restore();
    return;
  }
  ctx.save();
  const m = layerMatrix(layer);
  ctx.transform(m.a, m.b, m.c, m.d, m.e, m.f);
  ctx.globalAlpha *= layer.opacity;
  if (layer.blendMode !== 'normal') ctx.globalCompositeOperation = layer.blendMode as GlobalCompositeOperation;
  if (layer.shadow && !paint.proxy) {
    ctx.shadowColor = layer.shadow.color;
    ctx.shadowBlur = layer.shadow.blur;
    ctx.shadowOffsetX = layer.shadow.x;
    ctx.shadowOffsetY = layer.shadow.y;
  }
  switch (layer.type) {
    case 'shape':
      paintShape(ctx, layer);
      break;
    case 'path':
      paintPath(ctx, layer);
      break;
    case 'text':
      drawText(ctx, layer);
      break;
    case 'field':
      drawField(ctx, layer);
      break;
    case 'image':
    case 'placeholder':
      paintImage(ctx, layer, paint);
      break;
    case 'qrcode':
      paintQr(ctx, layer);
      break;
    case 'barcode':
      paintBarcode(ctx, layer);
      break;
    default:
      assertNever(layer);
  }
  ctx.restore();
}

function applyFill(ctx: CanvasRenderingContext2D, layer: Layer): boolean {
  if (!layer.gradient && (!layer.fill || layer.fill === 'transparent')) return false;
  ctx.fillStyle = fillStyleFor(ctx, layer);
  return true;
}

function strokeIfAny(ctx: CanvasRenderingContext2D, layer: Layer, path: Path2D): void {
  if (layer.stroke && layer.stroke !== 'transparent' && layer.strokeWidth > 0) {
    ctx.lineWidth = layer.strokeWidth;
    ctx.strokeStyle = layer.stroke;
    ctx.lineJoin = 'round';
    ctx.lineCap = layer.type === 'path' ? 'round' : 'butt';
    ctx.stroke(path);
  }
}

function paintShape(ctx: CanvasRenderingContext2D, layer: ShapeLayer): void {
  const d = shapePath(layer);
  const path = cachedPath(`s:${d}`, d);
  if (layer.shape === 'line') {
    ctx.lineWidth = Math.max(1, layer.height);
    ctx.strokeStyle = layer.fill ?? '#000';
    ctx.lineCap = 'round';
    ctx.stroke(path);
    return;
  }
  if (applyFill(ctx, layer)) ctx.fill(path);
  strokeIfAny(ctx, layer, path);
}

function paintPath(ctx: CanvasRenderingContext2D, layer: PathLayer): void {
  const [vx, vy, vw, vh] = layer.viewBox;
  ctx.scale(layer.width / Math.max(0.0001, vw), layer.height / Math.max(0.0001, vh));
  ctx.translate(-vx, -vy);
  const path = cachedPath(`p:${layer.d}`, layer.d);
  if (applyFill(ctx, layer)) ctx.fill(path, layer.fillRule);
  strokeIfAny(ctx, layer, path);
}

function paintImage(ctx: CanvasRenderingContext2D, layer: ImageLayer | PlaceholderLayer, paint: PaintContext): void {
  const url = layer.assetId ? paint.assetUrl(layer.assetId) : null;
  const image = url ? paint.images.get(url) : null;
  if (!image && layer.type === 'image' && layer.frame && !layer.assetId) {
    if (paint.frameHint) paintEmptyFrame(ctx, layer, paint.frameHint);
    return;
  }
  if (!image) {
    ctx.fillStyle = 'rgba(148,163,184,0.18)';
    ctx.fillRect(0, 0, layer.width, layer.height);
    ctx.strokeStyle = 'rgba(100,116,139,0.6)';
    ctx.setLineDash([6, 4]);
    ctx.lineWidth = 1.5;
    ctx.strokeRect(0.75, 0.75, layer.width - 1.5, layer.height - 1.5);
    ctx.setLineDash([]);
    if (layer.type === 'placeholder' && layer.label) {
      ctx.fillStyle = '#64748b';
      ctx.font = `${Math.max(8, Math.min(layer.width, layer.height) / 8)}px sans-serif`;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(layer.label, layer.width / 2, layer.height / 2);
    }
    return;
  }
  if (layer.filters && !paint.proxy && 'filter' in ctx) {
    const f = layer.filters;
    const parts: string[] = [];
    if (f.brightness !== undefined) parts.push(`brightness(${100 + f.brightness}%)`);
    if (f.contrast !== undefined) parts.push(`contrast(${100 + f.contrast}%)`);
    if (f.saturation !== undefined) parts.push(`saturate(${100 + f.saturation}%)`);
    if (f.grayscale) parts.push(`grayscale(${f.grayscale}%)`);
    if (f.sepia) parts.push(`sepia(${f.sepia}%)`);
    if (f.blur) parts.push(`blur(${f.blur}px)`);
    if (f.hue) parts.push(`hue-rotate(${f.hue}deg)`);
    if (f.invert) parts.push(`invert(${f.invert}%)`);
    if (parts.length) (ctx as CanvasRenderingContext2D & { filter: string }).filter = parts.join(' ');
  }
  const crop = layer.crop ?? { x: 0, y: 0, w: 1, h: 1 };
  const sw = image.width * crop.w;
  const sh = image.height * crop.h;
  const clip = imageClipPath(layer);
  if (clip) {
    ctx.save();
    ctx.clip(clip);
  }
  ctx.drawImage(image, image.width * crop.x, image.height * crop.y, sw, sh, 0, 0, layer.width, layer.height);
  if (layer.tint) {
    ctx.globalCompositeOperation = 'source-atop';
    ctx.fillStyle = layer.tint;
    ctx.fillRect(0, 0, layer.width, layer.height);
    ctx.globalCompositeOperation = 'source-over';
  }
  if (clip) ctx.restore();
  if (layer.stroke && layer.stroke !== 'transparent' && layer.strokeWidth > 0) {
    (ctx as CanvasRenderingContext2D & { filter: string }).filter = 'none';
    ctx.lineWidth = layer.strokeWidth;
    ctx.strokeStyle = layer.stroke;
    ctx.lineJoin = 'round';
    if (clip) ctx.stroke(clip);
    else ctx.strokeRect(0, 0, layer.width, layer.height);
  }
}

/** An empty photo frame in the designer: a soft box in the frame's shape with a picture icon and its label. */
function paintEmptyFrame(ctx: CanvasRenderingContext2D, layer: ImageLayer, hint: string): void {
  const w = layer.width;
  const hh = layer.height;
  const clip = imageClipPath(layer);
  const outline = clip ?? new Path2D(`M0 0H${w}V${hh}H0Z`);
  ctx.fillStyle = 'rgba(148,163,184,0.22)';
  ctx.fill(outline);
  ctx.save();
  ctx.clip(outline);
  const unit = Math.max(6, Math.min(w, hh) / 6);
  const cx = w / 2;
  const cy = hh / 2 - (layer.label || hint ? unit * 0.45 : 0);
  // Picture icon: a frame with a mountain and a sun.
  ctx.strokeStyle = '#64748b';
  ctx.fillStyle = '#64748b';
  ctx.lineWidth = Math.max(1, unit / 12);
  ctx.lineJoin = 'round';
  ctx.strokeRect(cx - unit * 0.6, cy - unit * 0.45, unit * 1.2, unit * 0.9);
  ctx.beginPath();
  ctx.moveTo(cx - unit * 0.5, cy + unit * 0.35);
  ctx.lineTo(cx - unit * 0.15, cy - unit * 0.05);
  ctx.lineTo(cx + unit * 0.1, cy + unit * 0.2);
  ctx.lineTo(cx + unit * 0.25, cy + unit * 0.08);
  ctx.lineTo(cx + unit * 0.5, cy + unit * 0.35);
  ctx.closePath();
  ctx.fill();
  ctx.beginPath();
  ctx.arc(cx + unit * 0.28, cy - unit * 0.2, unit * 0.1, 0, Math.PI * 2);
  ctx.fill();
  const text = layer.label || hint;
  if (text) {
    ctx.font = `600 ${Math.max(6, Math.min(unit * 0.42, (w * 0.9) / Math.max(4, text.length * 0.55)))}px Inter, system-ui, sans-serif`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.fillText(text, cx, cy + unit * 0.65, w * 0.9);
  }
  ctx.restore();
  ctx.strokeStyle = 'rgba(100,116,139,0.75)';
  ctx.setLineDash([6, 4]);
  ctx.lineWidth = 1.5;
  ctx.stroke(outline);
  ctx.setLineDash([]);
}

/** Mask shape or rounded corners as a path in layer space; null when the image is a plain rectangle. */
export function imageClipPath(layer: ImageLayer | PlaceholderLayer): Path2D | null {
  const mask = layer.mask && layer.mask !== 'none' ? layer.mask : null;
  const radius = layer.cornerRadius ?? 0;
  if (!mask && radius <= 0) return null;
  const d = shapePath({ shape: mask ?? 'rect', width: layer.width, height: layer.height, cornerRadius: radius, sides: 6, innerRadius: 0.5 });
  return cachedPath(`img:${mask ?? 'rect'}:${layer.width}:${layer.height}:${radius}`, d);
}

function paintQr(ctx: CanvasRenderingContext2D, layer: QrLayer): void {
  const key = `${layer.ecLevel}:${layer.data}`;
  let matrix = qrCache.get(key);
  if (matrix === undefined) {
    matrix = encodeQr(layer.data, layer.ecLevel);
    qrCache.set(key, matrix);
  }
  if (layer.background !== 'transparent') {
    ctx.fillStyle = layer.background;
    ctx.fillRect(0, 0, layer.width, layer.height);
  }
  if (!matrix) {
    ctx.fillStyle = '#94a3b8';
    ctx.font = `${Math.max(8, layer.width / 10)}px sans-serif`;
    ctx.textAlign = 'center';
    ctx.fillText('QR', layer.width / 2, layer.height / 2);
    return;
  }
  const cell = Math.min(layer.width, layer.height) / matrix.length;
  ctx.fillStyle = layer.color;
  matrix.forEach((row, r) => row.forEach((on, c) => {
    if (on) ctx.fillRect(c * cell, r * cell, cell + 0.02, cell + 0.02);
  }));
}

function paintBarcode(ctx: CanvasRenderingContext2D, layer: BarcodeLayer): void {
  // The same bars as the print files for every symbology.
  const bars = encodeBarcode(layer.symbology, layer.data);
  if (!bars) return;
  const modules = bars.reduce((sum, [b, s]) => sum + b + s, 0);
  const unit = layer.width / (modules + 20);
  let x = 10 * unit;
  const barH = layer.showText ? layer.height * 0.8 : layer.height;
  ctx.fillStyle = layer.color;
  for (const [b, s] of bars) {
    ctx.fillRect(x, 0, b * unit, barH);
    x += (b + s) * unit;
  }
  if (layer.showText) {
    ctx.font = `${layer.height * 0.15}px monospace`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'alphabetic';
    ctx.fillText(layer.data, layer.width / 2, layer.height * 0.97);
  }
}
