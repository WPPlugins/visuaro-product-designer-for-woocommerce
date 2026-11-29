import { h, button, clear, icon, field, slider } from '../dom';
import type { Editor } from '../Editor';
import type { ImageLayer, Layer, TextLayer } from '../../types/document';
import { isFrozen, isStyleFixed } from '../../core/state/LayerConstraints';
import { MAX_FRAME_ZOOM, isFrame } from '../../core/state/PhotoFrame';
import { startersAvailable } from '../library/StartersPanel';

type Item = { kind: 'text'; layer: TextLayer } | { kind: 'frame'; layer: ImageLayer };

/**
 * Simple layout: one panel with every part of the design the customer fills
 * in, in reading order: text fields (with the store's label and character
 * limit) and photo frames (add, replace, zoom). Typing updates the design
 * live; tapping an item on the design selects its row and back.
 */
export class PersonalisePanel {
  el: HTMLElement;
  private body: HTMLElement;
  private key = '';
  private inputs = new Map<string, HTMLTextAreaElement>();
  private rows = new Map<string, HTMLElement>();

  constructor(private e: Editor) {
    this.body = h('div', { class: 'dsgn-panel__body dsgn-personalise' });
    this.el = h('aside', { class: 'dsgn-panel dsgn-panel--personalise' }, h('div', { class: 'dsgn-panel__head' }, h('h3', null, e.t('personalise'))), this.body);
  }

  private items(): Item[] {
    const out: Item[] = [];
    const walk = (layers: Layer[]): void => {
      for (const l of layers) {
        if (l.type === 'group') walk(l.children);
        else if (!l.visible || isFrozen(l)) continue;
        else if (l.type === 'text' && l.editable !== false) out.push({ kind: 'text', layer: l });
        else if (isFrame(l) && this.e.frames.canFill(l)) out.push({ kind: 'frame', layer: l });
      }
    };
    walk(this.e.store.view()?.layers ?? []);
    return out.sort((a, b) => (Math.abs(a.layer.y - b.layer.y) > 2 ? a.layer.y - b.layer.y : a.layer.x - b.layer.x));
  }

  update(): void {
    if (!this.e.isPanelVisible('personalise')) return;
    const items = this.items();
    // Rebuild only when the list changes, so typing keeps the focus and the caret.
    const key = JSON.stringify([this.e.store.activeViewId, items.map((i) => [i.layer.id, i.kind, i.kind === 'frame' ? !!i.layer.assetId : 0, i.layer.label ?? '', i.kind === 'text' ? i.layer.maxChars : 0])]);
    if (key !== this.key) {
      this.key = key;
      this.build(items);
    }
    for (const item of items) {
      const input = this.inputs.get(item.layer.id);
      if (input && item.kind === 'text' && document.activeElement !== input && input.value !== item.layer.text) input.value = item.layer.text;
      if (item.kind === 'text') this.count(item.layer, input?.value ?? item.layer.text);
    }
    const selected = new Set(this.e.store.selection);
    this.rows.forEach((row, id) => row.classList.toggle('is-selected', selected.has(id)));
  }

  private count(layer: TextLayer, text: string): void {
    const counter = this.rows.get(layer.id)?.querySelector('.dsgn-personalise__count');
    if (counter && layer.maxChars > 0) counter.textContent = `${Array.from(text).length} / ${layer.maxChars}`;
  }

