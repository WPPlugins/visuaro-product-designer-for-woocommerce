import { h, icon, SWATCHES } from '../dom';
import { collect } from '../extensions';
import type { Editor } from '../Editor';
import type { Layer } from '../../types/document';
import { colorPicker, type ColorPickerEl } from '../controls/ColorPicker';
import { segmented } from '../controls/Fields';
import { documentColors } from '../EditorSetup';

/**
 * Colour panel: picker bound to the selection (fill or stroke) or to the
 * foreground colour, swatch libraries (document, recent, product palette,
 * saved) and the print colour readout when a profile is assigned.
 */
export class ColorPanel {
  el: HTMLElement;
  private picker: ColorPickerEl;
  private target: HTMLElement;
  private swatches = h('div', { class: 'dsgn-colorpanel__swatches' });
  private ink = h('div', { class: 'dsgn-colorpanel__ink' });
  private signature = '';

  constructor(private e: Editor) {
    this.picker = colorPicker(e.workspace.s.foreground, (hex, final) => {
      if (e.store.selection.length) e.studio.applyColor(hex, e.workspace.s.colorTarget, final ? null : 'color-panel');
      else e.workspace.set({ foreground: hex });
      if (final) { e.workspace.pushRecentColor(hex); e.store.seal(); }
    }, [], { hex: e.t('hex'), eyedropper: e.t('toolEyedropper') });
    this.target = h('div');
    this.el = h('div', { class: 'dsgn-panel dsgn-panel--color' }, this.target, this.picker, this.ink, this.swatches);
  }

  private currentColor(): string {
    const layer = this.e.store.selectedLayers()[0] as (Layer & { color?: string }) | undefined;
    const ws = this.e.workspace.s;
    if (!layer) return ws.foreground;
    if (layer.type === 'qrcode' || layer.type === 'barcode') return layer.color ?? ws.foreground;
    if (ws.colorTarget === 'stroke') return layer.stroke ?? ws.foreground;
    return layer.fill && layer.fill !== 'transparent' ? layer.fill : layer.stroke ?? ws.foreground;
  }

  update(): void {
    if (!this.e.isPanelVisible('color')) return;
    const e = this.e;
    const t = e.t;
    const ws = e.workspace;
    const hex = this.currentColor();
    this.picker.setValue(hex);
    // A product with a colour palette offers only its colours.
    const palette = e.colorPalette();
    this.picker.hidden = !!palette;
    const sig = [palette?.join() ?? '', ws.s.colorTarget, ws.s.recentColors.join(), ws.s.swatches.join(), documentColors(e.store.doc).join(), e.store.selection.length > 0].join('|');
    if (sig !== this.signature) {
      this.signature = sig;
      this.target.replaceChildren(h('div', { class: 'dsgn-colorpanel__head' },
        h('span', { class: 'dsgn-colorpanel__label' }, e.store.selection.length ? t('applyTo') : t('foreground')),
        e.store.selection.length ? segmented([{ value: 'fill', icon: 'fillIcon', label: t('fill') }, { value: 'stroke', icon: 'stroke', label: t('stroke') }], ws.s.colorTarget, (v) => ws.set({ colorTarget: v })) : null,
      ));
      const group = (title: string, colors: string[], removable = false): HTMLElement | null => colors.length ? h('div', { class: 'dsgn-colorpanel__group' }, h('div', { class: 'dsgn-colorpanel__title' }, title), h('div', { class: 'dsgn-cp__swatches' }, ...colors.map((c) => h('button', { type: 'button', class: 'dsgn-cp__swatch', style: { background: c }, 'aria-label': c, 'data-tip': removable ? `${c}  (${t('rightClickRemove')})` : c, onClick: () => this.pick(c), onContextmenu: (ev: MouseEvent) => { if (!removable) return; ev.preventDefault(); ws.set({ swatches: ws.s.swatches.filter((s) => s !== c) }); } })))) : null;
      if (palette) {
        this.swatches.replaceChildren(group(t('productPalette'), palette)!);
        this.ink.replaceChildren();
        return;
      }
      this.swatches.replaceChildren(...[
        group(t('documentColors'), documentColors(e.store.doc)),
        group(t('recentColors'), ws.s.recentColors),
        group(t('swatches'), SWATCHES),
        group(t('savedSwatches'), ws.s.swatches, true),
      ].filter((n): n is HTMLElement => !!n), h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm dsgn-btn--outline', onClick: () => { const c = this.currentColor(); if (!ws.s.swatches.includes(c)) ws.set({ swatches: [...ws.s.swatches, c].slice(-40) }); } }, icon('plus', 14), h('span', null, t('saveSwatch'))));
    }
    this.ink.replaceChildren(...collect((x) => { const el = x.colorDetails?.(e, hex, (c) => this.pick(c)); return el ? [el] : []; }));
  }

  private pick(hex: string): void {
    if (this.e.store.selection.length) this.e.studio.applyColor(hex);
    else { this.e.workspace.set({ foreground: hex }); this.e.workspace.pushRecentColor(hex); }
    this.picker.setValue(hex);
  }
}
