import type { Tool, ToolHost, ToolPointer } from './Tool';
import { drawBadge } from './Tool';
import type { Layer, TextLayer } from '../../types/document';
import { selectionHandles, cursorFor, type HandleType } from '../render/SelectionHandles';
import { hitTest, hitList, layersInRect } from '../scene/HitTester';
import { layerMatrix, layerBounds, frameOf, translatePatch, scaleChildren, childrenBounds, type Bounds } from '../geometry/Matrix';
import { UpdateLayerCommand } from '../history/Command';
import { Snapper } from './Snapper';
import { isTransformFixed } from '../state/LayerConstraints';
import { isFrame, panFrame, refitPatch, type Crop } from '../state/PhotoFrame';
import { fmtPt, unitLabel } from '../units';

type Drag =
  | { kind: 'move'; ids: string[]; start: { x: number; y: number }; origin: Map<string, Layer>; box: Bounds; moved: boolean; drill: string | null }
  | { kind: 'resize'; id: string; handle: HandleType; frame: Layer; source: Layer }
  | { kind: 'rotate'; id: string; center: { x: number; y: number }; startAngle: number }
  | { kind: 'marquee'; start: { x: number; y: number }; end: { x: number; y: number }; base: string[] }
  | { kind: 'guide'; index: number; axis: 'x' | 'y'; remove: boolean }
  | { kind: 'pan'; id: string; start: { x: number; y: number }; crop: Crop; moved: boolean };

const mm = (pt: number): string => fmtPt(pt);

/**
 * Move tool (V): click to select, Shift to add, drag to move with smart
 * snapping, Shift to constrain the axis, Alt to duplicate while dragging.
 * Handles resize (Shift frees the ratio, Alt scales from the centre) and
 * rotate (Shift snaps to 15 degrees). Dragging on empty canvas draws a
 * marquee. User guides can be dragged or pulled off the canvas to delete.
 * Photo frames: dragging a frame that cannot move (or one in adjust mode,
 * entered with a double click) moves the photo inside it; double clicking an
 * empty frame asks for a photo.
 */
export class SelectTool implements Tool {
  readonly id = 'select' as const;
  readonly hintKey = 'hintSelect';
  private drag: Drag | null = null;
  private snapper: Snapper;
  private label: { text: string; x: number; y: number } | null = null;
  /** Frame whose photo is being adjusted (double click), so dragging moves the photo instead of the frame. */
  private adjustId: string | null = null;

  constructor(private host: ToolHost) {
    this.snapper = new Snapper(host);
  }

  private handleAt(sx: number, sy: number): HandleType | null {
    const layers = this.host.store.selectedLayers();
    if (layers.length !== 1 || isTransformFixed(layers[0]!) || layers[0]!.id === this.adjustId) return null;
    for (const handle of selectionHandles(layers[0]!, this.host.viewport)) {
      if (Math.hypot(handle.x - sx, handle.y - sy) <= 10) return handle.type;
    }
    return null;
  }

  private guideAt(p: ToolPointer): number {
    const { workspace, store, viewport } = this.host;
    if (!workspace.s.userGuides || workspace.s.guidesLocked) return -1;
    return workspace.guidesFor(store.activeViewId).findIndex((g) => {
      const s = viewport.docToScreen(g.pos, g.pos);
      return g.axis === 'x' ? Math.abs(s.x - p.sx) < 4 : Math.abs(s.y - p.sy) < 4;
    });
  }

  cursor(p: ToolPointer | null): string {
    if (!p) return 'default';
    if (this.drag?.kind === 'move') return 'move';
    if (this.drag?.kind === 'marquee') return 'crosshair';
    const handle = this.handleAt(p.sx, p.sy);
    const selected = this.host.store.selectedLayers()[0];
    if (handle && selected) return cursorFor(handle, selected.rotation);
    const gi = this.guideAt(p);
    if (gi >= 0) return this.host.workspace.guidesFor(this.host.store.activeViewId)[gi]!.axis === 'x' ? 'col-resize' : 'row-resize';
    const view = this.host.store.view();
    const hit = view ? hitTest(view, p.x, p.y) : null;
    if (hit && this.pans(hit)) return this.drag?.kind === 'pan' ? 'grabbing' : 'grab';
    return hit ? 'move' : 'default';
  }

  /** Dragging this layer moves the photo inside it rather than the layer. */
  private pans(l: Layer): boolean {
    return isFrame(l) && !!l.assetId && this.host.canFillFrame(l) && (l.id === this.adjustId || isTransformFixed(l));
  }

