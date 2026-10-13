import { newArea, syncShape, type Area, type AreaKind, type TemplateData } from './model';

export interface PanelCallbacks {
  select(index: number): void;
  changed(): void;
  save(): Promise<void>;
  togglePen(on: boolean): void;
  /** Natural size of the view photo, to compare the drawn box with the area's millimetres. */
  imageSize?(): { width: number; height: number };
}

export function el<K extends keyof HTMLElementTagNameMap>(tag: K, cls?: string, text?: string): HTMLElementTagNameMap[K] {
  const node = document.createElement(tag);
  if (cls) node.className = cls;
  if (text !== undefined) node.textContent = text;
  return node;
}

function numberField(label: string, value: number, step: number, min: number, onChange: (v: number) => void, suffix = ''): HTMLElement {
  const wrap = el('label', 'dsgn-te-field');
  wrap.append(el('span', '', label));
  const input = el('input');
  input.type = 'number';
  input.step = String(step);
  input.min = String(min);
  input.value = String(Math.round(value * 100) / 100);
  input.addEventListener('change', () => onChange(Math.max(min, parseFloat(input.value) || min)));
  wrap.appendChild(input);
  if (suffix) wrap.appendChild(el('small', '', suffix));
  return wrap;
}

const KINDS: { kind: AreaKind; label: string; hint: string }[] = [
  { kind: 'rect', label: 'Rectangle', hint: 'Classic box' },
  { kind: 'rounded', label: 'Rounded', hint: 'Rounded corners' },
  { kind: 'ellipse', label: 'Ellipse', hint: 'Oval or circle' },
  { kind: 'polygon', label: 'Polygon', hint: 'Hexagon, octagon...' },
  { kind: 'arc', label: 'Curved band', hint: 'Arched chest or mug wrap' },
  { kind: 'pen', label: 'Draw', hint: 'Click points on the photo' },
  { kind: 'svg', label: 'SVG path', hint: 'Paste path data' },
];

/** Side panel: area list, shape tools and physical settings. */
export class Panel {
  el: HTMLElement;
  private status: HTMLElement;

  constructor(private data: TemplateData, private cb: PanelCallbacks) {
    this.el = el('aside', 'dsgn-te-panel');
    this.status = el('div', 'dsgn-te-status');
  }

  render(viewId: string, active: number, pen: boolean): void {
    this.el.replaceChildren();
    const areas = this.data.areas;
    const list = el('div', 'dsgn-te-list');
    areas.forEach((a, i) => {
      if (a.viewId !== viewId) return;
      const row = el('button', `dsgn-te-item ${i === active ? 'is-active' : ''}`);
      row.type = 'button';
      row.append(el('span', 'dsgn-te-item__name', a.name), el('span', 'dsgn-te-item__meta', `${a.widthMm} x ${a.heightMm} mm, ${KINDS.find((k) => k.kind === a.params.kind)?.label ?? a.shape}`));
      row.addEventListener('click', () => this.cb.select(i));
      list.appendChild(row);
    });
    const add = el('button', 'button', '+ Add print area');
    add.type = 'button';
    add.addEventListener('click', () => {
      const count = areas.filter((a) => a.viewId === viewId).length;
      areas.push(newArea(viewId, count ? `Print area ${count + 1}` : 'Print area'));
      this.cb.select(areas.length - 1);
      this.cb.changed();
    });
    const head = el('div', 'dsgn-te-panel__head');
    head.append(el('h3', '', 'Print areas'), add);
    this.el.append(head, list);
    const area = areas[active];
    if (area && area.viewId === viewId) this.areaForm(area, active, pen);
    const actions = el('div', 'dsgn-te-actions');
    const save = el('button', 'button button-primary button-hero', 'Save print areas');
    save.type = 'button';
    save.addEventListener('click', async () => {
      save.disabled = true;
      this.status.textContent = 'Saving...';
      this.status.className = 'dsgn-te-status';
      try {
        await this.cb.save();
        this.status.textContent = 'Saved. Customers see the new areas immediately.';
        this.status.classList.add('is-ok');
      } catch (error) {
        this.status.textContent = (error as Error).message || 'Could not save.';
        this.status.classList.add('is-error');
      } finally {
        save.disabled = false;
      }
    });
    actions.append(save);
    this.el.append(actions, this.status);
  }

