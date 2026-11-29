import type { ImageLayer, Layer } from '../../types/document';
import { layerMatrix } from '../geometry/Matrix';

/**
 * Photo frames: an image layer the store marks as a frame keeps its place,
 * size and shape; a customer's photo fills it (cover fit) and is moved or
 * zoomed inside it by changing only the crop. Position and size never change,
 * so "Lock position and size" and the server's transform check still hold.
 * An empty frame has no asset: it shows an "Add your photo" box in the
 * designer and prints nothing.
 */

export type Crop = { x: number; y: number; w: number; h: number };

/** Largest zoom offered (the photo at 5 times its cover size). */
export const MAX_FRAME_ZOOM = 5;

export function isFrame(l: Layer | undefined | null): l is ImageLayer {
  return !!l && l.type === 'image' && !!l.frame;
}

export function isEmptyFrame(l: Layer | undefined | null): l is ImageLayer {
  return isFrame(l) && !l.assetId;
}

/** Shown width over height of the frame on the product. */
function boxRatio(l: Layer): number {
  const w = l.width * Math.abs(l.scaleX || 1);
  const hh = l.height * Math.abs(l.scaleY || 1);
  return w > 0 && hh > 0 ? w / hh : 1;
}

const clamp = (v: number, lo: number, hi: number): number => Math.min(hi, Math.max(lo, v));

/**
 * Crop that fills a frame with a photo without stretching it, at a zoom
 * (1 = the whole short side visible) around a centre point (fractions of the photo).
 */
export function coverCrop(photo: { width: number; height: number }, frame: Layer, zoom = 1, cx = 0.5, cy = 0.5): Crop {
  const ratio = photo.width > 0 && photo.height > 0 ? photo.width / photo.height : 1;
  const box = boxRatio(frame);
  const z = clamp(zoom, 1, MAX_FRAME_ZOOM);
  let w = ratio > box ? box / ratio : 1;
  let hh = ratio > box ? 1 : ratio / box;
  w /= z;
  hh /= z;
  return { x: clamp(cx - w / 2, 0, 1 - w), y: clamp(cy - hh / 2, 0, 1 - hh), w, h: hh };
}

function cropOf(l: ImageLayer): Crop {
  const c = l.crop;
  return c && c.w > 0 && c.h > 0 ? c : { x: 0, y: 0, w: 1, h: 1 };
}

/** Current zoom of the photo in a frame (1 = cover fit). */
export function frameZoom(l: ImageLayer, photo: { width: number; height: number }): number {
  const base = coverCrop(photo, l, 1);
  const c = cropOf(l);
  return clamp(Math.max(base.w / c.w, base.h / c.h), 1, MAX_FRAME_ZOOM);
}

/** The same photo at another zoom, keeping the point at the centre of the frame. */
export function zoomFrame(l: ImageLayer, photo: { width: number; height: number }, zoom: number): Crop {
  const c = cropOf(l);
  return coverCrop(photo, l, zoom, c.x + c.w / 2, c.y + c.h / 2);
}

/**
 * The photo dragged inside its frame by a distance in document points (the
 * photo follows the pointer). Rotation, scale and flips are taken into account.
 */
export function panFrame(l: ImageLayer, start: Crop, dx: number, dy: number): Crop {
  const inv = layerMatrix(l).invert();
  const a = inv.apply(0, 0);
  const b = inv.apply(dx, dy);
  const lx = b.x - a.x;
  const ly = b.y - a.y;
  const x = clamp(start.x - (lx / Math.max(0.0001, l.width)) * start.w, 0, 1 - start.w);
  const y = clamp(start.y - (ly / Math.max(0.0001, l.height)) * start.h, 0, 1 - start.h);
  return { ...start, x, y };
}

/**
 * Patch that puts a photo in a frame: the asset and a cover crop, never the
 * position or size.
 */
export function fillPatch(frame: ImageLayer, asset: { id: string; width: number; height: number; format: 'raster' | 'svg' }): Partial<ImageLayer> {
  return { assetId: asset.id, format: asset.format, source: 'upload', crop: coverCrop(asset, frame, 1) };
}

/**
 * When a frame is resized (store staff, or a frame that is not locked), the
 * photo keeps its zoom and centre and refills the new shape instead of
 * stretching. Returns the patch with the crop added.
 */
export function refitPatch(l: Layer, patch: Partial<Layer>, photo: { width: number; height: number } | undefined): Partial<Layer> {
  if (!isFrame(l) || !l.assetId || !photo || 'crop' in patch || !('width' in patch || 'height' in patch || 'scaleX' in patch || 'scaleY' in patch)) return patch;
  const next = { ...l, ...patch } as ImageLayer;
  const c = cropOf(l);
  return { ...patch, crop: coverCrop(photo, next, frameZoom(l, photo), c.x + c.w / 2, c.y + c.h / 2) } as Partial<Layer>;
}

/** Frames in reading order (top to bottom, then left to right), groups included. */
export function framesIn(layers: Layer[]): ImageLayer[] {
  const out: ImageLayer[] = [];
  const walk = (list: Layer[]): void => {
    for (const l of list) {
      if (l.type === 'group') walk(l.children);
      else if (isFrame(l)) out.push(l);
    }
  };
  walk(layers);
  return out.sort((a, b) => (Math.abs(a.y - b.y) > 2 ? a.y - b.y : a.x - b.x));
}