  private build(items: Item[]): void {
    const e = this.e;
    const t = e.t;
    clear(this.body);
    this.inputs.clear();
    this.rows.clear();
    this.body.appendChild(h('p', { class: 'dsgn-hint dsgn-hint--small' }, items.length ? t('personaliseHint') : t('personaliseEmpty')));
    let photos = 0;
    let texts = 0;
    for (const item of items) {
      const row = item.kind === 'text' ? this.textRow(item.layer, ++texts) : this.frameRow(item.layer, ++photos);
      this.rows.set(item.layer.id, row);
      this.body.appendChild(row);
    }
    const s = e.config.config.settings;
    const more = h('div', { class: 'dsgn-personalise__more' },
      s.allow_text !== false ? button(t('addText'), { icon: 'text', class: 'dsgn-btn--sm', onClick: () => e.openPanel('text') }) : null,
      s.allow_uploads !== false ? button(t('placeImage'), { icon: 'upload', class: 'dsgn-btn--sm', onClick: () => e.commands.run('file.place') }) : null,
      startersAvailable(e) ? button(t('starters'), { icon: 'wand', class: 'dsgn-btn--sm', onClick: () => e.openPanel('starters') }) : null,
    );
    if (more.childElementCount) this.body.append(h('h4', { class: 'dsgn-section-title' }, t('personaliseMore')), more);
  }

  private textRow(layer: TextLayer, n: number): HTMLElement {
    const e = this.e;
    const label = layer.label || `${e.t('layerNameText')} ${n}`;
    const lines = Math.min(4, Math.max(1, layer.text.split('\n').length));
    const input = h('textarea', { class: 'dsgn-textarea', rows: lines, 'aria-label': label, maxlength: layer.maxChars > 0 ? layer.maxChars : undefined }) as HTMLTextAreaElement;
    input.value = layer.text;
    input.addEventListener('focus', () => e.store.select([layer.id]));
    input.addEventListener('input', () => {
      e.updateLayer(layer.id, { text: input.value } as Partial<Layer>, `personalise:${layer.id}`, 'Edit text');
      this.count(layer, input.value);
    });
    input.addEventListener('change', () => e.store.seal());
    this.inputs.set(layer.id, input);
    const row = h('div', { class: 'dsgn-personalise__row', dataset: { layer: layer.id } },
      h('label', { class: 'dsgn-personalise__label' }, icon('text', 14), h('span', null, label), layer.maxChars > 0 ? h('small', { class: 'dsgn-personalise__count' }) : null),
      input,
    );
    if (!isStyleFixed(layer)) row.appendChild(button(e.t('personaliseStyle'), { class: 'dsgn-btn--xs dsgn-btn--ghost', onClick: () => { e.store.select([layer.id]); e.openPanel('properties'); } }));
    return row;
  }

  private frameRow(layer: ImageLayer, n: number): HTMLElement {
    const e = this.e;
    const t = e.t;
    const label = layer.label || `${t('photoFrame')} ${n}`;
    const photo = e.frames.photoOf(layer);
    const thumb = photo ? h('img', { src: photo.preview ?? photo.url, alt: '' }) : icon('image', 22);
    const row = h('div', { class: 'dsgn-personalise__row dsgn-personalise__row--frame', dataset: { layer: layer.id } },
      h('div', { class: 'dsgn-personalise__label' }, icon('image', 14), h('span', null, label)),
      h('div', { class: 'dsgn-personalise__frame' },
        h('button', { type: 'button', class: 'dsgn-personalise__thumb', 'aria-label': label, onClick: () => e.store.select([layer.id]) }, thumb),
        button(layer.assetId ? t('frameReplacePhoto') : t('frameAddPhotoButton'), { icon: 'upload', class: `dsgn-btn--sm ${layer.assetId ? '' : 'dsgn-btn--primary'}`, onClick: () => e.frames.pick(layer.id) }),
      ),
    );
    if (layer.assetId && photo) {
      // Zoom and fit show while this photo is selected, so long lists (collages) stay short.
      row.appendChild(h('div', { class: 'dsgn-personalise__adjust' },
        field(t('frameZoom'), slider(Math.round(e.frames.zoomOf(layer) * 100), 100, MAX_FRAME_ZOOM * 100, 5, (v, final) => e.frames.setZoom(layer.id, v / 100, final))),
        h('div', { class: 'dsgn-actions' }, button(t('frameFit'), { class: 'dsgn-btn--xs', onClick: () => e.frames.fit(layer.id) }), h('small', { class: 'dsgn-hint dsgn-hint--small' }, t('frameDragHint'))),
      ));
    }
    return row;
  }
}
