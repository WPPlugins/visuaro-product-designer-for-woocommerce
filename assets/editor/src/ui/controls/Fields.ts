import { h, icon } from '../dom';
import { openPopover } from './Popover';

export interface ScrubOptions {
  label?: string;
  icon?: string;
  unit?: string;
  step?: number;
  min?: number;
  max?: number;
  precision?: number;
  title?: string;
  className?: string;
}

export type ScrubEl = HTMLElement & { setValue(v: number): void };

/** Evaluates simple arithmetic typed into a field ("120/2", "10+5.5") without eval. */
function evaluate(text: string): number | null {
  const clean = text.replace(/,/g, '.').replace(/[^\d.+\-*/() ]/g, '');
  if (!clean.trim()) return null;
  const tokens = clean.match(/\d*\.?\d+|[+\-*/()]/g);
  if (!tokens) return null;
  let i = 0;
  const factor = (): number => {
    const tk = tokens[i++];
    if (tk === '-') return -factor();
    if (tk === '(') { const v = expr(); i++; return v; }
    return parseFloat(tk ?? 'NaN');
  };
  const term = (): number => { let v = factor(); while (tokens[i] === '*' || tokens[i] === '/') { const op = tokens[i++]; const r = factor(); v = op === '*' ? v * r : v / r; } return v; };
  const expr = (): number => { let v = term(); while (tokens[i] === '+' || tokens[i] === '-') { const op = tokens[i++]; const r = term(); v = op === '+' ? v + r : v - r; } return v; };
  const out = expr();
  return Number.isFinite(out) ? out : null;
}

/**
 * Numeric field with a scrubbable label: drag the label left or right to
 * change the value (Shift for ten times, Alt for a tenth), arrow keys step,
 * and typed arithmetic is evaluated.
 */
export function scrubField(value: number, opts: ScrubOptions, onChange: (v: number, final: boolean) => void): ScrubEl {
  const step = opts.step ?? 1;
  const precision = opts.precision ?? (step < 1 ? 1 : 0);
  let current = value;
  const clamp = (v: number): number => Math.max(opts.min ?? -Infinity, Math.min(opts.max ?? Infinity, v));
  const fmt = (v: number): string => (Math.round(v * 10 ** precision) / 10 ** precision).toFixed(precision).replace(/\.0+$/, '');
  const input = h('input', { class: 'dsgn-scrub__input', type: 'text', inputmode: 'decimal', value: fmt(value), 'aria-label': opts.title ?? opts.label ?? '' }) as HTMLInputElement;
  const label = h('span', { class: 'dsgn-scrub__label', title: opts.title ?? '' }, opts.icon ? icon(opts.icon, 14) : opts.label ?? '');
  const el = h('label', { class: `dsgn-scrub ${opts.className ?? ''}` }, label, input, opts.unit ? h('span', { class: 'dsgn-scrub__unit' }, opts.unit) : null) as unknown as ScrubEl;
  const commit = (v: number, final: boolean): void => {
    current = clamp(v);
    input.value = fmt(current);
    onChange(current, final);
  };
  label.addEventListener('pointerdown', (e) => {
    e.preventDefault();
    label.setPointerCapture(e.pointerId);
    const startX = e.clientX;
    const startV = current;
    el.classList.add('is-scrubbing');
    const move = (ev: PointerEvent): void => {
      const mult = ev.shiftKey ? 10 : ev.altKey ? 0.1 : 1;
      commit(startV + Math.round((ev.clientX - startX) / 2) * step * mult, false);
    };
    const up = (): void => {
      el.classList.remove('is-scrubbing');
      label.removeEventListener('pointermove', move);
      label.removeEventListener('pointerup', up);
      onChange(current, true);
    };
    label.addEventListener('pointermove', move);
    label.addEventListener('pointerup', up);
  });
  input.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
      e.preventDefault();
      commit(current + (e.key === 'ArrowUp' ? 1 : -1) * step * (e.shiftKey ? 10 : 1), true);
    }
    if (e.key === 'Enter') input.blur();
    if (e.key === 'Escape') { input.value = fmt(current); input.blur(); }
  });
  input.addEventListener('change', () => {
    const v = evaluate(input.value);
    if (v === null) input.value = fmt(current);
    else commit(v, true);
  });
  input.addEventListener('focus', () => input.select());
  el.setValue = (v: number) => {
    current = v;
    if (document.activeElement !== input) input.value = fmt(v);
  };
  return el;
}