  down(p: ToolPointer): void {
    const { store, viewport, renderer } = this.host;
    const handle = this.handleAt(p.sx, p.sy);
    const selected = store.selectedLayers()[0];
    if (handle && selected) {
      renderer.setProxy(true);
      if (handle === 'rotate') {
        const c = layerMatrix(selected).apply(selected.width / 2, selected.height / 2);
        const cs = viewport.docToScreen(c.x, c.y);
        this.drag = { kind: 'rotate', id: selected.id, center: cs, startAngle: Math.atan2(p.sy - cs.y, p.sx - cs.x) - (selected.rotation * Math.PI) / 180 };
      } else {
        this.drag = { kind: 'resize', id: selected.id, handle, frame: frameOf(selected), source: selected };
      }
      return;
    }
    const gi = this.guideAt(p);
    if (gi >= 0) {
      this.drag = { kind: 'guide', index: gi, axis: this.host.workspace.guidesFor(store.activeViewId)[gi]!.axis, remove: false };
      return;
    }
    const view = store.view();
    let hit = view ? hitTest(view, p.x, p.y) : null;
    if (hit && hit.type === 'group' && !p.shift && hit.children.some((c) => store.selection.includes(c.id))) hit = hitList(hit.children, p.x, p.y) ?? hit;
    const drill = hit && hit.type === 'group' && !p.shift && store.selection.length === 1 && store.selection[0] === hit.id ? hitList(hit.children, p.x, p.y)?.id ?? null : null;
    if (!hit) {
      this.adjustId = null;
      const base = p.shift ? store.selection : [];
      if (!p.shift) store.select([]);
      this.drag = { kind: 'marquee', start: { x: p.x, y: p.y }, end: { x: p.x, y: p.y }, base };
      return;
    }
    const ids = p.shift ? (store.selection.includes(hit.id) ? store.selection.filter((id) => id !== hit.id) : [...store.selection, hit.id]) : store.selection.includes(hit.id) ? store.selection : [hit.id];
    if (this.adjustId && hit.id !== this.adjustId) this.adjustId = null;
    store.select(ids);
    if (!p.shift && ids.length === 1 && ids[0] === hit.id && this.pans(hit) && hit.type === 'image') {
      this.drag = { kind: 'pan', id: hit.id, start: { x: p.x, y: p.y }, crop: hit.crop ?? { x: 0, y: 0, w: 1, h: 1 }, moved: false };
      renderer.setProxy(true);
      return;
    }
    if (hit.locked || !ids.includes(hit.id) || store.selectedLayers().some(isTransformFixed)) return;
    if (p.alt) this.host.duplicateSelected(0);
    const origin = new Map<string, Layer>();
    for (const l of store.selectedLayers()) origin.set(l.id, l);
    const box = childrenBounds(store.selectedLayers()) ?? { x: p.x, y: p.y, w: 0, h: 0 };
    this.drag = { kind: 'move', ids: store.selection, start: { x: p.x, y: p.y }, origin, box, moved: false, drill };
    renderer.setProxy(true);
  }

