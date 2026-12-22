import type { Layer, TextLayer } from '../types/document';
import type { PrintAreaDto, PreflightFinding } from '../types/config';
import { AddLayerCommand, RemoveLayerCommand, UpdateLayerCommand, ReorderLayerCommand, BatchCommand } from '../core/history/Command';
import { cloneLayer } from '../core/state/LayerFactory';
import { inkFor, inkPatch } from '../core/ink';
import { layerBounds } from '../core/geometry/Matrix';
import { requiredTextHeight } from '../engine/text/TextEngine';
import type { Editor } from './Editor';
import type { AlignKind } from './EditorContext';
import type { Command } from '../core/history/Command';
import { layerAllowed, maxLayers, productFonts } from './ProductRules';
import { adaptLayer, isRemovable, isTransformFixed, withoutConstraints } from '../core/state/LayerConstraints';
import { cropFraction } from '../engine/preflight/PreflightRunner';
import { isFrame, refitPatch, zoomFrame } from '../core/state/PhotoFrame';

const MM_TO_PT = 72 / 25.4;

/** Layer level commands issued by panels, keyboard shortcuts and preflight auto fixes. */
export class LayerActions {
  constructor(private e: Editor) {}

  /** Layers that this product allows, trimmed to the room left under its object limit; tells the customer when some were left out. */
  permitted(layers: Layer[]): Layer[] {
    const s = this.e.config.config.settings;
    const allowed = layers.filter((l) => layerAllowed(l, s));
    const room = Math.max(0, maxLayers(s) - (this.e.store.view()?.layers.length ?? 0));
    // New layers follow the product's palette and font list.
    const palette = this.e.colorPalette();
    const fonts = productFonts(s);
    const kept = allowed.slice(0, room).map((l) => (palette || fonts ? adaptLayer(l, palette, fonts) : l));
    if (allowed.length < layers.length) this.e.announce(this.e.t('notAllowedOnProduct'));
    else if (kept.length < allowed.length) this.e.announce(this.e.t('objectLimitReached'));
    return kept;
  }

  addLayer(layer: Layer, select = true): void {
    const kept = this.permitted([layer])[0];
    if (!kept) return;
    layer = kept;
    const grow = (l: Layer): void => {
      if (l.type === 'text') l.height = Math.max(l.height, requiredTextHeight(l));
      else if (l.type === 'group') l.children.forEach(grow);
    };
    grow(layer);
    // Text and outlines in the standard ink follow the product colour, also inside a ready-made layout.
    const ink = inkFor(this.e.colorway);
    const follow = (l: Layer): void => {
      if (inkPatch(l, ink, ink)) this.e.autoInk.add(l.id);
      else if (l.type === 'group') l.children.forEach(follow);
    };
    follow(layer);
    this.e.store.execute(new AddLayerCommand(this.e.store.activeViewId, layer, null, `Add ${layer.type}`));
    if (select) this.e.store.select([layer.id]);
    this.e.bus.emit('layer:added', { id: layer.id, type: layer.type });
    if (!this.e.interacted) this.e.api.event('first_interaction', this.e.bootstrap.productId);
    if (window.matchMedia('(max-width: 900px)').matches) this.e.openPanel(null);
  }

  updateLayer(id: string, patch: Partial<Layer>, mergeKey: string | null = null, label = 'Edit'): void {
    const viewId = this.e.store.viewIdOf(id);
    if (!viewId) return;
    const current = this.e.store.layer(id);
    if (current && current.type === 'text' && ['text', 'fontSize', 'width', 'lineHeight', 'fontFamily', 'fontWeight', 'letterSpacing', 'uppercase'].some((k) => k in patch)) {
      const next = { ...current, ...patch } as TextLayer;
      const needed = requiredTextHeight(next);
      if (!('height' in patch) || (patch.height ?? 0) < needed) patch = { ...patch, height: Math.max(needed, 'height' in patch ? (patch.height ?? 0) : 0) };
    }
    if ('fill' in patch || 'stroke' in patch) this.e.autoInk.delete(id);
    if (isFrame(current)) patch = refitPatch(current, patch, this.e.assets.get(current.assetId));
    this.e.store.execute(new UpdateLayerCommand(viewId, id, patch, label), mergeKey);
    if (!mergeKey) this.e.store.seal();
  }

  updateSelected(patch: Partial<Layer>, mergeKey: string | null = null, label = 'Edit'): void {
    for (const id of this.e.store.selection) this.updateLayer(id, patch, mergeKey ? `${mergeKey}:${id}` : null, label);
  }

  removeSelected(): void {
    const ids = this.e.store.selection.filter((id) => { const l = this.e.store.layer(id); return !!l && isRemovable(l); });
    if (!ids.length) return;
    this.e.store.execute(new BatchCommand(ids.map((id) => new RemoveLayerCommand(this.e.store.activeViewId, id)), 'Delete'));
    ids.forEach((id) => this.e.bus.emit('layer:removed', { id }));
  }

