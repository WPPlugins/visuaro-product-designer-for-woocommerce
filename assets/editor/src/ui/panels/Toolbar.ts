import { h, icon, button, clear, colorInput, SWATCHES } from '../dom';
import { IMAGE_ACCEPT } from '../../engine/image/ServerFormat';
import type { EditorContext } from '../EditorContext';
import { createText, createShape, createImage, createQr, createBarcode, createPath } from '../../core/state/LayerFactory';
import { SHAPE_LIBRARY } from '../../engine/vector/ShapeFactory';
import type { ShapeKind, TextLayer, Layer } from '../../types/document';
import type { AssetDto } from '../../types/config';
import { startersPanel } from '../library/StartersPanel';

export interface LibraryTab {
  name: 'text' | 'uploads' | 'shapes' | 'clipart' | 'qr' | 'stickers' | 'starters';
  label: string;
  icon: string;
  enabled: boolean;
}

/** Asset library sections, filtered by the product's permissions. */
export function libraryTabs(ctx: EditorContext): LibraryTab[] {
  const s = ctx.config.config.settings;
  const t = ctx.t;
  return [
    { name: 'uploads', label: t('uploads'), icon: 'upload', enabled: s.allow_uploads !== false },
    { name: 'text', label: t('textStyles'), icon: 'text', enabled: s.allow_text !== false },
    { name: 'starters', label: t('starters'), icon: 'wand', enabled: s.allow_text !== false || s.allow_shapes !== false },
    { name: 'shapes', label: t('elements'), icon: 'shapes', enabled: s.allow_shapes !== false },
    { name: 'clipart', label: t('clipart'), icon: 'clipart', enabled: s.allow_clipart !== false && ctx.config.clipart.length > 0 },
    { name: 'stickers', label: t('stickers'), icon: 'sticker', enabled: s.allow_clipart !== false },
    { name: 'qr', label: t('qrcode'), icon: 'qr', enabled: s.allow_qr !== false },
  ];
}

/**
 * Left tool rail plus the "add" panels (text, uploads, shapes, clipart, QR).
 * On mobile the rail becomes a bottom bar and the panels open as sheets.
 */
export class Toolbar {
  el: HTMLElement;
  panel: HTMLElement;
  private uploads: AssetDto[] = [];
  private stickerAssets = new Map<string, AssetDto>();

  constructor(private ctx: EditorContext) {
    this.el = h('nav', { class: 'dsgn-rail', hidden: true });
    this.panel = h('aside', { class: 'dsgn-panel dsgn-panel--tools dsgn-library', hidden: true, 'aria-label': ctx.t('library') });
  }

  update(): void {
    const active = this.ctx.activePanel;
    this.el.querySelectorAll<HTMLButtonElement>('.dsgn-rail__btn').forEach((btn) => btn.setAttribute('aria-pressed', String(btn.dataset.panel === active)));
    const isTool = active && ['text', 'uploads', 'shapes', 'clipart', 'qr', 'stickers', 'starters'].includes(active);
    this.panel.hidden = !isTool;
    if (!isTool) return;
    clear(this.panel);
    const title = { text: this.ctx.t('addText'), uploads: this.ctx.t('upload'), shapes: this.ctx.t('shapes'), clipart: this.ctx.t('clipart'), qr: this.ctx.t('qrcode'), stickers: this.ctx.t('stickers'), starters: this.ctx.t('starters') }[active as string] ?? '';
    this.panel.appendChild(h('div', { class: 'dsgn-panel__head' }, h('h3', null, title), button(this.ctx.t('close'), { icon: 'close', iconOnly: true, class: 'dsgn-btn--ghost', onClick: () => this.ctx.openPanel(null) })));
    const body = h('div', { class: 'dsgn-panel__body' });
    this.panel.appendChild(body);
    if (active === 'text') this.textPanel(body);
    if (active === 'uploads') this.uploadPanel(body);
    if (active === 'shapes') this.shapesPanel(body);
    if (active === 'clipart') this.clipartPanel(body);
    if (active === 'qr') this.qrPanel(body);
    if (active === 'stickers') this.stickersPanel(body);
    if (active === 'starters') startersPanel(this.ctx, body);
  }

