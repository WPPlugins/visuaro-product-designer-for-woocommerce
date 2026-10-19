import type { Layer, View } from '../../types/document';
import { layerMatrix, layerBounds, boundsIntersect, type Bounds } from '../geometry/Matrix';
import { isFrozen } from '../state/LayerConstraints';

/**
 * Finds the topmost layer under a document point by inverse transforming
 * the point into each layer's local box. Top of the list renders last, so
 * iterate from the end. Groups are hit when any visible child is hit.
 */
export function hitTest(view: View, x: number, y: number, ignoreLocked = true): Layer | null {
  return hitList(view.layers, x, y, ignoreLocked);
}

export function hitList(list: Layer[], x: number, y: number, ignoreLocked = true): Layer | null {
  for (let i = list.length - 1; i >= 0; i--) {
    const layer = list[i]!;
    if (!layer.visible || (ignoreLocked && layer.locked) || isFrozen(layer)) continue;
    if (hits(layer, x, y)) return layer;
  }
  return null;
}

export function hits(layer: Layer, x: number, y: number): boolean {
  if (layer.type === 'group') return layer.children.some((c) => c.visible && hits(c, x, y));
  const inv = layerMatrix(layer).invert();
  const p = inv.apply(x, y);
  const pad = layer.type === 'shape' && layer.shape === 'line' ? Math.max(6, layer.height) : layer.type === 'path' && (!layer.fill || layer.fill === 'transparent') ? Math.max(4, layer.strokeWidth) : 0;
  return p.x >= -pad && p.y >= -pad && p.x <= layer.width + pad && p.y <= layer.height + pad;
}

/** Top level layers whose bounds intersect a document rectangle (marquee selection). */
export function layersInRect(view: View, rect: Bounds): Layer[] {
  return view.layers.filter((l) => l.visible && !l.locked && !isFrozen(l) && boundsIntersect(layerBounds(l), rect));
}
