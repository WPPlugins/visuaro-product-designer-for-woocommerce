import { h, icon } from '../dom';

type Rgb = [number, number, number];

export function hexToRgb(hex: string): Rgb {
  const clean = hex.replace('#', '');
  const full = clean.length === 3 ? clean.split('').map((c) => c + c).join('') : clean.slice(0, 6);
  const v = parseInt(full || '0', 16);
  return [(v >> 16) & 255, (v >> 8) & 255, v & 255];
}

export function rgbToHex([r, g, b]: Rgb): string {
  return `#${[r, g, b].map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('')}`;
}

function rgbToHsv([r, g, b]: Rgb): [number, number, number] {
  r /= 255; g /= 255; b /= 255;
  const max = Math.max(r, g, b);
  const d = max - Math.min(r, g, b);
  let hue = 0;
  if (d) hue = max === r ? ((g - b) / d) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
  return [(hue * 60 + 360) % 360, max ? d / max : 0, max];
}

function hsvToRgb(hue: number, s: number, v: number): Rgb {
  const c = v * s;
  const x = c * (1 - Math.abs(((hue / 60) % 2) - 1));
  const m = v - c;
  const [r, g, b] = hue < 60 ? [c, x, 0] : hue < 120 ? [x, c, 0] : hue < 180 ? [0, c, x] : hue < 240 ? [0, x, c] : hue < 300 ? [x, 0, c] : [c, 0, x];
  return [(r + m) * 255, (g + m) * 255, (b + m) * 255];
}

export interface SwatchGroup {
  title: string;
  colors: string[];
}

export type ColorPickerEl = HTMLElement & { setValue(hex: string): void };

/**
 * Saturation and brightness field, hue strip, hex and RGB entry, native
 * screen eyedropper where the browser has one, and swatch groups.
 */
export function colorPicker(initial: string, onChange: (hex: string, final: boolean) => void, groups: SwatchGroup[] = [], labels: { hex: string; eyedropper: string } = { hex: 'Hex', eyedropper: 'Pick colour' }): ColorPickerEl {
  let [hue, sat, val] = rgbToHsv(hexToRgb(/^#[0-9a-f]{3,6}$/i.test(initial) ? initial : '#000000'));
  const sv = h('div', { class: 'dsgn-cp__sv' }, h('div', { class: 'dsgn-cp__svthumb' }));
  const hueBar = h('div', { class: 'dsgn-cp__hue' }, h('div', { class: 'dsgn-cp__huethumb' }));
  const preview = h('span', { class: 'dsgn-cp__preview' });
  const hexInput = h('input', { class: 'dsgn-cp__hex', type: 'text', maxlength: 7, spellcheck: false, 'aria-label': labels.hex }) as HTMLInputElement;
  const rgbInputs = ['R', 'G', 'B'].map((c) => h('input', { class: 'dsgn-cp__num', type: 'number', min: 0, max: 255, 'aria-label': c }) as HTMLInputElement);
  const current = (): string => rgbToHex(hsvToRgb(hue, sat, val));
  const paint = (): void => {
    const hex = current();
    sv.style.background = `linear-gradient(to top,#000,transparent),linear-gradient(to right,#fff,hsl(${hue} 100% 50%))`;
    (sv.firstChild as HTMLElement).style.left = `${sat * 100}%`;
    (sv.firstChild as HTMLElement).style.top = `${(1 - val) * 100}%`;
    (sv.firstChild as HTMLElement).style.background = hex;
    (hueBar.firstChild as HTMLElement).style.left = `${(hue / 360) * 100}%`;
    preview.style.background = hex;
    if (document.activeElement !== hexInput) hexInput.value = hex.toUpperCase();
    hexToRgb(hex).forEach((v, i) => { if (document.activeElement !== rgbInputs[i]) rgbInputs[i]!.value = String(v); });
  };
  const emit = (final: boolean): void => {
    paint();
    onChange(current(), final);
  };
  const drag = (el: HTMLElement, apply: (fx: number, fy: number) => void): void => {
    el.addEventListener('pointerdown', (e) => {
      el.setPointerCapture(e.pointerId);
      const run = (ev: PointerEvent, final: boolean): void => {
        const r = el.getBoundingClientRect();
        apply(Math.max(0, Math.min(1, (ev.clientX - r.left) / r.width)), Math.max(0, Math.min(1, (ev.clientY - r.top) / r.height)));
        emit(final);
      };
      run(e, false);
      const move = (ev: PointerEvent): void => run(ev, false);
      const up = (ev: PointerEvent): void => {
        run(ev, true);
        el.removeEventListener('pointermove', move);
        el.removeEventListener('pointerup', up);
      };
      el.addEventListener('pointermove', move);
      el.addEventListener('pointerup', up);
    });
  };
  drag(sv, (fx, fy) => { sat = fx; val = 1 - fy; });
  drag(hueBar, (fx) => { hue = fx * 359.9; });
  const set = (hex: string, final: boolean): void => {
    if (!/^#?[0-9a-f]{6}$/i.test(hex)) return;
    [hue, sat, val] = rgbToHsv(hexToRgb(hex));
    emit(final);
  };
  hexInput.addEventListener('change', () => set(hexInput.value.startsWith('#') ? hexInput.value : `#${hexInput.value}`, true));
  hexInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') hexInput.blur(); });
  rgbInputs.forEach((input) => input.addEventListener('change', () => set(rgbToHex(rgbInputs.map((i) => Number(i.value) || 0) as Rgb), true)));
  const tools = h('div', { class: 'dsgn-cp__row' }, preview, hueBar);
  const Dropper = (window as unknown as { EyeDropper?: new () => { open(): Promise<{ sRGBHex: string }> } }).EyeDropper;
  if (Dropper) {
    tools.prepend(h('button', { type: 'button', class: 'dsgn-iconbtn', title: labels.eyedropper, 'aria-label': labels.eyedropper, onClick: () => void new Dropper().open().then((r) => set(r.sRGBHex, true)).catch(() => undefined) }, icon('eyedropper', 16)));
  }
  const el = h('div', { class: 'dsgn-cp' }, sv, tools, h('div', { class: 'dsgn-cp__inputs' }, h('label', null, h('span', null, labels.hex), hexInput), ...rgbInputs.map((input, i) => h('label', null, h('span', null, 'RGB'[i]!), input)))) as unknown as ColorPickerEl;
  for (const group of groups) {
    if (!group.colors.length) continue;
    const row = h('div', { class: 'dsgn-cp__swatches' });
    for (const c of group.colors) row.appendChild(h('button', { type: 'button', class: 'dsgn-cp__swatch', style: { background: c }, title: c, 'aria-label': c, onClick: () => set(c, true) }));
    el.append(h('div', { class: 'dsgn-cp__group' }, group.title), row);
  }
  el.setValue = (hex: string) => {
    if (!/^#[0-9a-f]{6}$/i.test(hex) || hex.toLowerCase() === current()) return;
    [hue, sat, val] = rgbToHsv(hexToRgb(hex));
    paint();
  };
  paint();
  return el;
}
