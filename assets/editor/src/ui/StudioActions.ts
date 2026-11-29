import type { Editor } from './Editor';
import { IMAGE_ACCEPT } from '../engine/image/ServerFormat';
import type { GroupLayer, Layer, TextLayer } from '../types/document';
import type { AssetDto } from '../types/config';
import { AddLayerCommand, BatchCommand, SetViewLayersCommand, UpdateLayerCommand, type Command } from '../core/history/Command';
import { cloneLayer, createImage, newId } from '../core/state/LayerFactory';
import { childrenBounds, layerBounds } from '../core/geometry/Matrix';
import { paintLayer } from '../core/render/LayerPainter';
import { areaPath2D } from '../core/geometry/AreaShape';
import { isFrozen, isStyleFixed, isTransformFixed, withoutConstraints } from '../core/state/LayerConstraints';

const CLIP_KEY = 'dsgn-clipboard-v1';

/**
 * Studio level actions shared by menus, shortcuts, the context menu and
 * panels: clipboard, grouping, arrange, transforms, text toggles, zoom
 * helpers, colour sampling and application, uploads and downloads.
 */
export class StudioActions {
  private memory = '';
  private pasteCount = 0;

  constructor(private e: Editor) {}

  private viewId(): string {
    return this.e.store.activeViewId;
  }

  topLevelSelection(): Layer[] {
    const view = this.e.store.view();
    return view ? view.layers.filter((l) => this.e.store.selection.includes(l.id)) : [];
  }

  hasSelection(): boolean {
    return this.e.store.selection.length > 0;
  }

  selectedText(): TextLayer[] {
    return this.e.store.selectedLayers().filter((l): l is TextLayer => l.type === 'text');
  }

  /* Clipboard */

  copy(): boolean {
    const layers = this.e.store.selectedLayers();
    if (!layers.length) return false;
    this.memory = JSON.stringify(layers);
    this.pasteCount = 0;
    try {
      window.localStorage.setItem(CLIP_KEY, this.memory);
    } catch {
      /* private mode */
    }
    this.e.announce(this.e.t('copied'));
    return true;
  }

  cut(): void {
    if (this.copy()) this.e.removeSelected();
  }

  private readClip(): Layer[] {
    let raw = this.memory;
    try {
      raw = window.localStorage.getItem(CLIP_KEY) ?? raw;
    } catch {
      /* ignore */
    }
    try {
      const parsed = JSON.parse(raw || '[]') as unknown;
      return Array.isArray(parsed) ? (parsed as Layer[]).filter((l) => l && typeof l.id === 'string' && typeof l.type === 'string') : [];
    } catch {
      return [];
    }
  }

  canPaste(): boolean {
    return this.readClip().length > 0;
  }

  paste(inPlace = false): void {
    const layers = this.readClip();
    if (!layers.length) return;
    this.pasteCount = inPlace ? 0 : this.pasteCount + 1;
    const copies = this.e.actions.permitted(layers.map((l) => withoutConstraints(cloneLayer(l, inPlace ? 0 : 12 * this.pasteCount))));
    if (!copies.length) return;
    this.e.store.execute(new BatchCommand(copies.map((c) => new AddLayerCommand(this.viewId(), c)), 'Paste'));
    this.e.store.select(copies.map((c) => c.id));
  }

  /* Structure */

  group(): void {
    const view = this.e.store.view();
    const sel = this.topLevelSelection().filter((l) => !l.locked);
    if (!view || sel.length < 2) return;
    const top = Math.max(...sel.map((l) => view.layers.indexOf(l)));
    const b = childrenBounds(sel) ?? { x: 0, y: 0, w: 1, h: 1 };
    const count = view.layers.filter((l) => l.type === 'group').length + 1;
    const group: GroupLayer = { id: newId('g'), type: 'group', name: `${this.e.t('group')} ${count}`, x: 0, y: 0, width: Math.max(1, b.w), height: Math.max(1, b.h), rotation: 0, scaleX: 1, scaleY: 1, opacity: 1, blendMode: 'normal', visible: true, locked: false, editable: true, removable: true, flipX: false, flipY: false, strokeWidth: 0, children: sel };
    const rest = view.layers.filter((l) => !sel.includes(l));
    rest.splice(rest.filter((l) => view.layers.indexOf(l) < top).length, 0, group);
    this.e.store.execute(new SetViewLayersCommand(view.id, rest, 'Group'));
    this.e.store.select([group.id]);
  }

  canUngroup(): boolean {
    return this.topLevelSelection().some((l) => l.type === 'group');
  }

