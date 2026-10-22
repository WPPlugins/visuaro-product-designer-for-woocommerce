import type { SnapGuide } from '../render/Renderer';
import type { Bounds } from '../geometry/Matrix';
import { layerBounds } from '../geometry/Matrix';
import type { ToolHost } from './Tool';
import { MM_TO_PT } from './Tool';
import { gridMm } from '../units';

/**
 * Magnetic snapping shared by the select, shape and pen tools: print area
 * edges and centre, user guides, other layers' edges and centres, and the
 * grid. Tolerance is in screen pixels so it feels the same at every zoom.
 */
export class Snapper {
  constructor(private host: ToolHost) {}

  private targets(exclude: string[]): { xs: number[]; ys: number[] } {
    const { store, workspace } = this.host;
    const area = this.host.activeArea();
    const xs: number[] = [];
    const ys: number[] = [];
    if (area) {
      xs.push(0, area.widthPt / 2, area.widthPt);
      ys.push(0, area.heightPt / 2, area.heightPt);
    }
    if (workspace.s.userGuides) {
      for (const g of workspace.guidesFor(store.activeViewId)) (g.axis === 'x' ? xs : ys).push(g.pos);
    }
    for (const other of store.view()?.layers ?? []) {
      if (!other.visible || exclude.includes(other.id)) continue;
      const b = layerBounds(other);
      xs.push(b.x, b.x + b.w / 2, b.x + b.w);
      ys.push(b.y, b.y + b.h / 2, b.y + b.h);
    }
    return { xs, ys };
  }

  /** Offset that snaps a moving box, plus the guide lines to show. */
  box(b: Bounds, exclude: string[], disabled = false): { dx: number; dy: number; guides: SnapGuide[] } {
    const guides: SnapGuide[] = [];
    if (disabled || !this.host.workspace.s.snap) return { dx: 0, dy: 0, guides };
    const tol = 6 / this.host.viewport.zoom;
    const { xs, ys } = this.targets(exclude);
    const best = (targets: number[], edges: number[]): { d: number; t: number } | null => {
      let out: { d: number; t: number } | null = null;
      for (const t of targets) for (const e of edges) {
        const d = t - e;
        if (Math.abs(d) < tol && (!out || Math.abs(d) < Math.abs(out.d))) out = { d, t };
      }
      return out;
    };
    const bx = best(xs, [b.x, b.x + b.w / 2, b.x + b.w]);
    const by = best(ys, [b.y, b.y + b.h / 2, b.y + b.h]);
    let dx = bx ? bx.d : 0;
    let dy = by ? by.d : 0;
    if (bx) guides.push({ axis: 'x', pos: bx.t });
    if (by) guides.push({ axis: 'y', pos: by.t });
    const grid = this.host.workspace.s.grid ? gridMm() * MM_TO_PT : 0;
    if (grid > 0 && !bx) dx = Math.round(b.x / grid) * grid - b.x;
    if (grid > 0 && !by) dy = Math.round(b.y / grid) * grid - b.y;
    return { dx, dy, guides };
  }

  /** Snap a single point (shape corners, pen anchors). */
  point(x: number, y: number, exclude: string[] = [], disabled = false): { x: number; y: number; guides: SnapGuide[] } {
    const r = this.box({ x, y, w: 0, h: 0 }, exclude, disabled);
    return { x: x + r.dx, y: y + r.dy, guides: r.guides };
  }
}
