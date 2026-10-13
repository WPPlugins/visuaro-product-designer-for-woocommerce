import type { PrintAreaDto } from '../../types/config';

const MM_TO_PT = 72 / 25.4;
const cache = new Map<string, Path2D>();

/**
 * Print area outline in document points, outset by `outset` (bleed).
 * Rectangles, ellipses and free form paths (stored in millimetres relative
 * to the area's top left corner) all become a Path2D for clipping.
 */
export function areaPath2D(area: PrintAreaDto, outset = 0): Path2D {
  const key = `${area.key}:${area.shape}:${area.widthPt}:${area.heightPt}:${outset}:${area.path ?? ''}`;
  const hit = cache.get(key);
  if (hit) return hit;
  const path = new Path2D();
  const w = area.widthPt;
  const h = area.heightPt;
  if (area.shape === 'ellipse') {
    path.ellipse(w / 2, h / 2, w / 2 + outset, h / 2 + outset, 0, 0, Math.PI * 2);
  } else if (area.shape === 'path' && area.path) {
    const sx = MM_TO_PT * ((w + 2 * outset) / w);
    const sy = MM_TO_PT * ((h + 2 * outset) / h);
    const scaled = area.path.replace(/(-?\d*\.?\d+)/g, (m) => m); // validated on the server
    const p = new Path2D(scaled);
    const m = new DOMMatrix().translate(-outset, -outset).scale(sx, sy);
    path.addPath(p, m);
  } else {
    path.rect(-outset, -outset, w + 2 * outset, h + 2 * outset);
  }
  if (cache.size > 64) cache.clear();
  cache.set(key, path);
  return path;
}

/** Inset outline for the safe zone (approximated by scaling about the centre). */
export function areaSafePath2D(area: PrintAreaDto, inset: number): Path2D {
  const w = area.widthPt;
  const h = area.heightPt;
  if (area.shape === 'ellipse' || !(area.shape === 'path' && area.path)) {
    const p = new Path2D();
    if (area.shape === 'ellipse') p.ellipse(w / 2, h / 2, Math.max(1, w / 2 - inset), Math.max(1, h / 2 - inset), 0, 0, Math.PI * 2);
    else p.rect(inset, inset, Math.max(1, w - 2 * inset), Math.max(1, h - 2 * inset));
    return p;
  }
  const p = new Path2D();
  const sx = ((w - 2 * inset) / w) * MM_TO_PT;
  const sy = ((h - 2 * inset) / h) * MM_TO_PT;
  p.addPath(new Path2D(area.path), new DOMMatrix().translate(inset, inset).scale(sx, sy));
  return p;
}