  private textPanel(body: HTMLElement): void {
    const area = this.ctx.activeArea();
    const input = h('textarea', { class: 'dsgn-textarea', rows: 3, placeholder: this.ctx.t('typeHere'), 'aria-label': this.ctx.t('addText') }) as HTMLTextAreaElement;
    const fonts = this.ctx.config.fonts;
    const select = h('select', { class: 'dsgn-select', 'aria-label': this.ctx.t('font') }) as HTMLSelectElement;
    for (const f of fonts) select.appendChild(h('option', { value: f.family, style: { fontFamily: f.family } }, f.family));
    const add = (): void => {
      const text = input.value.trim() || this.ctx.t('typeHere');
      const layer = createText(text, select.value || 'Arial', area?.widthPt ?? 300);
      layer.fill = this.contrastInk();
      layer.x = ((area?.widthPt ?? 300) - layer.width) / 2;
      layer.y = ((area?.heightPt ?? 300) - layer.height) / 2;
      this.ctx.addLayer(layer, true);
      input.value = '';
    };
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        add();
      }
    });
    body.append(input, select, button(this.ctx.t('addText'), { icon: 'plus', class: 'dsgn-btn--primary dsgn-btn--block', onClick: add }));
    const presets = h('div', { class: 'dsgn-presets' });
    const t = this.ctx.t;
    for (const preset of [{ label: t('presetHeading'), size: 2 }, { label: t('presetSubtitle'), size: 1.3 }, { label: t('presetBody'), size: 1 }]) {
      presets.appendChild(h('button', { type: 'button', class: 'dsgn-preset', onClick: () => {
        const layer = createText(preset.label, select.value || 'Arial', area?.widthPt ?? 300);
        layer.fill = this.contrastInk();
        layer.fontSize = Math.round(layer.fontSize * preset.size * 0.6);
        layer.height = layer.fontSize * 1.3;
        layer.fontWeight = preset.size > 1.5 ? 700 : 400;
        layer.x = ((area?.widthPt ?? 300) - layer.width) / 2;
        layer.y = ((area?.heightPt ?? 300) - layer.height) / 2;
        this.ctx.addLayer(layer, true);
      } }, h('span', { style: { fontSize: `${12 * preset.size}px`, fontWeight: preset.size > 1.5 ? '700' : '400' } }, preset.label)));
    }
    body.appendChild(presets);
    body.appendChild(h('h4', null, this.ctx.t('textStyles')));
    const styles = h('div', { class: 'dsgn-presets' });
    const ink = this.contrastInk();
    const effects: { label: string; patch: Partial<TextLayer>; css: Record<string, string> }[] = [
      { label: t('styleBold'), patch: { fontWeight: 800, fill: ink }, css: { fontWeight: '800' } },
      { label: t('styleOutline'), patch: { fill: 'transparent', stroke: ink, strokeWidth: 2 }, css: { color: 'transparent', webkitTextStroke: `1px ${ink}`, textShadow: `0 0 1px ${ink}, 0 0 1px ${ink}` } },
      { label: t('styleShadow'), patch: { fill: ink, shadow: { color: '#00000099', blur: 6, x: 4, y: 4 } }, css: { textShadow: '3px 3px 4px rgba(0,0,0,.5)' } },
      { label: t('styleNeon'), patch: { fill: '#f0abfc', shadow: { color: '#d946ef', blur: 22, x: 0, y: 0 }, fontWeight: 700 }, css: { color: '#f0abfc', textShadow: '0 0 8px #d946ef' } },
      { label: t('styleRetro'), patch: { fill: '#f59e0b', stroke: '#7c2d12', strokeWidth: 2, shadow: { color: '#7c2d12', blur: 0, x: 4, y: 4 }, fontWeight: 800, uppercase: true }, css: { color: '#f59e0b', webkitTextStroke: '1px #7c2d12', textShadow: '2px 2px 0 #7c2d12', fontWeight: '800' } },
      { label: t('styleGradient'), patch: { gradient: { type: 'linear', angle: 90, stops: [{ offset: 0, color: '#f97316' }, { offset: 1, color: '#ec4899' }] }, fontWeight: 800 }, css: { background: 'linear-gradient(90deg,#f97316,#ec4899)', webkitBackgroundClip: 'text', backgroundClip: 'text', color: 'transparent', fontWeight: '800' } },
      { label: t('styleCurved'), patch: { curve: 60, fontWeight: 700, fill: ink }, css: { fontWeight: '700' } },
      { label: t('styleSpaced'), patch: { letterSpacing: 8, uppercase: true, fill: ink }, css: { letterSpacing: '4px', textTransform: 'uppercase' } },
    ];
    for (const fx of effects) {
      styles.appendChild(h('button', { type: 'button', class: 'dsgn-preset dsgn-preset--fx', title: fx.label, onClick: () => {
        const selected = this.ctx.store.selectedLayers()[0];
        if (selected && selected.type === 'text') { this.ctx.updateLayer(selected.id, fx.patch as Partial<Layer>, null, fx.label); return; }
        const layer = createText(input.value.trim() || fx.label, select.value || 'Arial', area?.widthPt ?? 300);
        Object.assign(layer, fx.patch);
        layer.x = ((area?.widthPt ?? 300) - layer.width) / 2;
        layer.y = ((area?.heightPt ?? 300) - layer.height) / 2;
        this.ctx.addLayer(layer, true);
      } }, h('span', { style: fx.css }, fx.label)));
    }
    body.appendChild(styles);
  }

  /** Vector stickers: bundled SVG artwork placed as images, so they print sharp in PDF, SVG and PNG files. */
  private stickersPanel(body: HTMLElement): void {
    const base = `${this.ctx.bootstrap.assetsUrl ?? ''}stickers/`;
    const status = h('p', { class: 'dsgn-hint dsgn-hint--small', role: 'status' });
    const groups = new Map<string, StickerEntry[]>();
    for (const sticker of STICKERS as StickerEntry[]) {
      const list = groups.get(sticker.group) ?? [];
      list.push(sticker);
      groups.set(sticker.group, list);
    }
    for (const [group, list] of groups) {
      body.appendChild(h('h4', null, this.ctx.t(group)));
      const grid = h('div', { class: 'dsgn-grid dsgn-grid--stickers' });
      for (const sticker of list) {
        grid.appendChild(h('button', { type: 'button', class: 'dsgn-tile dsgn-tile--sticker', title: sticker.name, 'aria-label': sticker.name, onClick: (event: Event) => void this.addSticker(sticker, event.currentTarget as HTMLButtonElement, status) },
          h('img', { src: `${base}${sticker.id}.svg`, alt: '', loading: 'lazy', decoding: 'async', width: 64, height: 64 })));
      }
      body.appendChild(grid);
    }
    body.append(status, h('p', { class: 'dsgn-hint dsgn-hint--small' }, this.ctx.t('stickersHint')));
  }

  private async addSticker(sticker: StickerEntry, button: HTMLButtonElement, status: HTMLElement): Promise<void> {
    button.disabled = true;
    try {
      const asset = this.stickerAssets.get(sticker.id) ?? await this.ctx.api.sticker(sticker.id);
      this.stickerAssets.set(sticker.id, asset);
      this.ctx.registerAsset(asset);
      const area = this.ctx.activeArea();
      const layer = createImage(asset, Math.min(area?.widthPt ?? 300, area?.heightPt ?? 300) * 0.35, 'clipart');
      layer.name = `Sticker ${sticker.name}`;
      layer.x = ((area?.widthPt ?? 300) - layer.width) / 2;
      layer.y = ((area?.heightPt ?? 300) - layer.height) / 2;
      this.ctx.addLayer(layer, true);
      status.textContent = '';
    } catch (error) {
      status.textContent = `${this.ctx.t('uploadFailed')}: ${(error as Error).message}`;
    } finally {
      button.disabled = false;
    }
  }

  /** Near black on light products, white on dark ones, so new text is always visible. */
  private contrastInk(): string {
    const hex = this.ctx.colorway;
    if (!hex) return '#111827';
    const m = /^#?([0-9a-f]{6})$/i.exec(hex);
    if (!m) return '#111827';
    const v = parseInt(m[1]!, 16);
    const luma = 0.2126 * ((v >> 16) & 255) + 0.7152 * ((v >> 8) & 255) + 0.0722 * (v & 255);
    return luma < 110 ? '#ffffff' : '#111827';
  }

  private uploadPanel(body: HTMLElement): void {
    const max = this.ctx.config.settings.max_upload_mb;
    const input = h('input', { type: 'file', accept: IMAGE_ACCEPT, multiple: true, class: 'dsgn-file', 'aria-label': this.ctx.t('upload') }) as HTMLInputElement;
    const drop = h('label', { class: 'dsgn-drop' }, icon('image', 32), h('span', null, this.ctx.t('dropHere')), h('small', null, `JPG, PNG, WebP, AVIF, GIF, SVG, HEIC, TIFF, max ${max} MB`), input);
    const status = h('div', { class: 'dsgn-status', 'aria-live': 'polite' });
    const grid = h('div', { class: 'dsgn-grid' });
    const renderGrid = (): void => {
      clear(grid);
      for (const asset of this.uploads) grid.appendChild(this.assetTile(asset, 'upload'));
    };
    const handleFiles = async (files: FileList | File[]): Promise<void> => {
      for (const file of Array.from(files)) {
        if (file.size > max * 1024 * 1024) {
          status.textContent = `${file.name}: ${this.ctx.t('uploadFailed')} (${max} MB)`;
          continue;
        }
        status.textContent = `${this.ctx.t('uploading')} ${file.name}`;
        try {
          const asset = await this.ctx.api.upload(file);
          this.ctx.registerAsset(asset);
          this.uploads.unshift(asset);
          renderGrid();
          this.placeAsset(asset, 'upload');
          status.textContent = '';
        } catch (error) {
          status.textContent = `${this.ctx.t('uploadFailed')}: ${(error as Error).message}`;
        }
      }
    };
    input.addEventListener('change', () => input.files && void handleFiles(input.files));
    drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('is-over'); });
    drop.addEventListener('dragleave', () => drop.classList.remove('is-over'));
    drop.addEventListener('drop', (e) => { e.preventDefault(); drop.classList.remove('is-over'); if (e.dataTransfer?.files) void handleFiles(e.dataTransfer.files); });
    body.append(drop, status, grid);
    if (this.uploads.length === 0) {
      void this.ctx.api.assets().then((r) => { this.uploads = r.assets; r.assets.forEach((a) => this.ctx.registerAsset(a)); renderGrid(); }).catch(() => undefined);
    } else {
      renderGrid();
    }
  }

  private assetTile(asset: AssetDto, source: 'upload' | 'clipart'): HTMLElement {
    const dpiClass = asset.format === 'svg' ? '' : asset.width < 600 ? 'is-low' : '';
    return h('button', { type: 'button', class: `dsgn-tile ${dpiClass}`, title: asset.priceLabel ? `${asset.name} (${asset.priceLabel})` : asset.name, onClick: () => this.placeAsset(asset, source) },
      h('img', { src: asset.preview ?? asset.url, alt: asset.name, loading: 'lazy', decoding: 'async' }),
      asset.format === 'svg' ? h('span', { class: 'dsgn-tile__badge' }, 'SVG') : null,
      asset.priceLabel ? h('span', { class: 'dsgn-tile__price' }, asset.priceLabel) : null,
    );
  }

  private placeAsset(asset: AssetDto, source: 'upload' | 'clipart'): void {
    const area = this.ctx.activeArea();
    const size = Math.min(area?.widthPt ?? 300, area?.heightPt ?? 300) * 0.6;
    const layer = createImage(asset, size, source);
    layer.x = ((area?.widthPt ?? 300) - layer.width) / 2;
    layer.y = ((area?.heightPt ?? 300) - layer.height) / 2;
    this.ctx.addLayer(layer, true);
  }

  private shapesPanel(body: HTMLElement): void {
    const area = this.ctx.activeArea();
    const size = Math.min(area?.widthPt ?? 300, area?.heightPt ?? 300) * 0.4;
    const t = this.ctx.t;
    const basic: { kind: ShapeKind; label: string }[] = [
      { kind: 'rect', label: t('shape_rect') }, { kind: 'ellipse', label: t('circle') }, { kind: 'triangle', label: t('shape_triangle') }, { kind: 'polygon', label: t('shape_polygon') },
      { kind: 'star', label: t('shape_star') }, { kind: 'heart', label: t('shape_heart') }, { kind: 'arrow', label: t('shape_arrow') }, { kind: 'line', label: t('shape_line') },
    ];
    const grid = h('div', { class: 'dsgn-grid dsgn-grid--shapes' });
    for (const s of basic) {
      const preview = createShape(s.kind, 40);
      grid.appendChild(h('button', { type: 'button', class: 'dsgn-tile', title: s.label, 'aria-label': s.label, onClick: () => {
        const layer = createShape(s.kind, size);
        layer.x = ((area?.widthPt ?? 300) - layer.width) / 2;
        layer.y = ((area?.heightPt ?? 300) - layer.height) / 2;
        this.ctx.addLayer(layer, true);
      } }, this.svgPreview(shapePreviewPath(preview), 40, 40)));
    }
    body.appendChild(grid);
    body.appendChild(h('h4', null, this.ctx.t('more')));
    const lib = h('div', { class: 'dsgn-grid dsgn-grid--shapes' });
    for (const s of SHAPE_LIBRARY) {
      // Translated by id; the English label stays the fallback.
      const key = `shape_${s.id}`;
      const label = t(key) === key ? s.label : t(key);
      lib.appendChild(h('button', { type: 'button', class: 'dsgn-tile', title: label, 'aria-label': label, onClick: () => {
        const layer = createPath(s.d, s.viewBox, size);
        layer.name = label;
        layer.x = ((area?.widthPt ?? 300) - layer.width) / 2;
        layer.y = ((area?.heightPt ?? 300) - layer.height) / 2;
        this.ctx.addLayer(layer, true);
      } }, this.svgPreview(s.d, s.viewBox[2], s.viewBox[3])));
    }
    body.appendChild(lib);
  }

  private svgPreview(d: string, w: number, h2: number): SVGSVGElement {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', `0 0 ${w} ${h2}`);
    svg.setAttribute('width', '40');
    svg.setAttribute('height', '40');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', d);
    path.setAttribute('fill', 'currentColor');
    svg.appendChild(path);
    return svg;
  }

  /** Merchant clipart: category filters, a search box and the grid, grouped by category until a filter or search narrows it. */
  private clipartPanel(body: HTMLElement): void {
    const t = this.ctx.t;
    const all = this.ctx.config.clipart;
    const search = h('input', { type: 'search', class: 'dsgn-input', placeholder: t('searchClipart'), 'aria-label': t('searchClipart') }) as HTMLInputElement;
    const names = new Map<string, string>();
    for (const asset of all) if (asset.categoryId && asset.category) names.set(asset.categoryId, asset.category);
    const hasOther = all.some((asset) => !asset.categoryId || !names.has(asset.categoryId));
    let active = '';
    const pills = h('div', { class: 'dsgn-clipart-cats', role: 'group', 'aria-label': t('clipartCategories') });
    const list = h('div', { class: 'dsgn-clipart-list' });
    const inCategory = (asset: AssetDto, id: string): boolean => id === '_other' ? !asset.categoryId || !names.has(asset.categoryId) : asset.categoryId === id;
    const renderPills = (): void => {
      clear(pills);
      if (names.size === 0) return;
      const pill = (id: string, label: string): HTMLElement => h('button', { type: 'button', class: 'dsgn-pill', 'aria-pressed': String(active === id), onClick: () => { active = id; renderPills(); render(); } }, label);
      pills.appendChild(pill('', t('allClipart')));
      for (const [id, label] of names) pills.appendChild(pill(id, label));
      if (hasOther) pills.appendChild(pill('_other', t('otherClipart')));
    };
    const render = (): void => {
      clear(list);
      const q = search.value.trim().toLowerCase();
      const matches = all.filter((asset) => (active === '' || inCategory(asset, active)) && (!q || asset.name.toLowerCase().includes(q) || (asset.category ?? '').toLowerCase().includes(q)));
      if (matches.length === 0) {
        list.appendChild(h('p', { class: 'dsgn-hint dsgn-hint--small', role: 'status' }, t('noClipartFound')));
        return;
      }
      const grouped = active === '' && q === '' && names.size > 0;
      const groups = new Map<string, AssetDto[]>();
      for (const asset of matches) {
        const key = !grouped ? '*' : asset.categoryId && names.has(asset.categoryId) ? asset.categoryId : '_other';
        const group = groups.get(key) ?? [];
        group.push(asset);
        groups.set(key, group);
      }
      for (const [key, assets] of groups) {
        if (grouped) list.appendChild(h('h4', null, key === '_other' ? t('otherClipart') : names.get(key) ?? ''));
        const grid = h('div', { class: 'dsgn-grid' });
        for (const asset of assets) grid.appendChild(this.assetTile(asset, 'clipart'));
        list.appendChild(grid);
      }
    };
    search.addEventListener('input', render);
    body.append(search, pills, list);
    renderPills();
    render();
  }

  private qrPanel(body: HTMLElement): void {
    const area = this.ctx.activeArea();
    const data = h('input', { type: 'text', class: 'dsgn-input', placeholder: this.ctx.t('qrData'), value: 'https://' }) as HTMLInputElement;
    let color = '#000000';
    body.append(
      data,
      colorInput(color, (hex) => { color = hex; }, SWATCHES.slice(0, 6)),
      button(this.ctx.t('qrcode'), { icon: 'qr', class: 'dsgn-btn--primary dsgn-btn--block', onClick: () => {
        const size = Math.min(area?.widthPt ?? 300, area?.heightPt ?? 300) * 0.35;
        const layer = createQr(data.value.trim() || 'https://', size);
        layer.color = color;
        layer.x = ((area?.widthPt ?? 300) - size) / 2;
        layer.y = ((area?.heightPt ?? 300) - size) / 2;
        this.ctx.addLayer(layer, true);
      } }),
      button(this.ctx.t('barcode128'), { icon: 'more', class: 'dsgn-btn--block', onClick: () => {
        const w = (area?.widthPt ?? 300) * 0.6;
        const layer = createBarcode(data.value.replace(/^https?:\/\//, '').slice(0, 40) || '123456789', w, w * 0.4);
        layer.color = color;
        layer.x = ((area?.widthPt ?? 300) - w) / 2;
        layer.y = ((area?.heightPt ?? 300) - w * 0.4) / 2;
        this.ctx.addLayer(layer, true);
      } }),
    );
  }
}

import STICKERS from '../../../../stickers/manifest.json';

interface StickerEntry { id: string; name: string; group: string; emoji: string[] }
import { shapePath } from '../../engine/vector/ShapeFactory';
function shapePreviewPath(layer: import('../../types/document').ShapeLayer): string {
  return shapePath(layer);
}
