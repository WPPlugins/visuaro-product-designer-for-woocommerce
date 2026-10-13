import type { Layer } from '../../types/document';
import { layerMatrix, frameOf } from '../geometry/Matrix';
import type { Viewport } from './Viewport';

export type HandleType = 'nw' | 'n' | 'ne' | 'e' | 'se' | 's' | 'sw' | 'w' | 'rotate';

export interface Handle {
  type: HandleType;
  x: number;
  y: number;
}

/** Screen positions of the resize and rotate handles for a layer. */
export function selectionHandles(source: Layer, viewport: Viewport): Handle[] {
  const layer = frameOf(source);
  const m = layerMatrix(layer);
  const w = layer.width;
  const h = layer.height;
  const local: Record<Exclude<HandleType, 'rotate'>, [number, number]> = {
    nw: [0, 0],
    n: [w / 2, 0],
    ne: [w, 0],
    e: [w, h / 2],
    se: [w, h],
    s: [w / 2, h],
    sw: [0, h],
    w: [0, h / 2],
  };
  const handles: Handle[] = [];
  for (const [type, [lx, ly]] of Object.entries(local) as [Exclude<HandleType, 'rotate'>, [number, number]][]) {
    const p = m.apply(lx, ly);
    const s = viewport.docToScreen(p.x, p.y);
    handles.push({ type, x: s.x, y: s.y });
  }
  const top = m.apply(w / 2, 0);
  const center = m.apply(w / 2, h / 2);
  const topS = viewport.docToScreen(top.x, top.y);
  const centerS = viewport.docToScreen(center.x, center.y);
  const dx = topS.x - centerS.x;
  const dy = topS.y - centerS.y;
  const len = Math.hypot(dx, dy) || 1;
  if (source.type !== 'group') handles.push({ type: 'rotate', x: topS.x + (dx / len) * 28, y: topS.y + (dy / len) * 28 });
  return handles;
}

export function cursorFor(type: HandleType, rotation: number): string {
  if (type === 'rotate') return 'grab';
  const angles: Record<Exclude<HandleType, 'rotate'>, number> = { n: 0, ne: 45, e: 90, se: 135, s: 180, sw: 225, w: 270, nw: 315 };
  const angle = (angles[type] + rotation + 360) % 360;
  const cursors = ['ns-resize', 'nesw-resize', 'ew-resize', 'nwse-resize'];
  return cursors[Math.round(angle / 45) % 4]!;
}