  move(p: ToolPointer, dragging: boolean): void {
    const { store, renderer, viewport } = this.host;
    const d = this.drag;
    if (!dragging || !d) {
      const view = store.view();
      const hover = view ? hitTest(view, p.x, p.y)?.id ?? null : null;
      if (hover !== renderer.hoverId) {
        renderer.hoverId = hover;
        renderer.invalidate();
      }
      return;
    }
    const viewId = store.activeViewId;
    if (d.kind === 'pan') {
      const layer = store.layer(d.id);
      if (!layer || layer.type !== 'image') return;
      if (!d.moved && Math.hypot(p.x - d.start.x, p.y - d.start.y) * viewport.zoom < 3) return;
      d.moved = true;
      store.execute(new UpdateLayerCommand(store.viewIdOf(d.id) ?? viewId, d.id, { crop: panFrame(layer, d.crop, p.x - d.start.x, p.y - d.start.y) } as Partial<Layer>, 'Move photo'), `pan:${d.id}`);
      return;
    }
    if (d.kind === 'move') {
      let dx = p.x - d.start.x;
      let dy = p.y - d.start.y;
      if (!d.moved && Math.hypot(dx, dy) * viewport.zoom < 3) return;
      d.moved = true;
      if (p.shift) {
        if (Math.abs(dx) > Math.abs(dy)) dy = 0;
        else dx = 0;
      }
      const snap = this.snapper.box({ x: d.box.x + dx, y: d.box.y + dy, w: d.box.w, h: d.box.h }, d.ids, p.mod);
      dx += snap.dx;
      dy += snap.dy;
      renderer.guides = snap.guides;
      for (const id of d.ids) {
        const o = d.origin.get(id);
        if (o) store.execute(new UpdateLayerCommand(viewId, id, translatePatch(o, dx, dy), 'Move'), `move:${id}`);
      }
      this.label = { text: `X ${mm(d.box.x + dx)}  Y ${mm(d.box.y + dy)} ${unitLabel()}`, x: p.sx, y: p.sy + 18 };
      return;
    }
    if (d.kind === 'rotate') {
      let deg = ((Math.atan2(p.sy - d.center.y, p.sx - d.center.x) - d.startAngle) * 180) / Math.PI;
      if (p.shift) deg = Math.round(deg / 15) * 15;
      else if (Math.abs(((deg % 90) + 90) % 90) < 3 || Math.abs(((deg % 90) + 90) % 90) > 87) deg = Math.round(deg / 90) * 90;
      deg = ((((deg + 180) % 360) + 360) % 360) - 180;
      store.execute(new UpdateLayerCommand(viewId, d.id, { rotation: Math.round(deg * 10) / 10 }, 'Rotate'), `rotate:${d.id}`);
      this.label = { text: `${Math.round(deg)}°`, x: p.sx, y: p.sy + 18 };
      return;
    }
    if (d.kind === 'resize') {
      this.resize(d, p, viewId);
      return;
    }
    if (d.kind === 'marquee') {
      d.end = { x: p.x, y: p.y };
      const view = store.view();
      if (view) {
        const rect = { x: Math.min(d.start.x, p.x), y: Math.min(d.start.y, p.y), w: Math.abs(p.x - d.start.x), h: Math.abs(p.y - d.start.y) };
        const inside = layersInRect(view, rect).map((l) => l.id);
        store.select(Array.from(new Set([...d.base, ...inside])));
      }
      renderer.invalidate();
      return;
    }
    if (d.kind === 'guide') {
      const guides = this.host.workspace.guidesFor(viewId).slice();
      const rect = this.host.canvas.getBoundingClientRect();
      d.remove = p.sx < 0 || p.sy < 0 || p.sx > rect.width || p.sy > rect.height;
      guides[d.index] = { axis: d.axis, pos: Math.round((d.axis === 'x' ? p.x : p.y) * 100) / 100 };
      this.host.workspace.setGuides(viewId, guides);
      this.label = { text: `${mm(guides[d.index]!.pos)} ${unitLabel()}`, x: p.sx, y: p.sy + 18 };
      renderer.invalidate();
    }
  }

  private resize(d: Extract<Drag, { kind: 'resize' }>, p: ToolPointer, viewId: string): void {
    const o = d.frame;
    const local = layerMatrix(o).invert().apply(p.x, p.y);
    // Frames reshape freely: the photo refills them instead of stretching.
    const ratioByDefault = (o.type === 'image' && !o.frame) || o.type === 'qrcode' || o.type === 'text' || o.type === 'placeholder' || o.type === 'group';
    const keepRatio = ratioByDefault ? !p.shift : p.shift;
    const h = d.handle;
    let w = o.width;
    let ht = o.height;
    if (h.includes('e')) w = p.alt ? Math.abs(local.x - o.width / 2) * 2 : local.x;
    if (h.includes('w')) w = p.alt ? Math.abs(local.x - o.width / 2) * 2 : o.width - local.x;
    if (h.includes('s')) ht = p.alt ? Math.abs(local.y - o.height / 2) * 2 : local.y;
    if (h.includes('n')) ht = p.alt ? Math.abs(local.y - o.height / 2) * 2 : o.height - local.y;
    w = Math.max(2, w);
    ht = Math.max(2, ht);
    if (keepRatio && h.length === 2) {
      const ratio = o.width / Math.max(0.0001, o.height);
      if (w / o.width > ht / o.height) ht = w / ratio;
      else w = ht * ratio;
    }
    const ox = p.alt ? (o.width - w) / 2 : h.includes('w') ? o.width - w : 0;
    const oy = p.alt ? (o.height - ht) / 2 : h.includes('n') ? o.height - ht : 0;
    const newOrigin = layerMatrix(o).apply(ox, oy);
    const at = layerMatrix({ ...o, width: w, height: ht, x: 0, y: 0 } as Layer).apply(0, 0);
    const x = newOrigin.x - at.x;
    const y = newOrigin.y - at.y;
    let patch: Partial<Layer>;
    if (d.source.type === 'group') {
      patch = { children: scaleChildren(d.source.children, { x: o.x, y: o.y, w: o.width, h: o.height }, { x, y, w, h: ht }) } as Partial<Layer>;
    } else {
      patch = { x, y, width: w, height: ht };
      if (d.source.type === 'text' && keepRatio && h.length === 2) (patch as Partial<TextLayer>).fontSize = Math.max(1, Math.round(d.source.fontSize * (w / Math.max(1, o.width)) * 10) / 10);
      if (isFrame(d.source)) patch = refitPatch(d.source, patch, this.host.assetSize(d.source.assetId));
    }
    this.host.store.execute(new UpdateLayerCommand(viewId, d.id, patch, 'Resize'), `resize:${d.id}`);
    this.label = { text: `${mm(w)} × ${mm(ht)} ${unitLabel()}`, x: p.sx, y: p.sy + 18 };
  }

