import { h, icon, clear } from '../dom';
import type { EditorContext } from '../EditorContext';
import type { Editor } from '../Editor';
import type { Layer } from '../../types/document';
import { SetViewLayersCommand } from '../../core/history/Command';
import { layerThumb } from './layers/LayerThumb';
import { scrubField } from '../controls/Fields';
import { isFrozen } from '../../core/state/LayerConstraints';

const BLENDS = ['normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'color-dodge', 'color-burn', 'hard-light', 'soft-light', 'difference', 'exclusion', 'hue', 'saturation', 'color', 'luminosity'];

/**
 * Layers panel: blend mode and opacity for the selection, a tree with
 * thumbnails, visibility and lock toggles, expandable groups, double click
 * to rename, drag to reorder, and a footer with the common layer actions.
 * Top of the list is frontmost.
 */
export class LayersPanel {
  el: HTMLElement;
  private list: HTMLElement;
  private header: HTMLElement;
  private footer: HTMLElement;
  private expanded = new Set<string>();
  private renaming: string | null = null;

  constructor(private ctx: EditorContext) {
    this.header = h('div', { class: 'dsgn-layers__header' });
    this.list = h('ol', { class: 'dsgn-layers', role: 'tree', 'aria-label': ctx.t('layers'), 'aria-multiselectable': 'true' });
    this.footer = h('div', { class: 'dsgn-layers__footer' });
    this.el = h('div', { class: 'dsgn-panel dsgn-panel--layers' }, this.header, h('div', { class: 'dsgn-layers__scroll' }, this.list), this.footer);
  }

  private get e(): Editor {
    return this.ctx as unknown as Editor;
  }

  update(): void {
    if (!this.ctx.isPanelVisible('layers')) return;
    if (this.el.contains(document.activeElement) && document.activeElement instanceof HTMLInputElement) return;
    const t = this.ctx.t;
    const view = this.ctx.store.view();
    const selected = this.ctx.store.selectedLayers();
    const first = selected[0];
    const blend = h('select', { class: 'dsgn-select dsgn-select--sm', 'aria-label': t('blend'), disabled: first ? undefined : true }) as HTMLSelectElement;
    for (const mode of BLENDS) blend.appendChild(h('option', { value: mode, selected: first?.blendMode === mode ? true : undefined }, t(`blend_${mode}`) === `blend_${mode}` ? mode : t(`blend_${mode}`)));
    blend.addEventListener('change', () => this.ctx.updateSelected({ blendMode: blend.value as Layer['blendMode'] }, null, 'Blend'));
    const opacity = scrubField(Math.round((first?.opacity ?? 1) * 100), { label: t('opacityShort'), unit: '%', min: 0, max: 100, step: 1, title: t('opacity') }, (v, final) => this.ctx.updateSelected({ opacity: v / 100 }, final ? null : 'layers-op', 'Opacity'));
    if (!first) opacity.classList.add('is-disabled');
    this.header.replaceChildren(blend, opacity);
    clear(this.list);
    if (!view || !view.layers.length) {
      this.list.appendChild(h('li', { class: 'dsgn-layers__empty' }, icon('layers', 22), h('span', null, t('noLayers'))));
    } else {
      view.layers.slice().reverse().forEach((layer) => this.renderRow(layer, 0, view.layers.indexOf(layer), null));
    }
    const cmd = (id: string, iconName: string): HTMLElement => {
      const c = this.e.commands.get(id);
      return h('button', { type: 'button', class: 'dsgn-iconbtn dsgn-iconbtn--xs', 'aria-label': c?.label ?? id, 'data-tip': c?.label ?? id, disabled: this.e.commands.isEnabled(id) ? undefined : true, onClick: () => this.e.commands.run(id) }, icon(iconName, 15));
    };
    this.footer.replaceChildren(h('span', { class: 'dsgn-layers__count' }, `${view?.layers.length ?? 0} ${(view?.layers.length ?? 0) === 1 ? t('layerCountOne') : t('layersCount')}`), cmd('object.group', 'group'), cmd('object.ungroup', 'layers'), cmd('object.lock', 'lock'), cmd('edit.duplicate', 'copy'), cmd('edit.delete', 'trash'));
  }

  private renderRow(layer: Layer, depth: number, index: number, parentId: string | null): void {
    const t = this.ctx.t;
    const store = this.ctx.store;
    const selected = store.selection.includes(layer.id);
    const isGroup = layer.type === 'group';
    const open = isGroup && this.expanded.has(layer.id);
    const label = layer.type === 'text' ? layer.text.slice(0, 32) || layer.name : layer.name || layer.type;
    const name: HTMLElement = this.renaming === layer.id
      ? h('input', { class: 'dsgn-layer__rename', type: 'text', value: layer.name, 'aria-label': t('rename') })
      : h('span', { class: 'dsgn-layer__name', title: label }, label);
    const thumb = isGroup ? h('span', { class: 'dsgn-layer__thumb is-folder' }, icon('folder', 16)) : h('span', { class: 'dsgn-layer__thumb' }, h('img', { src: layerThumb(layer, { images: this.ctx.images, assetUrl: (id) => this.ctx.assetUrl(id), proxy: true }), alt: '' }));
    const row = h('li', { role: 'treeitem', 'aria-selected': String(selected), 'aria-level': String(depth + 1), 'aria-expanded': isGroup ? String(open) : undefined, class: `dsgn-layer ${selected ? 'is-selected' : ''} ${layer.visible ? '' : 'is-hidden'} ${layer.locked ? 'is-locked' : ''}`, tabindex: 0, draggable: depth === 0 && !layer.locked && this.renaming !== layer.id, style: { paddingLeft: `${6 + depth * 16}px` } },
      h('button', { type: 'button', class: 'dsgn-layer__eye', 'aria-label': layer.visible ? t('hide') : t('show'), onClick: (ev: Event) => { ev.stopPropagation(); this.ctx.updateLayer(layer.id, { visible: !layer.visible }, null, layer.visible ? 'Hide' : 'Show'); } }, icon(layer.visible ? 'eye' : 'eyeOff', 15)),
      isGroup ? h('button', { type: 'button', class: `dsgn-layer__twisty ${open ? 'is-open' : ''}`, 'aria-label': open ? t('collapse') : t('expand'), onClick: (ev: Event) => { ev.stopPropagation(); if (open) this.expanded.delete(layer.id); else this.expanded.add(layer.id); this.update(); } }, icon('chevronRight', 14)) : h('span', { class: 'dsgn-layer__twisty' }),
      thumb, name,
      h('button', { type: 'button', class: `dsgn-layer__lock ${layer.locked ? 'is-on' : ''}`, 'aria-label': layer.locked ? t('unlock') : t('lock'), disabled: !layer.editable, onClick: (ev: Event) => { ev.stopPropagation(); this.ctx.updateLayer(layer.id, { locked: !layer.locked }, null, 'Lock'); } }, icon(layer.locked ? 'lock' : 'unlock', 14)),
    );
    row.addEventListener('click', (ev) => {
      // Parts the store fixed completely cannot be selected by customers.
      if (isFrozen(layer)) return;
      if (ev.shiftKey && store.selection.length) {
        const view = store.view();
        if (view && !parentId) {
          const ids = view.layers.map((l) => l.id);
          const a = ids.indexOf(store.selection[0]!);
          const b = ids.indexOf(layer.id);
          store.select(ids.slice(Math.min(a, b), Math.max(a, b) + 1));
          return;
        }
      }
      if (ev.metaKey || ev.ctrlKey) store.select(selected ? store.selection.filter((id) => id !== layer.id) : [...store.selection, layer.id]);
      else store.select([layer.id]);
    });
    row.addEventListener('dblclick', (ev) => {
      if ((ev.target as HTMLElement).closest('button')) return;
      this.renaming = layer.id;
      this.update();
      const input = this.list.querySelector<HTMLInputElement>('.dsgn-layer__rename');
      if (!input) return;
      input.focus();
      input.select();
      const finish = (commit: boolean): void => {
        const value = input.value.trim();
        this.renaming = null;
        input.blur();
        if (commit && value && value !== layer.name) this.ctx.updateLayer(layer.id, { name: value.slice(0, 80) }, null, 'Rename');
        else this.update();
      };
      input.addEventListener('keydown', (k) => { k.stopPropagation(); if (k.key === 'Enter') finish(true); if (k.key === 'Escape') finish(false); });
      input.addEventListener('blur', () => { if (this.renaming === layer.id) finish(true); });
    });
    row.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); store.select([layer.id]); }
      if (ev.key === 'F2') { ev.preventDefault(); row.dispatchEvent(new MouseEvent('dblclick')); }
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') { ev.preventDefault(); const rows = Array.from(this.list.querySelectorAll<HTMLElement>('.dsgn-layer')); rows[rows.indexOf(row) + (ev.key === 'ArrowDown' ? 1 : -1)]?.focus(); }
    });
    if (depth === 0) {
      row.addEventListener('dragstart', (ev) => { ev.dataTransfer?.setData('text/plain', layer.id); row.classList.add('is-dragging'); });
      row.addEventListener('dragend', () => row.classList.remove('is-dragging'));
      row.addEventListener('dragover', (ev) => { ev.preventDefault(); const r = row.getBoundingClientRect(); row.classList.toggle('is-over-top', ev.clientY < r.top + r.height / 2); row.classList.toggle('is-over-bottom', ev.clientY >= r.top + r.height / 2); });
      row.addEventListener('dragleave', () => row.classList.remove('is-over-top', 'is-over-bottom'));
      row.addEventListener('drop', (ev) => {
        ev.preventDefault();
        const above = row.classList.contains('is-over-top');
        row.classList.remove('is-over-top', 'is-over-bottom');
        const dragged = ev.dataTransfer?.getData('text/plain');
        const view = store.view();
        if (!dragged || dragged === layer.id || !view) return;
        const moving = view.layers.find((l) => l.id === dragged);
        if (!moving) return;
        const rest = view.layers.filter((l) => l.id !== dragged);
        const target = rest.findIndex((l) => l.id === layer.id);
        rest.splice(above ? target + 1 : target, 0, moving);
        store.execute(new SetViewLayersCommand(view.id, rest, 'Reorder'));
      });
    }
    this.list.appendChild(row);
    if (open && layer.type === 'group') layer.children.slice().reverse().forEach((child) => this.renderRow(child, depth + 1, index, layer.id));
  }
}
