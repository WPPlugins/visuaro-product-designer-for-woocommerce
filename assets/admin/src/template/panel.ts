import { newArea, syncShape, type Area, type AreaKind, type TemplateData } from './model';
import { str, fmt } from '../api';
import { fmtLength, mmToUnit, unitLabel, unitStep, unitToMm } from './units';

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

const kinds = (): { kind: AreaKind; label: string; hint: string }[] => [
  { kind: 'rect', label: str('teKindRect', 'Rectangle'), hint: str('teKindRectHint', 'Classic box') },
  { kind: 'rounded', label: str('teKindRounded', 'Rounded'), hint: str('teKindRoundedHint', 'Rounded corners') },
  { kind: 'ellipse', label: str('teKindEllipse', 'Ellipse'), hint: str('teKindEllipseHint', 'Oval or circle') },
  { kind: 'polygon', label: str('teKindPolygon', 'Polygon'), hint: str('teKindPolygonHint', 'Hexagon, octagon...') },
  { kind: 'arc', label: str('teKindArc', 'Curved band'), hint: str('teKindArcHint', 'Arched chest or mug wrap') },
  { kind: 'pen', label: str('teKindPen', 'Draw'), hint: str('teKindPenHint', 'Click points on the photo') },
  { kind: 'svg', label: str('teKindSvg', 'SVG path'), hint: str('teKindSvgHint', 'Paste path data') },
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
      row.append(el('span', 'dsgn-te-item__name', a.name), el('span', 'dsgn-te-item__meta', `${fmtLength(a.widthMm)} x ${fmtLength(a.heightMm)} ${unitLabel()}, ${kinds().find((k) => k.kind === a.params.kind)?.label ?? a.shape}`));
      row.addEventListener('click', () => this.cb.select(i));
      list.appendChild(row);
    });
    const add = el('button', 'button', `+ ${str('addArea', 'Add print area')}`);
    add.type = 'button';
    add.addEventListener('click', () => {
      const count = areas.filter((a) => a.viewId === viewId).length;
      areas.push(newArea(viewId, count ? fmt('teAreaNumbered', 'Print area %d', count + 1) : str('teArea', 'Print area')));
      this.cb.select(areas.length - 1);
      this.cb.changed();
    });
    const head = el('div', 'dsgn-te-panel__head');
    head.append(el('h3', '', str('tePrintAreas', 'Print areas')), add);
    this.el.append(head, list);
    const area = areas[active];
    if (area && area.viewId === viewId) this.areaForm(area, active, pen);
    const actions = el('div', 'dsgn-te-actions');
    const save = el('button', 'button button-primary button-hero', str('teSaveAreas', 'Save print areas'));
    save.type = 'button';
    save.addEventListener('click', async () => {
      save.disabled = true;
      this.status.textContent = str('teSaving', 'Saving...');
      this.status.className = 'dsgn-te-status';
      try {
        await this.cb.save();
        this.status.textContent = str('teAreasSaved', 'Saved. Customers see the new areas immediately.');
        this.status.classList.add('is-ok');
      } catch (error) {
        this.status.textContent = (error as Error).message || str('teSaveFailed', 'Could not save.');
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
    name.append(el('span', '', str('teName', 'Name')));
    const nameInput = el('input');
    nameInput.type = 'text';
    nameInput.value = area.name;
    nameInput.addEventListener('change', () => { area.name = nameInput.value.trim() || str('teArea', 'Print area'); this.cb.changed(); });
    name.appendChild(nameInput);
    form.appendChild(name);
    form.append(
      numberField(str('teWidth', 'Width'), mmToUnit(area.widthMm), unitStep(0.5), mmToUnit(1), (u) => { const v = unitToMm(u); const ratio = area.mockup.w / area.widthMm; area.widthMm = v; area.mockup.w = Math.min(1, ratio * v); syncShape(area); this.cb.changed(); }, unitLabel()),
      numberField(str('teHeight', 'Height'), mmToUnit(area.heightMm), unitStep(0.5), mmToUnit(1), (u) => { const v = unitToMm(u); const ratio = area.mockup.h / area.heightMm; area.heightMm = v; area.mockup.h = Math.min(1, ratio * v); syncShape(area); this.cb.changed(); }, unitLabel()),
      numberField(str('teBleed', 'Bleed'), mmToUnit(area.bleedMm), unitStep(0.5), 0, (u) => { area.bleedMm = unitToMm(u); this.cb.changed(); }, unitLabel()),
      numberField(str('teSafe', 'Safe zone'), mmToUnit(area.safeMm), unitStep(0.5), 0, (u) => { area.safeMm = unitToMm(u); this.cb.changed(); }, unitLabel()),
      numberField(str('teDpi', 'Target DPI'), area.targetDpi, 1, 36, (v) => { area.targetDpi = Math.round(v); this.cb.changed(); }),
      numberField(str('teRotation', 'Rotation'), area.mockup.rotation ?? 0, 1, -180, (v) => { area.mockup.rotation = v; this.cb.changed(); }, str('teDeg', 'deg')),
    );
    const photo = this.cb.imageSize?.();
    if (photo && photo.width > 0 && photo.height > 0) {
      const boxRatio = (area.mockup.w * photo.width) / (area.mockup.h * photo.height);
      const mmRatio = area.widthMm / area.heightMm;
      if (Math.abs(boxRatio / mmRatio - 1) > 0.03) {
        const note = el('div', 'dsgn-te-note dsgn-te-field--full');
        note.append(el('span', '', `${fmt('teBoxMismatchUnit', 'The box on the photo is not shaped like %1$s x %2$s %3$s, so the print area is shown centred inside it (as customers see it).', fmtLength(area.widthMm), fmtLength(area.heightMm), unitLabel())} `));
        const fit = el('button', 'button button-small', str('teFitBox', 'Fit box to size'));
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
    for (const k of kinds()) {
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
    shapeWrap.append(el('span', '', str('teShape', 'Shape')), shapes);
    form.appendChild(shapeWrap);
    const p = area.params;
    if (p.kind === 'rounded') form.appendChild(numberField(str('teCornerRadius', 'Corner radius'), mmToUnit(p.radius ?? 10), unitStep(0.5), 0, (u) => { p.radius = unitToMm(u); syncShape(area); this.cb.changed(); }, unitLabel()));
    if (p.kind === 'polygon') form.appendChild(numberField(str('teSides', 'Sides'), p.sides ?? 6, 1, 3, (v) => { p.sides = Math.round(v); syncShape(area); this.cb.changed(); }));
    if (p.kind === 'arc') {
      const wrap = el('label', 'dsgn-te-field dsgn-te-field--full');
      wrap.append(el('span', '', `${str('teCurve', 'Curve')} ${Math.round((p.bend ?? 0.4) * 100)}%`));
      const range = el('input');
      range.type = 'range'; range.min = '-100'; range.max = '100'; range.value = String(Math.round((p.bend ?? 0.4) * 100));
      range.addEventListener('input', () => { p.bend = parseInt(range.value, 10) / 100; syncShape(area); this.cb.changed(); });
      wrap.appendChild(range);
      form.appendChild(wrap);
    }
    if (p.kind === 'pen') {
      const tools = el('div', 'dsgn-te-field dsgn-te-field--full');
      const toggle = el('button', `button ${pen ? 'button-primary' : ''}`, pen ? str('teFinishDrawing', 'Finish drawing') : str('teAddPoints', 'Add points'));
      toggle.type = 'button';
      toggle.addEventListener('click', () => this.cb.togglePen(!pen));
      const smooth = el('label', 'dsgn-te-check');
      const cb = el('input'); cb.type = 'checkbox'; cb.checked = p.smooth !== false;
      cb.addEventListener('change', () => { p.smooth = cb.checked; syncShape(area); this.cb.changed(); });
      smooth.append(cb, document.createTextNode(` ${str('teSmooth', 'Smooth curve')}`));
      const clearBtn = el('button', 'button-link', str('teClearPoints', 'Clear points'));
      clearBtn.type = 'button';
      clearBtn.addEventListener('click', () => { p.points = []; syncShape(area); this.cb.changed(); });
      tools.append(el('span', '', fmt('tePointsHint', '%d points. Click the photo to add, drag to move, double click to finish.', p.points?.length ?? 0)), toggle, smooth, clearBtn);
      form.appendChild(tools);
    }
    if (p.kind === 'svg') {
      const wrap = el('label', 'dsgn-te-field dsgn-te-field--full');
      wrap.append(el('span', '', str('teSvgPath', 'SVG path data (M, L, C, Q, Z)')));
      const ta = el('textarea');
      ta.rows = 3;
      ta.value = p.d ?? '';
      ta.addEventListener('change', () => { p.d = ta.value.trim(); syncShape(area); this.cb.changed(); });
      wrap.appendChild(ta);
      form.appendChild(wrap);
    }
    const methods = el('div', 'dsgn-te-field dsgn-te-field--full');
    methods.append(el('span', '', str('teMethods', 'Allowed print methods (none selected = all)')));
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
    const dup = el('button', 'button', str('teDuplicate', 'Duplicate'));
    dup.type = 'button';
    dup.addEventListener('click', () => { this.data.areas.push({ ...structuredClone(area), key: `area-${Date.now().toString(36)}`, name: fmt('teCopyOf', '%s copy', area.name) }); this.cb.select(this.data.areas.length - 1); this.cb.changed(); });
    const copyTo = el('select');
    copyTo.append(new Option(str('teCopyTo', 'Copy to view...'), ''));
    for (const v of this.data.views) if (v.id !== area.viewId) copyTo.append(new Option(v.name, v.id));
    copyTo.addEventListener('change', () => { if (!copyTo.value) return; this.data.areas.push({ ...structuredClone(area), key: `area-${Date.now().toString(36)}`, viewId: copyTo.value }); copyTo.value = ''; this.cb.changed(); });
    const remove = el('button', 'button-link-delete', str('remove', 'Remove'));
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
