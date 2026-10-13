type Child = Node | string | number | null | undefined | false | Child[];
type Attrs = Record<string, unknown> | null;

/** Tiny hyperscript. Event handlers are attrs starting with "on", everything else is an attribute or property. */
export function h<K extends keyof HTMLElementTagNameMap>(tag: K, attrs?: Attrs, ...children: Child[]): HTMLElementTagNameMap[K] {
  const el = document.createElement(tag);
  if (attrs) {
    for (const [key, value] of Object.entries(attrs)) {
      if (value === null || value === undefined || value === false) continue;
      if (key.startsWith('on') && typeof value === 'function') el.addEventListener(key.slice(2).toLowerCase(), value as EventListener);
      else if (key === 'class') el.className = String(value);
      else if (key === 'style' && typeof value === 'object') Object.assign(el.style, value);
      else if (key === 'dataset' && typeof value === 'object') Object.assign(el.dataset, value);
      else if (key in el && typeof value !== 'string' && key !== 'value') (el as unknown as Record<string, unknown>)[key] = value;
      else el.setAttribute(key, String(value === true ? '' : value));
    }
  }
  append(el, children);
  return el;
}

function append(el: HTMLElement, children: Child[]): void {
  for (const child of children) {
    if (child === null || child === undefined || child === false) continue;
    if (Array.isArray(child)) append(el, child);
    else if (child instanceof Node) el.appendChild(child);
    else el.appendChild(document.createTextNode(String(child)));
  }
}

export function clear(el: HTMLElement): void {
  while (el.firstChild) el.removeChild(el.firstChild);
}

