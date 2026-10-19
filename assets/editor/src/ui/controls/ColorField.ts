import { h } from '../dom';
import type { Editor } from '../Editor';
import { colorPicker } from './ColorPicker';
import { openPopover } from './Popover';
import { documentColors } from '../EditorSetup';
import { SWATCHES } from '../dom';

export type ColorChipEl = HTMLElement & { setValue(hex: string): void };

/** Colour chip that opens the studio colour picker with document, recent and swatch colours. */
export function colorChip(e: Editor, value: string, onChange: (hex: string, final: boolean) => void, opts: { label?: string; empty?: boolean; swatches?: string[]; showHex?: boolean } = {}): ColorChipEl {
  let current = /^#[0-9a-f]{6}$/i.test(value) ? value : '#000000';
  const swatch = h('span', { class: `dsgn-chip__swatch ${opts.empty ? 'is-empty' : ''}`, style: { background: opts.empty ? '' : current } });
  const hex = opts.showHex ? h('span', { class: 'dsgn-chip__hex' }, current.toUpperCase()) : null;
  const chip = h('button', { type: 'button', class: 'dsgn-chip', 'aria-label': opts.label ? `${opts.label} ${current}` : current, 'data-tip': opts.label ?? '' }, swatch, opts.label && !hex ? h('span', { class: 'dsgn-chip__label' }, opts.label) : null, hex) as unknown as ColorChipEl;
  chip.setValue = (next: string) => {
    if (!/^#[0-9a-f]{6}$/i.test(next)) return;
    current = next;
    swatch.classList.remove('is-empty');
    swatch.style.background = next;
    if (hex) hex.textContent = next.toUpperCase();
  };
  chip.addEventListener('click', () => {
    const ws = e.workspace;
    // A product with a colour palette offers only its colours.
    const palette = e.colorPalette();
    if (palette) {
      let close = (): void => undefined;
      const grid = h('div', { class: 'dsgn-cp dsgn-cp--palette' }, h('div', { class: 'dsgn-cp__group' }, e.t('productPalette')), h('div', { class: 'dsgn-cp__swatches' }, ...palette.map((c) => h('button', { type: 'button', class: `dsgn-cp__swatch ${c === current.toLowerCase() ? 'is-active' : ''}`, style: { background: c }, title: c, 'aria-label': c, onClick: () => { chip.setValue(c); onChange(c, true); close(); } }))));
      close = openPopover(chip, grid, { className: 'dsgn-popover--color', label: opts.label ?? e.t('color') });
      return;
    }
    const picker = colorPicker(current, (next, final) => {
      chip.setValue(next);
      onChange(next, final);
      if (final) ws.pushRecentColor(next);
    }, [
      { title: e.t('documentColors'), colors: documentColors(e.store.doc) },
      { title: e.t('recentColors'), colors: ws.s.recentColors },
      { title: e.t('swatches'), colors: [...(opts.swatches && opts.swatches.length ? opts.swatches : SWATCHES), ...ws.s.swatches] },
    ], { hex: e.t('hex'), eyedropper: e.t('toolEyedropper') });
    openPopover(chip, picker, { className: 'dsgn-popover--color', label: opts.label ?? e.t('color') });
  });
  return chip;
}

/** Factory registered with dom.colorInput so the classic panels use the studio picker too. */
export function studioColorFactory(e: Editor): (value: string, onChange: (hex: string, final: boolean) => void, swatches: string[]) => HTMLElement {
  return (value, onChange, swatches) => colorChip(e, value, onChange, { swatches, showHex: true });
}