  private areaForm(area: Area, index: number, pen: boolean): void {
    const form = el('div', 'dsgn-te-form');
    const name = el('label', 'dsgn-te-field dsgn-te-field--full');
    name.append(el('span', '', 'Name'));
    const nameInput = el('input');
    nameInput.type = 'text';
    nameInput.value = area.name;
    nameInput.addEventListener('change', () => { area.name = nameInput.value.trim() || 'Print area'; this.cb.changed(); });
    name.appendChild(nameInput);
    form.appendChild(name);
    form.append(
      numberField('Width', area.widthMm, 0.5, 1, (v) => { const ratio = area.mockup.w / area.widthMm; area.widthMm = v; area.mockup.w = Math.min(1, ratio * v); syncShape(area); this.cb.changed(); }, 'mm'),
      numberField('Height', area.heightMm, 0.5, 1, (v) => { const ratio = area.mockup.h / area.heightMm; area.heightMm = v; area.mockup.h = Math.min(1, ratio * v); syncShape(area); this.cb.changed(); }, 'mm'),
      numberField('Bleed', area.bleedMm, 0.5, 0, (v) => { area.bleedMm = v; this.cb.changed(); }, 'mm'),
      numberField('Safe zone', area.safeMm, 0.5, 0, (v) => { area.safeMm = v; this.cb.changed(); }, 'mm'),
      numberField('Target DPI', area.targetDpi, 1, 36, (v) => { area.targetDpi = Math.round(v); this.cb.changed(); }),
      numberField('Rotation', area.mockup.rotation ?? 0, 1, -180, (v) => { area.mockup.rotation = v; this.cb.changed(); }, 'deg'),
    );
    const photo = this.cb.imageSize?.();
    if (photo && photo.width > 0 && photo.height > 0) {
      const boxRatio = (area.mockup.w * photo.width) / (area.mockup.h * photo.height);
      const mmRatio = area.widthMm / area.heightMm;
      if (Math.abs(boxRatio / mmRatio - 1) > 0.03) {
        const note = el('div', 'dsgn-te-note dsgn-te-field--full');
        note.append(el('span', '', `The box on the photo is not shaped like ${Math.round(area.widthMm)} x ${Math.round(area.heightMm)} mm, so the print area is shown centred inside it (as customers see it). `));
        const fit = el('button', 'button button-small', 'Fit box to size');
        fit.type = 'button';
        fit.addEventListener('click', () => {
          const cx = area.mockup.x + area.mockup.w / 2;
          const cy = area.mockup.y + area.mockup.h / 2;
          let w = area.mockup.w;
          let h = (w * photo.width) / (photo.height * mmRatio);
          if (h > 1) { h = 1; w = (h * photo.height * mmRatio) / photo.width; }
          area.mockup.w = w;
          area.mockup.h = h;
          area.mockup.x = Math.min(1 - w, Math.max(0, cx - w / 2));
          area.mockup.y = Math.min(1 - h, Math.max(0, cy - h / 2));
          this.cb.changed();
        });
        note.appendChild(fit);
        form.appendChild(note);
      }
    }
    const shapes = el('div', 'dsgn-te-shapes');
    for (const k of KINDS) {
      const b = el('button', `dsgn-te-shape ${area.params.kind === k.kind ? 'is-active' : ''}`);
      b.type = 'button';
      b.title = k.hint;
      b.append(shapeIcon(k.kind), el('span', '', k.label));
      b.addEventListener('click', () => {
        area.params = { kind: k.kind, radius: area.params.radius ?? Math.min(area.widthMm, area.heightMm) / 8, sides: area.params.sides ?? 6, bend: area.params.bend ?? 0.4, smooth: area.params.smooth ?? true, points: area.params.points ?? [], d: area.params.d };
        if (k.kind === 'pen' && !area.params.points?.length) { area.params.points = [[0.1, 0.2], [0.9, 0.2], [0.9, 0.8], [0.1, 0.8]]; }
        syncShape(area);
        this.cb.togglePen(k.kind === 'pen' && pen);
        this.cb.changed();
        this.cb.select(index);
      });
      shapes.appendChild(b);
    }
    const shapeWrap = el('div', 'dsgn-te-field dsgn-te-field--full');
    shapeWrap.append(el('span', '', 'Shape'), shapes);
    form.appendChild(shapeWrap);
    const p = area.params;
    if (p.kind === 'rounded') form.appendChild(numberField('Corner radius', p.radius ?? 10, 0.5, 0, (v) => { p.radius = v; syncShape(area); this.cb.changed(); }, 'mm'));
    if (p.kind === 'polygon') form.appendChild(numberField('Sides', p.sides ?? 6, 1, 3, (v) => { p.sides = Math.round(v); syncShape(area); this.cb.changed(); }));
    if (p.kind === 'arc') {
      const wrap = el('label', 'dsgn-te-field dsgn-te-field--full');
      wrap.append(el('span', '', `Curve ${Math.round((p.bend ?? 0.4) * 100)}%`));
      const range = el('input');
      range.type = 'range'; range.min = '-100'; range.max = '100'; range.value = String(Math.round((p.bend ?? 0.4) * 100));
      range.addEventListener('input', () => { p.bend = parseInt(range.value, 10) / 100; syncShape(area); this.cb.changed(); });
      wrap.appendChild(range);
      form.appendChild(wrap);
    }
    if (p.kind === 'pen') {
      const tools = el('div', 'dsgn-te-field dsgn-te-field--full');
      const toggle = el('button', `button ${pen ? 'button-primary' : ''}`, pen ? 'Finish drawing' : 'Add points');
      toggle.type = 'button';
      toggle.addEventListener('click', () => this.cb.togglePen(!pen));
      const smooth = el('label', 'dsgn-te-check');
      const cb = el('input'); cb.type = 'checkbox'; cb.checked = p.smooth !== false;
      cb.addEventListener('change', () => { p.smooth = cb.checked; syncShape(area); this.cb.changed(); });
      smooth.append(cb, document.createTextNode(' Smooth curve'));
      const clearBtn = el('button', 'button-link', 'Clear points');
      clearBtn.type = 'button';
      clearBtn.addEventListener('click', () => { p.points = []; syncShape(area); this.cb.changed(); });
      tools.append(el('span', '', `${p.points?.length ?? 0} points. Click the photo to add, drag to move, double click to finish.`), toggle, smooth, clearBtn);
      form.appendChild(tools);
    }
    if (p.kind === 'svg') {
      const wrap = el('label', 'dsgn-te-field dsgn-te-field--full');
      wrap.append(el('span', '', 'SVG path data (M, L, C, Q, Z)'));
      const ta = el('textarea');
      ta.rows = 3;
      ta.value = p.d ?? '';
      ta.addEventListener('change', () => { p.d = ta.value.trim(); syncShape(area); this.cb.changed(); });
      wrap.appendChild(ta);
      form.appendChild(wrap);
    }
    const methods = el('div', 'dsgn-te-field dsgn-te-field--full');
    methods.append(el('span', '', 'Allowed print methods (none selected = all)'));
    const box = el('div', 'dsgn-te-methods');
    for (const m of this.data.methods) {
      const l = el('label', 'dsgn-te-check');
      const c = el('input'); c.type = 'checkbox'; c.checked = area.methods.includes(m);
      c.addEventListener('change', () => { area.methods = c.checked ? [...area.methods, m] : area.methods.filter((x) => x !== m); this.cb.changed(); });
      l.append(c, document.createTextNode(' ' + m.replace('_', ' ')));
      box.appendChild(l);
    }
    methods.appendChild(box);
    form.appendChild(methods);
    const row = el('div', 'dsgn-te-row');
    const dup = el('button', 'button', 'Duplicate');
    dup.type = 'button';
    dup.addEventListener('click', () => { this.data.areas.push({ ...structuredClone(area), key: `area-${Date.now().toString(36)}`, name: `${area.name} copy` }); this.cb.select(this.data.areas.length - 1); this.cb.changed(); });
    const copyTo = el('select');
    copyTo.append(new Option('Copy to view...', ''));
    for (const v of this.data.views) if (v.id !== area.viewId) copyTo.append(new Option(v.name, v.id));
    copyTo.addEventListener('change', () => { if (!copyTo.value) return; this.data.areas.push({ ...structuredClone(area), key: `area-${Date.now().toString(36)}`, viewId: copyTo.value }); copyTo.value = ''; this.cb.changed(); });
    const remove = el('button', 'button-link-delete', 'Remove');
    remove.type = 'button';
    remove.addEventListener('click', () => { this.data.areas.splice(index, 1); this.cb.select(-1); this.cb.changed(); });
    row.append(dup, copyTo, remove);
    form.appendChild(row);
    this.el.appendChild(form);
  }
}

function shapeIcon(kind: AreaKind): SVGSVGElement {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('width', '22');
  svg.setAttribute('height', '22');
  const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  const d: Record<AreaKind, string> = {
    rect: 'M3 4h18v16H3z', rounded: 'M7 4h10a4 4 0 014 4v8a4 4 0 01-4 4H7a4 4 0 01-4-4V8a4 4 0 014-4z', ellipse: 'M12 4a9 8 0 100 16 9 8 0 000-16z', polygon: 'M12 2l9 6.5-3.5 10.5h-11L3 8.5z', arc: 'M3 6q9 8 18 0v8q-9 8-18 0z', pen: 'M4 20l4-1 10-10-3-3L5 16zM14 5l3 3', svg: 'M4 12c2-8 6-8 8 0s6 8 8 0',
  };
  path.setAttribute('d', d[kind]);
  path.setAttribute('fill', kind === 'pen' || kind === 'svg' ? 'none' : 'currentColor');
  path.setAttribute('stroke', 'currentColor');
  path.setAttribute('stroke-width', '1.5');
  svg.appendChild(path);
  return svg;
}