const ICONS: Record<string, string> = {
  text: '<path d="M5 5h14v3h-2V7h-4v10h2v2H9v-2h2V7H7v1H5z"/>',
  image: '<path d="M4 5h16v14H4zm2 2v7l3-3 3 3 4-4 2 2V7zm3 1a1.5 1.5 0 110 3 1.5 1.5 0 010-3z"/>',
  shapes: '<path d="M4 4h7v7H4zm9 0a3.5 3.5 0 110 7 3.5 3.5 0 010-7zM7.5 13L11 20H4zM13 13h7v7h-7z"/>',
  clipart: '<path d="M12 2l2.9 6.3 6.9.7-5.2 4.6 1.6 6.8L12 16.9 5.8 20.4l1.6-6.8L2.2 9l6.9-.7z"/>',
  qr: '<path d="M3 3h8v8H3zm2 2v4h4V5zm8-2h8v8h-8zm2 2v4h4V5zM3 13h8v8H3zm2 2v4h4v-4zm8-2h2v2h-2zm4 0h4v2h-4zm-4 4h2v4h-2zm4-2h2v2h-2zm2 2h2v4h-2z"/>',
  layers: '<path d="M12 3l9 5-9 5-9-5zm-6.5 8.3L12 15l6.5-3.7L21 13l-9 5-9-5zm0 4L12 19l6.5-3.7L21 17l-9 5-9-5z"/>',
  sliders: '<path d="M4 6h10v2H4zm12 0h4v2h-4zM4 11h4v2H4zm6 0h10v2H10zM4 16h12v2H4zm14 0h2v2h-2z"/>',
  check: '<path d="M9 16.2l-3.5-3.5L4 14.2 9 19.2 20 8.2l-1.5-1.4z"/>',
  undo: '<path d="M12 5V2L7 7l5 5V8c3.3 0 6 2.7 6 6s-2.7 6-6 6-6-2.7-6-6H4c0 4.4 3.6 8 8 8s8-3.6 8-8-3.6-8-8-8z"/>',
  redo: '<path d="M12 5V2l5 5-5 5V8c-3.3 0-6 2.7-6 6s2.7 6 6 6 6-2.7 6-6h2c0 4.4-3.6 8-8 8s-8-3.6-8-8 3.6-8 8-8z"/>',
  zoomIn: '<path d="M10 3a7 7 0 015.6 11.2l5.1 5.1-1.4 1.4-5.1-5.1A7 7 0 1110 3zm0 2a5 5 0 100 10 5 5 0 000-10zm-1 2h2v2h2v2h-2v2H9v-2H7V9h2z"/>',
  zoomOut: '<path d="M10 3a7 7 0 015.6 11.2l5.1 5.1-1.4 1.4-5.1-5.1A7 7 0 1110 3zm0 2a5 5 0 100 10 5 5 0 000-10zM7 9h6v2H7z"/>',
  fit: '<path d="M3 3h6v2H5v4H3zm12 0h6v6h-2V5h-4zM3 15h2v4h4v2H3zm16 0h2v6h-6v-2h4z"/>',
  close: '<path d="M6.3 4.9L12 10.6l5.7-5.7 1.4 1.4-5.7 5.7 5.7 5.7-1.4 1.4-5.7-5.7-5.7 5.7-1.4-1.4 5.7-5.7-5.7-5.7z"/>',
  trash: '<path d="M6 7h12l-1 14H7zm3-4h6l1 2h4v2H4V5h4z"/>',
  copy: '<path d="M8 3h11v13h-2V5H8zM5 7h11v14H5zm2 2v10h7V9z"/>',
  up: '<path d="M12 5l7 7-1.4 1.4L13 8.8V20h-2V8.8l-4.6 4.6L5 12z"/>',
  down: '<path d="M12 19l-7-7 1.4-1.4L11 15.2V4h2v11.2l4.6-4.6L19 12z"/>',
  lock: '<path d="M7 10V7a5 5 0 0110 0v3h1v11H6V10zm2 0h6V7a3 3 0 00-6 0z"/>',
  unlock: '<path d="M7 10V7a5 5 0 019.8-1.5l-1.9.6A3 3 0 009 7v3h9v11H6V10z"/>',
  eye: '<path d="M12 5c5 0 9 4 10 7-1 3-5 7-10 7S3 15 2 12c1-3 5-7 10-7zm0 3a4 4 0 100 8 4 4 0 000-8z"/>',
  eyeOff: '<path d="M3 4.3L4.4 3 21 19.6 19.6 21l-3-3A11 11 0 0112 19c-5 0-9-4-10-7a12 12 0 014.2-5.4zM12 5c5 0 9 4 10 7a12 12 0 01-2.6 3.9l-3-3A4 4 0 0011 7.6L8.9 5.5A10 10 0 0112 5z"/>',
  flipH: '<path d="M11 3h2v18h-2zM3 6l6 6-6 6zm18 0l-6 6 6 6z"/>',
  flipV: '<path d="M3 11h18v2H3zM6 3l6 6 6-6zm0 18l6-6 6 6z"/>',
  centerH: '<path d="M11 2h2v20h-2zM4 8h5v8H4zm11 0h5v8h-5z"/>',
  centerV: '<path d="M2 11h20v2H2zM8 4h8v5H8zm0 11h8v5H8z"/>',
  cart: '<path d="M3 3h3l2.7 11.4A2 2 0 0010.6 16h7.9a2 2 0 001.9-1.4L22 8H7.2L6.6 5H3zm7 15a1.5 1.5 0 110 3 1.5 1.5 0 010-3zm8 0a1.5 1.5 0 110 3 1.5 1.5 0 010-3z"/>',
  save: '<path d="M4 3h12l4 4v14H4zm3 2v5h8V5zm5 8a3 3 0 100 6 3 3 0 000-6z"/>',
  warning: '<path d="M12 2l11 19H1zm-1 7v5h2V9zm0 7v2h2v-2z"/>',
  search: '<path d="M10 3a7 7 0 015.6 11.2l5.1 5.1-1.4 1.4-5.1-5.1A7 7 0 1110 3zm0 2a5 5 0 100 10 5 5 0 000-10z"/>',
  plus: '<path d="M11 4h2v7h7v2h-7v7h-2v-7H4v-2h7z"/>',
  grid: '<path d="M3 3h18v18H3zm2 2v4h4V5zm6 0v4h4V5zm6 0v4h2V5zM5 11v4h4v-4zm6 0v4h4v-4zm6 0v4h2v-4zM5 17v2h4v-2zm6 0v2h4v-2zm6 0v2h2v-2z"/>',
  sticker: '<path d="M5 3h14a2 2 0 012 2v9l-7 7H5a2 2 0 01-2-2V5a2 2 0 012-2zm9 16l5-5h-5zM8 9a1.2 1.2 0 100 2.4A1.2 1.2 0 008 9zm6 0a1.2 1.2 0 100 2.4A1.2 1.2 0 0014 9zm-6.5 5a4 4 0 007 0z"/>',
  sparkle: '<path d="M10 3l1.8 5.2L17 10l-5.2 1.8L10 17l-1.8-5.2L3 10l5.2-1.8zm8 9l1 3 3 1-3 1-1 3-1-3-3-1 3-1z"/>',
  comment: '<path d="M4 4h16v11H9l-5 4zm2 2v9.2L8.3 13H18V6z"/>',
  more: '<path d="M5 10a2 2 0 110 4 2 2 0 010-4zm7 0a2 2 0 110 4 2 2 0 010-4zm7 0a2 2 0 110 4 2 2 0 010-4z"/>',
  hand: '<path d="M9 3a1.5 1.5 0 013 0v7h1V4a1.5 1.5 0 013 0v7h1V6a1.5 1.5 0 013 0v9a6 6 0 01-6 6h-2.5a6 6 0 01-5.2-3L3.2 13a1.5 1.5 0 012.6-1.5L8 14.5V7a1.5 1.5 0 013 0z"/>',
  cursor: '<path d="M5 3l14 9-6 1.5L16 20l-2 1-3-6.5L7 19z"/>',
  bold: '<path d="M7 4h6a4 4 0 012.8 6.9A4.5 4.5 0 0113.5 20H7zm3 3v3.5h3a1.75 1.75 0 000-3.5zm0 6v4h3.5a2 2 0 000-4z"/>',
  italic: '<path d="M10 4h8v2h-3l-4 12h3v2H6v-2h3l4-12h-3z"/>',
  underline: '<path d="M6 3h2v8a4 4 0 008 0V3h2v8a6 6 0 01-12 0zM5 19h14v2H5z"/>',
  pen: '<path d="M12 2l3 7 5 1-6 6 1 6-3-2-3 2 1-6-6-6 5-1zm0 5.5a1.5 1.5 0 100 3 1.5 1.5 0 000-3z"/>',
  brush: '<path d="M20.7 3.3a1 1 0 00-1.4 0L9 13.6l1.4 1.4L20.7 4.7a1 1 0 000-1.4zM7.5 14.5C5.6 14.5 4 16 4 18c0 1-.8 2-2 2 1 1.2 2.6 2 4.5 2 2.8 0 4.5-2 4.5-4.5 0-1.7-1.4-3-3.5-3z"/>',
  eyedropper: '<path d="M20.7 5.6l-2.3-2.3a1 1 0 00-1.4 0l-3.1 3.1-1.9-1.9-1.4 1.4 1.4 1.4-8 8V21h3.7l8-8 1.4 1.4 1.4-1.4-1.9-1.9 3.1-3.1a1 1 0 000-1.4zM6.9 19H5v-1.9l7.3-7.3 1.9 1.9z"/>',
  rotateCw: '<path d="M12 4a8 8 0 107.4 11h-2.2A6 6 0 1112 6c1.7 0 3.1.7 4.2 1.8L13 11h7V4l-2.4 2.4A8 8 0 0012 4z"/>',
  rotateCcw: '<path d="M12 4a8 8 0 11-7.4 11h2.2A6 6 0 1012 6c-1.7 0-3.1.7-4.2 1.8L11 11H4V4l2.4 2.4A8 8 0 0112 4z"/>',
  alignLeftEdge: '<path d="M3 3h2v18H3zm4 4h10v4H7zm0 6h14v4H7z"/>',
  alignRightEdge: '<path d="M19 3h2v18h-2zM7 7h10v4H7zM3 13h14v4H3z"/>',
  alignTopEdge: '<path d="M3 3h18v2H3zm4 4h4v10H7zm6 0h4v14h-4z"/>',
  alignBottomEdge: '<path d="M3 19h18v2H3zM7 7h4v10H7zm6-4h4v14h-4z"/>',
  distributeH: '<path d="M3 3h2v18H3zm16 0h2v18h-2zM9 7h6v10H9z"/>',
  distributeV: '<path d="M3 3h18v2H3zm0 16h18v2H3zM7 9h10v6H7z"/>',
  chevronDown: '<path d="M7.4 8.6L12 13.2l4.6-4.6L18 10l-6 6-6-6z"/>',
  chevronRight: '<path d="M8.6 16.6L13.2 12 8.6 7.4 10 6l6 6-6 6z"/>',
  swap: '<path d="M7 4l-4 4 4 4V9h9V7H7zm10 8v3H8v2h9v3l4-4z"/>',
  menu: '<path d="M3 6h18v2H3zm0 5h18v2H3zm0 5h18v2H3z"/>',
  history: '<path d="M13 3a9 9 0 00-9 9H1l3.9 3.9L9 12H6a7 7 0 112 4.9l-1.4 1.4A9 9 0 1013 3zm-1 5v5l4.3 2.5.7-1.2-3.5-2.1V8z"/>',
  compass: '<path d="M12 2a10 10 0 100 20 10 10 0 000-20zm0 2a8 8 0 110 16 8 8 0 010-16zm3.5 4.5l-5 2-2 5 5-2z"/>',
  palette: '<path d="M12 3a9 9 0 000 18c1.1 0 2-.9 2-2 0-.5-.2-1-.5-1.3a2 2 0 011.5-3.3H17a4 4 0 004-4c0-4-4-7.4-9-7.4zM6.5 12a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm3-4a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm5 0a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm3 4a1.5 1.5 0 110-3 1.5 1.5 0 010 3z"/>',
  link: '<path d="M10.6 13.4a1 1 0 010-1.4l2.8-2.8a1 1 0 111.4 1.4l-2.8 2.8a1 1 0 01-1.4 0zM7.8 19.1a3.5 3.5 0 01-2.5-6l2.1-2.1 1.4 1.4-2.1 2.1a1.5 1.5 0 002.1 2.1l2.1-2.1 1.4 1.4-2.1 2.1a3.5 3.5 0 01-2.4 1.1zM15.2 13.1l-1.4-1.4 2.1-2.1a1.5 1.5 0 00-2.1-2.1l-2.1 2.1-1.4-1.4 2.1-2.1a3.5 3.5 0 015 5z"/>',
  ruler: '<path d="M3 17L17 3l4 4L7 21zm3 0l1 1 1-1-1-1zm3-3l2 2 1-1-2-2zm3-3l1 1 1-1-1-1zm3-3l2 2 1-1-2-2z"/>',
  magnet: '<path d="M4 4h5v7a3 3 0 006 0V4h5v7a8 8 0 01-16 0zm2 2v2h1V6zm10 0v2h2V6z"/>',
  shirt: '<path d="M8 3l4 2 4-2 6 3-3 5-2-1v11H7V10l-2 1-3-5z"/>',
  expand: '<path d="M4 4h6v2H7.4l3.3 3.3-1.4 1.4L6 7.4V10H4zm16 0v6h-2V7.4l-3.3 3.3-1.4-1.4L16.6 6H14V4zM4 20v-6h2v2.6l3.3-3.3 1.4 1.4L7.4 18H10v2zm16 0h-6v-2h2.6l-3.3-3.3 1.4-1.4 3.3 3.3V14h2z"/>',
  moon: '<path d="M12 3a9 9 0 109 9 7 7 0 01-9-9z"/>',
  sun: '<path d="M12 7a5 5 0 110 10 5 5 0 010-10zM11 1h2v3h-2zm0 19h2v3h-2zM3.5 4.9l1.4-1.4L7 5.6 5.6 7zM17 18.4l1.4-1.4 2.1 2.1-1.4 1.4zM1 11h3v2H1zm19 0h3v2h-3zM3.5 19.1L5.6 17 7 18.4l-2.1 2.1zM17 5.6l2.1-2.1 1.4 1.4L18.4 7z"/>',
  upload: '<path d="M11 16V7.8L8.4 10.4 7 9l5-5 5 5-1.4 1.4L13 7.8V16zm-6 2h14v2H5z"/>',
  download: '<path d="M11 4h2v8.2l2.6-2.6L17 11l-5 5-5-5 1.4-1.4 2.6 2.6zM5 18h14v2H5z"/>',
  folder: '<path d="M3 5h7l2 2h9v12H3zm2 4v8h14V9z"/>',
  share: '<path d="M18 2a3 3 0 00-2.9 3.8L8.9 9.1a3 3 0 100 5.8l6.2 3.3A3 3 0 1018 16a3 3 0 00-2 .8l-6-3.2a3 3 0 000-3.2l6-3.2A3 3 0 1018 2z"/>',
  group: '<path d="M3 3h5v2H5v3H3zm13 0h5v5h-2V5h-3zM3 16h2v3h3v2H3zm16 0h2v5h-5v-2h3zM8 8h8v8H8z"/>',
  stroke: '<path d="M4 4h16v16H4zm3 3v10h10V7z"/>',
  fillIcon: '<path d="M4 4h16v16H4z"/>',
  target: '<path d="M11 2h2v3.1A7 7 0 0118.9 11H22v2h-3.1A7 7 0 0113 18.9V22h-2v-3.1A7 7 0 015.1 13H2v-2h3.1A7 7 0 0111 5.1zm1 5a5 5 0 100 10 5 5 0 000-10z"/>',
  wand: '<path d="M3 19.6L14.6 8l1.4 1.4L4.4 21zM17 2l.8 2.2L20 5l-2.2.8L17 8l-.8-2.2L14 5l2.2-.8zm3 7l.5 1.5L22 11l-1.5.5L20 13l-.5-1.5L18 11l1.5-.5zM11 2l.5 1.5L13 4l-1.5.5L11 6l-.5-1.5L9 4l1.5-.5z"/>',
  info: '<path d="M12 2a10 10 0 110 20 10 10 0 010-20zm-1 8v7h2v-7zm0-3v2h2V7z"/>',
  keyboard: '<path d="M2 6h20v12H2zm2 2v8h16V8zm1 1h2v2H5zm3 0h2v2H8zm3 0h2v2h-2zm3 0h2v2h-2zm3 0h2v2h-2zM5 12h2v2H5zm3 0h8v2H8zm9 0h2v2h-2z"/>',
  alignLeft: '<path d="M3 4h18v2H3zm0 4h10v2H3zm0 4h18v2H3zm0 4h10v2H3z"/>',
  alignCenter: '<path d="M3 4h18v2H3zm4 4h10v2H7zm-4 4h18v2H3zm4 4h10v2H7z"/>',
  alignRight: '<path d="M3 4h18v2H3zm8 4h10v2H11zm-8 4h18v2H3zm8 4h10v2H11z"/>',
};