  ungroup(): void {
    const view = this.e.store.view();
    if (!view) return;
    const released: string[] = [];
    const layers = view.layers.flatMap((l) => {
      if (l.type !== 'group' || !this.e.store.selection.includes(l.id)) return [l];
      released.push(...l.children.map((c) => c.id));
      return l.children.map((c) => ({ ...c, opacity: c.opacity * l.opacity }) as Layer);
    });
    if (!released.length) return;
    this.e.store.execute(new SetViewLayersCommand(view.id, layers, 'Ungroup'));
    this.e.store.select(released);
  }

  arrange(where: 'front' | 'forward' | 'backward' | 'back'): void {
    const view = this.e.store.view();
    const sel = new Set(this.topLevelSelection().map((l) => l.id));
    if (!view || !sel.size) return;
    let layers = view.layers.slice();
    if (where === 'front') layers = [...layers.filter((l) => !sel.has(l.id)), ...layers.filter((l) => sel.has(l.id))];
    if (where === 'back') layers = [...layers.filter((l) => sel.has(l.id)), ...layers.filter((l) => !sel.has(l.id))];
    if (where === 'forward') {
      for (let i = layers.length - 2; i >= 0; i--) if (sel.has(layers[i]!.id) && !sel.has(layers[i + 1]!.id)) [layers[i], layers[i + 1]] = [layers[i + 1]!, layers[i]!];
    }
    if (where === 'backward') {
      for (let i = 1; i < layers.length; i++) if (sel.has(layers[i]!.id) && !sel.has(layers[i - 1]!.id)) [layers[i], layers[i - 1]] = [layers[i - 1]!, layers[i]!];
    }
    if (layers.every((l, i) => l === view.layers[i])) return;
    this.e.store.execute(new SetViewLayersCommand(view.id, layers, 'Arrange'));
  }

  /* Transforms */

  flip(axis: 'x' | 'y'): void {
    const commands: Command[] = [];
    for (const layer of this.e.store.selectedLayers()) {
      if (isTransformFixed(layer)) continue;
      const viewId = this.e.store.viewIdOf(layer.id) ?? this.viewId();
      if (layer.type === 'group') {
        const b = layerBounds(layer);
        const mirror = (c: Layer): Layer => {
          if (c.type === 'group') return { ...c, children: c.children.map(mirror) };
          return axis === 'x' ? ({ ...c, x: 2 * (b.x + b.w / 2) - (c.x + c.width) - 0, flipX: !c.flipX, rotation: -c.rotation } as Layer) : ({ ...c, y: 2 * (b.y + b.h / 2) - (c.y + c.height), flipY: !c.flipY, rotation: -c.rotation } as Layer);
        };
        commands.push(new UpdateLayerCommand(viewId, layer.id, { children: layer.children.map(mirror) } as Partial<Layer>, 'Flip'));
      } else {
        commands.push(new UpdateLayerCommand(viewId, layer.id, axis === 'x' ? { flipX: !layer.flipX } : { flipY: !layer.flipY }, 'Flip'));
      }
    }
    if (commands.length) this.e.store.execute(new BatchCommand(commands, 'Flip'));
  }

  rotateBy(deg: number): void {
    for (const layer of this.e.store.selectedLayers()) {
      if (layer.type === 'group' || isTransformFixed(layer)) continue;
      const next = ((((layer.rotation + deg + 180) % 360) + 360) % 360) - 180;
      this.e.updateLayer(layer.id, { rotation: deg === 0 ? 0 : next }, null, 'Rotate');
    }
  }

  toggleLock(): void {
    const layers = this.e.store.selectedLayers();
    const lock = layers.some((l) => !l.locked);
    layers.forEach((l) => this.e.updateLayer(l.id, { locked: lock }, null, lock ? 'Lock' : 'Unlock'));
  }

  toggleHidden(): void {
    const layers = this.e.store.selectedLayers();
    const hide = layers.some((l) => l.visible);
    layers.forEach((l) => this.e.updateLayer(l.id, { visible: !hide }, null, hide ? 'Hide' : 'Show'));
  }

  selectAll(): void {
    this.e.store.select((this.e.store.view()?.layers ?? []).filter((l) => !l.locked && l.visible && !isFrozen(l)).map((l) => l.id));
  }

  selectSibling(direction: 1 | -1): void {
    const layers = (this.e.store.view()?.layers ?? []).filter((l) => l.visible && !l.locked && !isFrozen(l));
    if (!layers.length) return;
    const current = layers.findIndex((l) => l.id === this.e.store.selection[0]);
    const next = layers[(current + direction + layers.length) % layers.length]!;
    this.e.store.select([next.id]);
  }

