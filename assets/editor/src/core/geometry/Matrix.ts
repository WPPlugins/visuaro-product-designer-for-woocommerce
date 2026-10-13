import type { Layer } from '../../types/document';

/** 2D affine matrix [a c e; b d f; 0 0 1], matching CanvasRenderingContext2D.transform. */
export class Mat {
  constructor(public a = 1, public b = 0, public c = 0, public d = 1, public e = 0, public f = 0) {}

  static identity(): Mat {
    return new Mat();
  }

  multiply(m: Mat): Mat {
    return new Mat(
      this.a * m.a + this.c * m.b,
      this.b * m.a + this.d * m.b,
      this.a * m.c + this.c * m.d,
      this.b * m.c + this.d * m.d,
      this.a * m.e + this.c * m.f + this.e,
      this.b * m.e + this.d * m.f + this.f,
    );
  }

  translate(x: number, y: number): Mat {
    return this.multiply(new Mat(1, 0, 0, 1, x, y));
  }

  scale(x: number, y: number): Mat {
    return this.multiply(new Mat(x, 0, 0, y, 0, 0));
  }

  rotate(radians: number): Mat {
    const cos = Math.cos(radians);
    const sin = Math.sin(radians);
    return this.multiply(new Mat(cos, sin, -sin, cos, 0, 0));
  }

  invert(): Mat {
    const det = this.a * this.d - this.b * this.c;
    if (Math.abs(det) < 1e-12) return Mat.identity();
    return new Mat(
      this.d / det,
      -this.b / det,
      -this.c / det,
      this.a / det,
      (this.c * this.f - this.d * this.e) / det,
      (this.b * this.e - this.a * this.f) / det,
    );
  }

  apply(x: number, y: number): { x: number; y: number } {
    return { x: this.a * x + this.c * y + this.e, y: this.b * x + this.d * y + this.f };
  }
}

/** Local (0,0)-(w,h) to document space for a layer. Rotation and scale pivot around the layer centre. */
export function layerMatrix(layer: Layer): Mat {
  const sx = layer.scaleX * (layer.flipX ? -1 : 1);
  const sy = layer.scaleY * (layer.flipY ? -1 : 1);
  const cx = (layer.width * Math.abs(layer.scaleX)) / 2;
  const cy = (layer.height * Math.abs(layer.scaleY)) / 2;
  return Mat.identity()
    .translate(layer.x + cx, layer.y + cy)
    .rotate((layer.rotation * Math.PI) / 180)
    .scale(sx, sy)
    .translate(-layer.width / 2, -layer.height / 2);
}

export interface Bounds {
  x: number;
  y: number;
  w: number;
  h: number;
}

/** Axis aligned bounds of the transformed layer in document space. Groups use the union of their children. */
export function layerBounds(layer: Layer): Bounds {
  if (layer.type === 'group') return childrenBounds(layer.children) ?? { x: layer.x, y: layer.y, w: 0, h: 0 };
  const m = layerMatrix(layer);
  const pts = [m.apply(0, 0), m.apply(layer.width, 0), m.apply(layer.width, layer.height), m.apply(0, layer.height)];
  const xs = pts.map((p) => p.x);
  const ys = pts.map((p) => p.y);
  const x = Math.min(...xs);
  const y = Math.min(...ys);
  return { x, y, w: Math.max(...xs) - x, h: Math.max(...ys) - y };
}

/** Union of the bounds of a list of layers, or null when empty. */
export function childrenBounds(list: Layer[]): Bounds | null {
  let minX = Infinity;
  let minY = Infinity;
  let maxX = -Infinity;
  let maxY = -Infinity;
  for (const child of list) {
    if (!child.visible && list.length > 1) continue;
    const b = layerBounds(child);
    minX = Math.min(minX, b.x);
    minY = Math.min(minY, b.y);
    maxX = Math.max(maxX, b.x + b.w);
    maxY = Math.max(maxY, b.y + b.h);
  }
  return Number.isFinite(minX) ? { x: minX, y: minY, w: maxX - minX, h: maxY - minY } : null;
}

/**
 * The box used for selection handles and hit testing. Groups keep an
 * identity transform (children stay in document space, which every print
 * writer already understands), so their frame is the children's bounds.
 */
export function frameOf(layer: Layer): Layer {
  if (layer.type !== 'group') return layer;
  const b = layerBounds(layer);
  return { ...layer, x: b.x, y: b.y, width: Math.max(1, b.w), height: Math.max(1, b.h), rotation: 0, scaleX: 1, scaleY: 1, flipX: false, flipY: false };
}

/** Patch that moves a layer (groups move every child). */
export function translatePatch(layer: Layer, dx: number, dy: number): Partial<Layer> {
  if (layer.type === 'group') return { children: layer.children.map((c) => ({ ...c, ...translatePatch(c, dx, dy) }) as Layer) } as Partial<Layer>;
  return { x: layer.x + dx, y: layer.y + dy };
}

/** Children scaled from one frame to another (group resize). Text sizes follow the smaller factor. */
export function scaleChildren(children: Layer[], from: Bounds, to: Bounds): Layer[] {
  const sx = to.w / Math.max(0.0001, from.w);
  const sy = to.h / Math.max(0.0001, from.h);
  return children.map((c) => {
    if (c.type === 'group') return { ...c, children: scaleChildren(c.children, from, to) };
    const next = { ...c, x: to.x + (c.x - from.x) * sx, y: to.y + (c.y - from.y) * sy, width: c.width * sx, height: c.height * sy } as Layer;
    if (next.type === 'text') next.fontSize = Math.max(1, Math.round(next.fontSize * Math.min(sx, sy) * 10) / 10);
    if ('strokeWidth' in next && next.type !== 'path') next.strokeWidth = next.strokeWidth * Math.min(sx, sy);
    return next;
  });
}

/** Corner points in document space, clockwise from top left. */
export function layerCorners(layer: Layer): { x: number; y: number }[] {
  if (layer.type === 'group') {
    const b = layerBounds(layer);
    return [{ x: b.x, y: b.y }, { x: b.x + b.w, y: b.y }, { x: b.x + b.w, y: b.y + b.h }, { x: b.x, y: b.y + b.h }];
  }
  const m = layerMatrix(layer);
  return [m.apply(0, 0), m.apply(layer.width, 0), m.apply(layer.width, layer.height), m.apply(0, layer.height)];
}

export function boundsInside(inner: Bounds, outer: Bounds, tolerance = 0.01): boolean {
  return inner.x >= outer.x - tolerance && inner.y >= outer.y - tolerance && inner.x + inner.w <= outer.x + outer.w + tolerance && inner.y + inner.h <= outer.y + outer.h + tolerance;
}

export function boundsIntersect(a: Bounds, b: Bounds): boolean {
  return a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;
}