  duplicateSelected(offset = 12): void {
    const copies = this.permitted(this.e.store.selectedLayers().map((l) => withoutConstraints(cloneLayer(l, offset))));
    if (!copies.length) return;
    this.e.store.execute(new BatchCommand(copies.map((c) => new AddLayerCommand(this.e.store.activeViewId, c)), 'Duplicate'));
    this.e.store.select(copies.map((c) => c.id));
  }

  reorderSelected(delta: number): void {
    const view = this.e.store.view();
    const id = this.e.store.selection[0];
    if (!view || !id) return;
    const index = view.layers.findIndex((l) => l.id === id);
    const to = Math.max(0, Math.min(view.layers.length - 1, index + delta));
    if (to !== index) this.e.store.execute(new ReorderLayerCommand(view.id, id, to));
  }

  alignSelected(kind: 'centerH' | 'centerV' | 'fit' | 'fitSafe'): void {
    const area = this.e.activeArea();
    if (!area) return;
    const safe = kind === 'fitSafe' ? area.safeMm * MM_TO_PT : 0;
    for (const layer of this.e.store.selectedLayers()) {
      if (isTransformFixed(layer)) continue;
      const b = layerBounds(layer);
      const patch: Partial<Layer> = {};
      if (kind === 'centerH') patch.x = layer.x + (area.widthPt / 2 - (b.x + b.w / 2));
      if (kind === 'centerV') patch.y = layer.y + (area.heightPt / 2 - (b.y + b.h / 2));
      if (kind === 'fit' || kind === 'fitSafe') {
        const maxW = area.widthPt - 2 * safe;
        const maxH = area.heightPt - 2 * safe;
        const scale = Math.min(1, maxW / Math.max(1, b.w), maxH / Math.max(1, b.h));
        const w = layer.width * scale;
        const hh = layer.height * scale;
        patch.width = w;
        patch.height = hh;
        if (layer.type === 'text') (patch as Partial<TextLayer>).fontSize = layer.fontSize * scale;
        const nb = layerBounds({ ...layer, ...patch } as Layer);
        patch.x = layer.x + Math.max(safe, Math.min(area.widthPt - safe - nb.w, nb.x)) - nb.x;
        patch.y = layer.y + Math.max(safe, Math.min(area.heightPt - safe - nb.h, nb.y)) - nb.y;
      }
      this.updateLayer(layer.id, patch, null, 'Align');
    }
  }

  nudge(dx: number, dy: number): void {
    for (const layer of this.e.store.selectedLayers()) {
      if (isTransformFixed(layer)) continue;
      this.updateLayer(layer.id, { x: layer.x + dx, y: layer.y + dy }, `nudge:${layer.id}`, 'Move');
    }
  }

  applyAutoFix(finding: PreflightFinding): void {
    const fix = finding.autoFix;
    if (!fix) return;
    if (finding.viewId) this.e.store.setActiveView(finding.viewId);
    this.e.store.select(finding.layerIds);
    if (fix.type === 'remove_layer') this.removeSelected();
    else if (fix.type === 'fit_to_area') this.alignSelected('fit');
    else if (fix.type === 'fit_to_safe') this.alignSelected('fitSafe');
    else if (fix.type === 'set' && fix.key) this.updateSelected({ [fix.key]: fix.value } as Partial<Layer>, null, 'Fix');
    else if (fix.type === 'scale_to_dpi' && fix.dpi) {
      for (const layer of this.e.store.selectedLayers()) {
        if (layer.type !== 'image') continue;
        const asset = this.e.assets.get(layer.assetId);
        if (!asset) continue;
        // A photo frame keeps its size: show more of the photo instead (zoom out, same centre).
        if (layer.frame) {
          // Already showing the whole photo: only a sharper photo helps.
          if (this.e.frames.zoomOf(layer) <= 1.01) this.e.announce(this.e.t('frameNeedsSharperPhoto'));
          else this.updateLayer(layer.id, { crop: zoomFrame(layer, asset, 1) } as Partial<Layer>, null, 'Fix DPI');
          continue;
        }
        // Only the cropped part of the source fills the box, so size it from the cropped pixels.
        const crop = cropFraction(layer);
        const maxW = ((asset.width * crop.w) / fix.dpi) * 72;
        const maxH = ((asset.height * crop.h) / fix.dpi) * 72;
        const scale = Math.min(1, maxW / (layer.width * Math.abs(layer.scaleX)), maxH / (layer.height * Math.abs(layer.scaleY)));
        if (!(scale > 0) || scale >= 1) continue;
        const width = layer.width * scale;
        const height = layer.height * scale;
        this.updateLayer(layer.id, { width, height, x: layer.x + (layer.width - width) / 2, y: layer.y + (layer.height - height) / 2 }, null, 'Fix DPI');
      }
    } else if (fix.type === 'reset_aspect') {
      // Equal horizontal and vertical scale, keeping the area and any flip.
      for (const layer of this.e.store.selectedLayers()) {
        const s = Math.sqrt(Math.abs(layer.scaleX * layer.scaleY)) || 1;
        this.updateLayer(layer.id, { scaleX: Math.sign(layer.scaleX || 1) * s, scaleY: Math.sign(layer.scaleY || 1) * s }, null, 'Fix');
      }
    } else if ((fix.type === 'clamp_ink' || fix.type === 'replace_colors') && fix.replace) {
      this.replaceColors(fix.replace, finding.layerIds);
    }
    this.e.openPanel('preflight');
  }