  /* Type */

  toggleText(key: 'bold' | 'italic' | 'underline' | 'uppercase'): void {
    const texts = this.selectedText();
    if (!texts.length) return;
    const first = texts[0]!;
    const patch: Partial<TextLayer> =
      key === 'bold' ? { fontWeight: first.fontWeight >= 600 ? 400 : 700 } : key === 'italic' ? { fontStyle: first.fontStyle === 'italic' ? 'normal' : 'italic' } : key === 'underline' ? { underline: !first.underline } : { uppercase: !first.uppercase };
    texts.forEach((t) => this.e.updateLayer(t.id, patch as Partial<Layer>, null, 'Text style'));
  }

  alignText(align: TextLayer['align']): void {
    this.selectedText().forEach((t) => this.e.updateLayer(t.id, { align } as Partial<Layer>, null, 'Text align'));
  }

  fontStep(direction: 1 | -1): void {
    this.selectedText().forEach((t) => this.e.updateLayer(t.id, { fontSize: Math.max(1, Math.round((t.fontSize * (direction > 0 ? 1.1 : 1 / 1.1)) * 10) / 10) } as Partial<Layer>, null, 'Font size'));
  }

  /* View */

  zoomActual(): void {
    const { viewport } = this.e;
    viewport.zoomAt(96 / 72 / viewport.zoom, viewport.width / 2, viewport.height / 2);
    this.e.viewportChanged();
  }

  zoomToSelection(): void {
    const b = childrenBounds(this.e.store.selectedLayers());
    if (!b) return this.e.fitViewport();
    const { viewport } = this.e;
    viewport.zoom = Math.max(0.02, Math.min(40, Math.min((viewport.width - 120) / Math.max(1, b.w), (viewport.height - 120) / Math.max(1, b.h))));
    viewport.panX = viewport.width / 2 - (b.x + b.w / 2) * viewport.zoom;
    viewport.panY = viewport.height / 2 - (b.y + b.h / 2) * viewport.zoom;
    this.e.viewportChanged();
  }

  toggleFullscreen(): void {
    const root = this.e.rootEl;
    if (document.fullscreenElement) void document.exitFullscreen();
    else void root.requestFullscreen?.().catch(() => undefined);
  }

  /* Colour */