export function icon(name: string, size = 20): SVGSVGElement {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('width', String(size));
  svg.setAttribute('height', String(size));
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('fill', 'currentColor');
  svg.innerHTML = ICONS[name] ?? ICONS.more!;
  return svg;
}

export function button(label: string, opts: { icon?: string; class?: string; onClick?: (e: MouseEvent) => void; title?: string; iconOnly?: boolean; disabled?: boolean; pressed?: boolean } = {}): HTMLButtonElement {
  const btn = h('button', { type: 'button', class: `dsgn-btn ${opts.class ?? ''}`, title: opts.title ?? (opts.iconOnly ? label : undefined), 'aria-label': opts.iconOnly ? label : undefined, disabled: opts.disabled ? true : undefined, 'aria-pressed': opts.pressed !== undefined ? String(opts.pressed) : undefined, onClick: opts.onClick });
  if (opts.icon) btn.appendChild(icon(opts.icon));
  if (!opts.iconOnly) btn.appendChild(h('span', null, label));
  return btn;
}

export function field(label: string, control: HTMLElement, extra?: string): HTMLElement {
  const id = control.id || `dsgn-f-${Math.random().toString(36).slice(2, 8)}`;
  control.id = id;
  return h('div', { class: `dsgn-field ${extra ?? ''}` }, h('label', { for: id }, label), control);
}