export type FontPickerEl = HTMLButtonElement & { setValue(family: string): void };

/** Font family picker: every entry is drawn in its own face, with search, recent fonts and live preview on hover. */
export function fontPicker(current: string, fonts: string[], recent: string[], labels: { search: string; recent: string; all: string }, onPick: (family: string) => void, onPreview?: (family: string | null) => void): FontPickerEl {
  const name = h('span', { class: 'dsgn-fontpick__name', style: { fontFamily: current } }, current);
  const btn = h('button', { type: 'button', class: 'dsgn-fontpick', 'aria-haspopup': 'listbox' }, name, icon('chevronDown', 14)) as FontPickerEl;
  btn.setValue = (family: string) => {
    name.textContent = family;
    name.style.fontFamily = family;
  };
  btn.addEventListener('click', () => {
    const search = h('input', { type: 'search', class: 'dsgn-fontpick__search', placeholder: labels.search, 'aria-label': labels.search }) as HTMLInputElement;
    const list = h('div', { class: 'dsgn-fontpick__list', role: 'listbox' });
    let picked = false;
    const render = (): void => {
      list.replaceChildren();
      const q = search.value.trim().toLowerCase();
      const section = (title: string, items: string[]): void => {
        const shown = items.filter((f) => !q || f.toLowerCase().includes(q));
        if (!shown.length) return;
        list.appendChild(h('div', { class: 'dsgn-fontpick__group' }, title));
        for (const f of shown) {
          list.appendChild(h('button', { type: 'button', role: 'option', class: `dsgn-fontpick__item ${f === current ? 'is-active' : ''}`, 'aria-selected': String(f === current), style: { fontFamily: f }, onPointerenter: () => onPreview?.(f), onClick: () => { picked = true; current = f; btn.setValue(f); onPick(f); close(); } }, f));
        }
      };
      if (!q) section(labels.recent, recent.filter((f) => fonts.includes(f)));
      section(labels.all, fonts);
    };
    search.addEventListener('input', render);
    search.addEventListener('keydown', (e) => {
      const items = Array.from(list.querySelectorAll<HTMLButtonElement>('.dsgn-fontpick__item'));
      if (e.key === 'ArrowDown') { e.preventDefault(); items[0]?.focus(); }
      if (e.key === 'Enter' && items[0]) items[0].click();
    });
    list.addEventListener('keydown', (e) => {
      const items = Array.from(list.querySelectorAll<HTMLButtonElement>('.dsgn-fontpick__item'));
      const i = items.indexOf(document.activeElement as HTMLButtonElement);
      if (e.key === 'ArrowDown') { e.preventDefault(); items[Math.min(items.length - 1, i + 1)]?.focus(); }
      if (e.key === 'ArrowUp') { e.preventDefault(); if (i <= 0) search.focus(); else items[i - 1]?.focus(); }
    });
    render();
    const close = openPopover(btn, h('div', { class: 'dsgn-fontpick__pop' }, search, list), { className: 'dsgn-popover--fonts', label: labels.all, onClose: () => { if (!picked) onPreview?.(null); } });
    setTimeout(() => search.focus(), 0);
  });
  return btn;
}

/** Segmented icon buttons (alignment, shape kind, colour target). */
export function segmented<T extends string>(options: { value: T; icon?: string; label: string }[], active: T | null, onPick: (value: T) => void): HTMLElement {
  return h('div', { class: 'dsgn-seg', role: 'group' }, ...options.map((o) => h('button', { type: 'button', class: 'dsgn-seg__btn', 'aria-pressed': String(o.value === active), title: o.label, 'aria-label': o.label, onClick: () => onPick(o.value) }, o.icon ? icon(o.icon, 16) : o.label)));
}