  /** Colour of the composited canvas (product, artwork and overlays) at a document point. */
  sampleColor(x: number, y: number): string | null {
    const view = this.e.store.view();
    const area = view ? this.e.areaFor(view.id) : undefined;
    if (!view || !area) return null;
    const off = document.createElement('canvas');
    off.width = 1;
    off.height = 1;
    const ctx = off.getContext('2d', { willReadFrequently: true });
    if (!ctx) return null;
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, 1, 1);
    ctx.translate(-x, -y);
    this.e.mockup.drawBelow(ctx, view.id, area);
    ctx.save();
    ctx.clip(areaPath2D(area, 0));
    for (const layer of view.layers) paintLayer(ctx, layer, { images: this.e.images, assetUrl: (id) => this.e.assetUrl(id), proxy: false });
    ctx.restore();
    this.e.mockup.drawAbove(ctx, view.id, area);
    try {
      const [r, g, b] = ctx.getImageData(0, 0, 1, 1).data;
      return `#${[r!, g!, b!].map((v) => v.toString(16).padStart(2, '0')).join('')}`;
    } catch {
      return null;
    }
  }

  /** Sets the foreground colour and paints the selection's fill or stroke with it. */
  applyColor(hex: string, target: 'fill' | 'stroke' = this.e.workspace.s.colorTarget, mergeKey: string | null = null): void {
    const ws = this.e.workspace;
    ws.set({ foreground: hex });
    ws.pushRecentColor(hex);
    const commands: Command[] = [];
    const paint = (layer: Layer): Partial<Layer> | null => {
      if (layer.locked || isStyleFixed(layer)) return null;
      if (layer.type === 'qrcode' || layer.type === 'barcode') return { color: hex } as Partial<Layer>;
      if (layer.type === 'image' || layer.type === 'placeholder') return target === 'stroke' ? { stroke: hex, strokeWidth: layer.strokeWidth || 4 } : layer.format === 'svg' ? ({ tint: hex } as Partial<Layer>) : null;
      if (layer.type === 'group') return { children: layer.children.map((c) => ({ ...c, ...(paint(c) ?? {}) }) as Layer) } as Partial<Layer>;
      const strokeOnly = layer.type === 'path' && (!layer.fill || layer.fill === 'transparent');
      if (target === 'stroke' || strokeOnly) return { stroke: hex, strokeWidth: layer.strokeWidth || 2 };
      return { fill: hex, gradient: undefined };
    };
    for (const layer of this.e.store.selectedLayers()) {
      const patch = paint(layer);
      if (patch) commands.push(new UpdateLayerCommand(this.e.store.viewIdOf(layer.id) ?? this.viewId(), layer.id, patch, 'Color'));
    }
    if (commands.length) this.e.store.execute(new BatchCommand(commands, 'Color'), mergeKey);
  }

  /* Files */

  /** A library image added as a new layer, centred on the print area. */
  placeAsset(asset: AssetDto, source: 'upload' | 'clipart'): void {
    const area = this.e.activeArea();
    const layer = createImage(asset, Math.min(area?.widthPt ?? 300, area?.heightPt ?? 300) * 0.6, source);
    layer.x = ((area?.widthPt ?? 300) - layer.width) / 2;
    layer.y = ((area?.heightPt ?? 300) - layer.height) / 2;
    this.e.addLayer(layer, true);
  }

  /**
   * Uploads files. Each photo fills a photo frame when there is one (the frame
   * under a dropped point, the selected frame, then empty frames in reading
   * order); the rest are placed as new images.
   */
  async uploadAndPlace(files: File[], at?: { x: number; y: number }): Promise<void> {
    const area = this.e.activeArea();
    const filled = new Set<string>();
    for (const [i, file] of files.entries()) {
      this.e.announce(`${this.e.t('uploading')} ${file.name}`);
      try {
        const asset = await this.e.api.upload(file);
        this.e.registerAsset(asset);
        const frame = this.e.frames.place(asset, i === 0 ? at : undefined, filled);
        if (frame) { filled.add(frame); continue; }
        const layer = createImage(asset, Math.min(area?.widthPt ?? 300, area?.heightPt ?? 300) * 0.6);
        const cx = (at?.x ?? (area?.widthPt ?? 300) / 2) + i * 12;
        const cy = (at?.y ?? (area?.heightPt ?? 300) / 2) + i * 12;
        layer.x = cx - layer.width / 2;
        layer.y = cy - layer.height / 2;
        this.e.addLayer(layer, true);
      } catch (error) {
        this.e.announce(`${this.e.t('uploadFailed')}: ${(error as Error).message}`);
      }
    }
  }

  pickFiles(multiple: boolean, onFiles: (files: File[]) => void): void {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = IMAGE_ACCEPT;
    input.multiple = multiple;
    input.addEventListener('change', () => onFiles(Array.from(input.files ?? [])));
    input.click();
  }

  replaceImage(): void {
    const layer = this.e.store.selectedLayers().find((l) => l.type === 'image');
    if (!layer || layer.type !== 'image') return;
    // A photo frame keeps its place and size; the new photo fills it.
    if (layer.frame) { this.e.frames.pick(layer.id); return; }
    this.pickFiles(false, async (files) => {
      const file = files[0];
      if (!file) return;
      const asset = await this.e.api.upload(file).catch(() => null);
      if (!asset) return this.e.announce(this.e.t('uploadFailed'));
      this.e.registerAsset(asset);
      const ratio = asset.width > 0 && asset.height > 0 ? asset.width / asset.height : layer.width / layer.height;
      const height = layer.width / ratio;
      this.e.updateLayer(layer.id, { assetId: asset.id, format: asset.format, crop: undefined, height, y: layer.y + (layer.height - height) / 2 } as Partial<Layer>, null, 'Replace image');
    });
  }

  async download(withMockup: boolean): Promise<void> {
    const viewId = this.viewId();
    const url = await this.e.renderer.snapshot(viewId, 2400, withMockup);
    if (!url) return this.e.announce(this.e.t('error'));
    const a = document.createElement('a');
    a.href = url;
    a.download = `${(this.e.config.product.name || 'design').replace(/[^\w-]+/g, '-').toLowerCase()}-${viewId}${withMockup ? '-preview' : '-artwork'}.png`;
    document.body.appendChild(a);
    a.click();
    a.remove();
  }

  newDesign(): void {
    if (!window.confirm(this.e.t('confirmNew'))) return;
    this.e.store.execute(new BatchCommand(this.e.store.doc.views.map((v) => new SetViewLayersCommand(v.id, [], 'New design')), 'New design'));
    this.e.store.select([]);
  }

  saveCopy(): void {
    this.e.persist.designUuid = '';
    this.e.persist.designHash = '';
    void this.e.save('saved');
  }

  clearGuides(): void {
    this.e.workspace.setGuides(this.viewId(), []);
    this.e.renderer.invalidate();
  }
}