  /**
   * Swap solid colours (fill, outline, QR and barcode colour) for their
   * replacements, on the given layers or, when none are given, on every layer
   * of every view. One undo step.
   */
  replaceColors(map: Record<string, string>, layerIds: string[]): void {
    const replace: Record<string, string> = {};
    for (const [from, to] of Object.entries(map)) if (/^#[0-9a-f]{6}$/i.test(to)) replace[from.toLowerCase()] = to;
    const only = layerIds.length ? new Set(layerIds) : null;
    const commands: Command[] = [];
    const visit = (viewId: string, layers: Layer[]): void => {
      for (const layer of layers) {
        if (layer.type === 'group') visit(viewId, layer.children);
        if (only && !only.has(layer.id)) continue;
        const patch: Record<string, string> = {};
        const props = layer as unknown as Record<string, unknown>;
        for (const key of ['fill', 'stroke', 'color']) {
          const value = props[key];
          if (typeof value === 'string' && replace[value.toLowerCase()]) patch[key] = replace[value.toLowerCase()]!;
        }
        if (Object.keys(patch).length) commands.push(new UpdateLayerCommand(viewId, layer.id, patch as Partial<Layer>, 'Color'));
      }
    };
    for (const view of this.e.store.doc.views) visit(view.id, view.layers);
    if (!commands.length) return;
    this.e.store.execute(new BatchCommand(commands, 'Color'));
    this.e.store.seal();
  }

  /**
   * Align one layer to the print area, or several layers to each other
   * (bounding box of the selection); distribute spreads them evenly.
   */
  alignMultiple(kind: AlignKind): void {
    const layers = this.e.store.selectedLayers().filter((l) => !isTransformFixed(l));
    const area = this.e.activeArea();
    if (!layers.length || !area) return;
    const boxes = layers.map((l) => ({ l, b: layerBounds(l) }));
    const ref = layers.length > 1
      ? { x: Math.min(...boxes.map((o) => o.b.x)), y: Math.min(...boxes.map((o) => o.b.y)), r: Math.max(...boxes.map((o) => o.b.x + o.b.w)), btm: Math.max(...boxes.map((o) => o.b.y + o.b.h)) }
      : { x: 0, y: 0, r: area.widthPt, btm: area.heightPt };
    const commands: Command[] = [];
    const viewId = this.e.store.activeViewId;
    if (kind === 'distributeH' || kind === 'distributeV') {
      if (boxes.length < 3) return;
      const horizontal = kind === 'distributeH';
      const sorted = [...boxes].sort((a, b2) => (horizontal ? a.b.x - b2.b.x : a.b.y - b2.b.y));
      const total = sorted.reduce((sum, o) => sum + (horizontal ? o.b.w : o.b.h), 0);
      const span = horizontal ? ref.r - ref.x : ref.btm - ref.y;
      const gap = (span - total) / (sorted.length - 1);
      let cursor = horizontal ? ref.x : ref.y;
      for (const o of sorted) {
        const delta = cursor - (horizontal ? o.b.x : o.b.y);
        commands.push(new UpdateLayerCommand(viewId, o.l.id, horizontal ? { x: o.l.x + delta } : { y: o.l.y + delta }, 'Distribute'));
        cursor += (horizontal ? o.b.w : o.b.h) + gap;
      }
    } else {
      for (const { l, b } of boxes) {
        const patch: Partial<Layer> = {};
        if (kind === 'left') patch.x = l.x + (ref.x - b.x);
        if (kind === 'right') patch.x = l.x + (ref.r - (b.x + b.w));
        if (kind === 'centerH') patch.x = l.x + ((ref.x + ref.r) / 2 - (b.x + b.w / 2));
        if (kind === 'top') patch.y = l.y + (ref.y - b.y);
        if (kind === 'bottom') patch.y = l.y + (ref.btm - (b.y + b.h));
        if (kind === 'centerV') patch.y = l.y + ((ref.y + ref.btm) / 2 - (b.y + b.h / 2));
        commands.push(new UpdateLayerCommand(viewId, l.id, patch, 'Align'));
      }
    }
    this.e.store.execute(new BatchCommand(commands, 'Align'));
  }
}
