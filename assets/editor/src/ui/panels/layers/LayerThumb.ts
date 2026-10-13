import type { Layer } from '../../../types/document';
import { paintLayer, type PaintContext } from '../../../core/render/LayerPainter';
import { layerBounds } from '../../../core/geometry/Matrix';

const cache = new Map<string, string>();

/** Small raster preview of a layer, cached by content so the layers list stays fast. */
export function layerThumb(layer: Layer, paint: PaintContext, size = 56): string {
  const key = `${size}:${JSON.stringify(layer)}:${paint.assetUrl(('assetId' in layer ? layer.assetId : '') as string) ? paint.images.get(paint.assetUrl((layer as { assetId: string }).assetId) ?? '') ? 1 : 0 : 0}`;
  const hit = cache.get(key);
  if (hit) return hit;
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext('2d');
  if (!ctx) return '';
  const b = layerBounds(layer);
  const scale = (size - 8) / Math.max(1, b.w, b.h);
  ctx.translate(size / 2, size / 2);
  ctx.scale(scale, scale);
  ctx.translate(-(b.x + b.w / 2), -(b.y + b.h / 2));
  paintLayer(ctx, { ...layer, visible: true, opacity: 1, shadow: undefined } as Layer, { ...paint, proxy: true });
  let url = '';
  try {
    url = canvas.toDataURL('image/png');
  } catch {
    url = '';
  }
  if (cache.size > 400) cache.clear();
  cache.set(key, url);
  return url;
}