export function slider(value: number, min: number, max: number, step: number, onInput: (v: number, final: boolean) => void): HTMLElement {
  const input = h('input', { type: 'range', min, max, step, value, class: 'dsgn-range' }) as HTMLInputElement;
  const num = h('input', { type: 'number', min, max, step, value, class: 'dsgn-num' }) as HTMLInputElement;
  input.addEventListener('input', () => {
    num.value = input.value;
    onInput(parseFloat(input.value), false);
  });
  input.addEventListener('change', () => onInput(parseFloat(input.value), true));
  num.addEventListener('change', () => {
    input.value = num.value;
    onInput(parseFloat(num.value), true);
  });
  return h('div', { class: 'dsgn-slider' }, input, num);
}

type ColorFactory = (value: string, onChange: (hex: string, final: boolean) => void, swatches: string[]) => HTMLElement;
let colorFactory: ColorFactory | null = null;

/** The studio registers its colour chip and picker here; the native input stays as a fallback. */
export function setColorFactory(factory: ColorFactory): void {
  colorFactory = factory;
}

export function colorInput(value: string, onChange: (hex: string, final: boolean) => void, swatches: string[] = []): HTMLElement {
  if (colorFactory) return colorFactory(value, onChange, swatches);
  const input = h('input', { type: 'color', value: /^#[0-9a-f]{6}$/i.test(value) ? value : '#000000', class: 'dsgn-color' }) as HTMLInputElement;
  input.addEventListener('input', () => onChange(input.value, false));
  input.addEventListener('change', () => onChange(input.value, true));
  const wrap = h('div', { class: 'dsgn-colorwrap' }, input);
  for (const sw of swatches) {
    wrap.appendChild(h('button', { type: 'button', class: 'dsgn-swatch', style: { background: sw }, 'aria-label': sw, onClick: () => { input.value = sw; onChange(sw, true); } }));
  }
  return wrap;
}

export const SWATCHES = ['#000000', '#ffffff', '#ef4444', '#f97316', '#eab308', '#22c55e', '#06b6d4', '#2563eb', '#8b5cf6', '#ec4899', '#78350f', '#6b7280'];