  up(): void {
    const d = this.drag;
    if (d?.kind === 'move' && !d.moved && d.drill) this.host.store.select([d.drill]);
    if (d?.kind === 'guide' && d.remove) {
      const viewId = this.host.store.activeViewId;
      this.host.workspace.setGuides(viewId, this.host.workspace.guidesFor(viewId).filter((_, i) => i !== d.index));
    }
    this.drag = null;
    this.label = null;
    this.host.renderer.guides = [];
    this.host.store.seal();
    this.host.renderer.setProxy(false);
    this.host.renderer.invalidate();
  }

  dblclick(p: ToolPointer): boolean {
    const view = this.host.store.view();
    const hit = view ? hitTest(view, p.x, p.y) : null;
    if (!hit) return false;
    let target: Layer = hit;
    if (hit.type === 'group') {
      const child = hitList(hit.children, p.x, p.y);
      if (!child) return false;
      target = child;
      this.host.store.select([child.id]);
    }
    if (target.type === 'text' || target.type === 'field') {
      this.host.editText(target.id);
      return true;
    }
    if (isFrame(target) && this.host.canFillFrame(target)) {
      this.host.store.select([target.id]);
      if (!target.assetId) {
        this.host.pickFramePhoto(target.id);
      } else if (!isTransformFixed(target)) {
        this.adjustId = this.adjustId === target.id ? null : target.id;
        this.host.announce(this.host.t(this.adjustId ? 'frameAdjustOn' : 'frameAdjustOff'));
        this.host.renderer.invalidate();
      }
      return true;
    }
    return hit.type === 'group';
  }

  cancel(): void {
    if (this.drag) this.up();
    this.adjustId = null;
  }

  key(e: KeyboardEvent): boolean {
    if (e.key === 'Escape' && this.adjustId) {
      this.adjustId = null;
      this.host.announce(this.host.t('frameAdjustOff'));
      this.host.renderer.invalidate();
      return true;
    }
    return false;
  }

  overlay(ctx: CanvasRenderingContext2D): void {
    const { viewport, store, renderer } = this.host;
    const accent = renderer.accent;
    const layers = store.selectedLayers();
    if (layers.length > 1) {
      const b = childrenBounds(layers);
      if (b) {
        const a = viewport.docToScreen(b.x, b.y);
        ctx.save();
        ctx.strokeStyle = accent;
        ctx.setLineDash([4, 3]);
        ctx.strokeRect(a.x - 0.5, a.y - 0.5, b.w * viewport.zoom + 1, b.h * viewport.zoom + 1);
        ctx.restore();
      }
    }
    if (this.drag?.kind === 'marquee') {
      const a = viewport.docToScreen(this.drag.start.x, this.drag.start.y);
      const c = viewport.docToScreen(this.drag.end.x, this.drag.end.y);
      ctx.save();
      ctx.fillStyle = 'rgba(37,99,235,0.08)';
      ctx.strokeStyle = accent;
      ctx.setLineDash([4, 3]);
      ctx.fillRect(Math.min(a.x, c.x), Math.min(a.y, c.y), Math.abs(c.x - a.x), Math.abs(c.y - a.y));
      ctx.strokeRect(Math.min(a.x, c.x) + 0.5, Math.min(a.y, c.y) + 0.5, Math.abs(c.x - a.x), Math.abs(c.y - a.y));
      ctx.restore();
    }
    if (this.label) drawBadge(ctx, this.label.text, this.label.x, this.label.y, accent);
    void layerBounds;
  }
}
