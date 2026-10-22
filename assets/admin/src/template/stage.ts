import { fmt } from '../api';
import { areaPath, type Area } from './model';
import { fmtLength, unitLabel } from './units';

const NS = 'http://www.w3.org/2000/svg';

export interface StageCallbacks {
  onSelect(index: number): void;
  onChange(): void;
  imageFor(viewId: string): string | null;
  /** Called once the photo has loaded and its natural size is known. */
  onImage?(): void;
}

type DragMode = 'move' | 'rotate' | 'point' | 'n' | 's' | 'e' | 'w' | 'ne' | 'nw' | 'se' | 'sw';

/**
 * SVG stage: the product photo with every print area drawn in its real
 * shape, plus move, resize and rotate handles, and a pen tool for drawing
 * free form areas. Coordinates are fractions of the photo so they survive
 * any zoom level.
 */
export class Stage {
  el: HTMLElement;
  private svg: SVGSVGElement;
  private image: SVGImageElement;
  private areasLayer: SVGGElement;
  private handles: SVGGElement;
  private ruler: HTMLElement;
  private imgW = 1000;
  private imgH = 1000;
  private zoom = 1;
  pen = false;
  private areas: Area[] = [];
  private viewId = 'front';
  private active = -1;

  constructor(private cb: StageCallbacks) {
    this.svg = document.createElementNS(NS, 'svg');
    this.svg.setAttribute('class', 'dsgn-te-svg');
    this.image = document.createElementNS(NS, 'image');
    this.image.setAttribute('preserveAspectRatio', 'none');
    this.areasLayer = document.createElementNS(NS, 'g');
    this.handles = document.createElementNS(NS, 'g');
    this.svg.append(this.image, this.areasLayer, this.handles);
    this.ruler = document.createElement('div');
    this.ruler.className = 'dsgn-te-ruler';
    const scroll = document.createElement('div');
    scroll.className = 'dsgn-te-scroll';
    scroll.appendChild(this.svg);
    this.el = document.createElement('div');
    this.el.className = 'dsgn-te-stage';
    this.el.append(scroll, this.ruler);
    this.svg.addEventListener('pointerdown', this.onDown);
    this.svg.addEventListener('dblclick', () => { if (this.pen) { this.pen = false; this.render(); this.cb.onChange(); } });
  }

  setZoom(z: number): void {
    this.zoom = Math.max(0.25, Math.min(4, z));
    this.layout();
  }

  getZoom(): number {
    return this.zoom;
  }

  show(viewId: string, areas: Area[], active: number): void {
    this.viewId = viewId;
    this.areas = areas;
    this.active = active;
    const url = this.cb.imageFor(viewId);
    if (url && this.image.getAttribute('href') !== url) {
      const probe = new Image();
      probe.onload = () => { this.imgW = probe.naturalWidth || 1000; this.imgH = probe.naturalHeight || 1000; this.layout(); this.cb.onImage?.(); };
      probe.src = url;
      this.image.setAttribute('href', url);
    } else if (!url) {
      this.image.removeAttribute('href');
      this.imgW = 1000;
      this.imgH = 1250;
    }
    this.layout();
  }

  private layout(): void {
    const w = this.imgW * this.zoom * (600 / this.imgW);
    const h = this.imgH * this.zoom * (600 / this.imgW);
    this.svg.setAttribute('viewBox', `0 0 ${this.imgW} ${this.imgH}`);
    this.svg.setAttribute('width', String(Math.round(w)));
    this.svg.setAttribute('height', String(Math.round(h)));
    this.image.setAttribute('width', String(this.imgW));
    this.image.setAttribute('height', String(this.imgH));
    this.render();
  }

  /** Natural size of the current photo in pixels. */
  imageSize(): { width: number; height: number } {
    return { width: this.imgW, height: this.imgH };
  }

  /**
   * Path in image pixel space for an area: the area at its true proportions, fitted inside and centred in
   * the drawn box, exactly as the storefront editor places it.
   */
  private pathFor(a: Area, inset = 0): string {
    const boxW = a.mockup.w * this.imgW;
    const boxH = a.mockup.h * this.imgH;
    const scale = Math.min(boxW / a.widthMm, boxH / a.heightMm);
    const bw = a.widthMm * scale;
    const bh = a.heightMm * scale;
    const bx = a.mockup.x * this.imgW + (boxW - bw) / 2;
    const by = a.mockup.y * this.imgH + (boxH - bh) / 2;
    const sx = scale;
    const sy = scale;
    const d = areaPath(a.params.kind === 'rect' ? { kind: 'rect' } : a.params, a.widthMm - 2 * inset, a.heightMm - 2 * inset);
    if (!d) return `M${bx + inset * sx} ${by + inset * sy} h${bw - 2 * inset * sx} v${bh - 2 * inset * sy} h${-(bw - 2 * inset * sx)} Z`;
    return d.replace(/([MLC])([^MLCZ]+)/g, (_m, c: string, nums: string) => c + nums.trim().split(/[\s,]+/).map((v, i) => (i % 2 === 0 ? bx + inset * sx + parseFloat(v) * sx : by + inset * sy + parseFloat(v) * sy).toFixed(2)).join(' '));
  }

  render(): void {
    this.areasLayer.replaceChildren();
    this.handles.replaceChildren();
    this.areas.forEach((a, i) => {
      if (a.viewId !== this.viewId) return;
      const g = document.createElementNS(NS, 'g');
      const rot = a.mockup.rotation ?? 0;
      const cx = (a.mockup.x + a.mockup.w / 2) * this.imgW;
      const cy = (a.mockup.y + a.mockup.h / 2) * this.imgH;
      if (rot) g.setAttribute('transform', `rotate(${rot} ${cx} ${cy})`);
      const shape = document.createElementNS(NS, 'path');
      shape.setAttribute('d', this.pathFor(a));
      shape.setAttribute('class', `dsgn-te-area ${i === this.active ? 'is-active' : ''}`);
      shape.dataset.index = String(i);
      g.appendChild(shape);
      if (a.safeMm > 0) {
        const safe = document.createElementNS(NS, 'path');
        safe.setAttribute('d', this.pathFor(a, a.safeMm));
        safe.setAttribute('class', 'dsgn-te-safe');
        g.appendChild(safe);
      }
      const label = document.createElementNS(NS, 'text');
      label.setAttribute('x', String(a.mockup.x * this.imgW + 6));
      label.setAttribute('y', String(a.mockup.y * this.imgH - 8));
      label.setAttribute('class', 'dsgn-te-label');
      label.setAttribute('font-size', String(this.imgW / 42));
      label.textContent = `${a.name} ${fmtLength(a.widthMm)} x ${fmtLength(a.heightMm)} ${unitLabel()}`;
      g.appendChild(label);
      this.areasLayer.appendChild(g);
      if (i === this.active) this.drawHandles(a, g);
    });
    this.drawRuler();
  }

  private drawHandles(a: Area, g: SVGGElement): void {
    const x = a.mockup.x * this.imgW, y = a.mockup.y * this.imgH, w = a.mockup.w * this.imgW, h = a.mockup.h * this.imgH;
    const s = this.imgW / 55 / this.zoom;
    const box = document.createElementNS(NS, 'rect');
    box.setAttribute('x', String(x)); box.setAttribute('y', String(y)); box.setAttribute('width', String(w)); box.setAttribute('height', String(h));
    box.setAttribute('class', 'dsgn-te-box');
    box.dataset.mode = 'move';
    g.appendChild(box);
    const points: [DragMode, number, number][] = [['nw', x, y], ['n', x + w / 2, y], ['ne', x + w, y], ['e', x + w, y + h / 2], ['se', x + w, y + h], ['s', x + w / 2, y + h], ['sw', x, y + h], ['w', x, y + h / 2]];
    for (const [mode, px, py] of points) {
      const r = document.createElementNS(NS, 'rect');
      r.setAttribute('x', String(px - s / 2)); r.setAttribute('y', String(py - s / 2)); r.setAttribute('width', String(s)); r.setAttribute('height', String(s));
      r.setAttribute('class', `dsgn-te-handle dsgn-te-handle--${mode}`);
      r.dataset.mode = mode;
      g.appendChild(r);
    }
    const stem = document.createElementNS(NS, 'line');
    stem.setAttribute('x1', String(x + w / 2)); stem.setAttribute('y1', String(y)); stem.setAttribute('x2', String(x + w / 2)); stem.setAttribute('y2', String(y - s * 2.2));
    stem.setAttribute('class', 'dsgn-te-stem');
    const rot = document.createElementNS(NS, 'circle');
    rot.setAttribute('cx', String(x + w / 2)); rot.setAttribute('cy', String(y - s * 2.2)); rot.setAttribute('r', String(s * 0.6));
    rot.setAttribute('class', 'dsgn-te-handle dsgn-te-handle--rotate');
    rot.dataset.mode = 'rotate';
    g.append(stem, rot);
    if (a.params.kind === 'pen') {
      (a.params.points ?? []).forEach(([nx, ny], idx) => {
        const c = document.createElementNS(NS, 'circle');
        c.setAttribute('cx', String(x + nx * w)); c.setAttribute('cy', String(y + ny * h)); c.setAttribute('r', String(s * 0.45));
        c.setAttribute('class', 'dsgn-te-point');
        c.dataset.mode = 'point';
        c.dataset.point = String(idx);
        g.appendChild(c);
      });
    }
    // Handles sit in the same rotated group, but move/resize maths is done unrotated for simplicity.
    this.handles.appendChild(g.cloneNode(false));
  }

  private toImage(e: PointerEvent): { x: number; y: number } {
    const rect = this.svg.getBoundingClientRect();
    return { x: ((e.clientX - rect.left) / rect.width) * this.imgW, y: ((e.clientY - rect.top) / rect.height) * this.imgH };
  }

  private onDown = (e: PointerEvent): void => {
    const target = e.target as SVGElement;
    const p = this.toImage(e);
    if (this.pen && this.active >= 0) {
      const a = this.areas[this.active]!;
      const nx = (p.x / this.imgW - a.mockup.x) / a.mockup.w;
      const ny = (p.y / this.imgH - a.mockup.y) / a.mockup.h;
      a.params.points = [...(a.params.points ?? []), [Math.max(0, Math.min(1, nx)), Math.max(0, Math.min(1, ny))]];
      this.cb.onChange();
      this.render();
      return;
    }
    const mode = target.dataset.mode as DragMode | undefined;
    const idx = target.dataset.index;
    if (idx !== undefined && !mode) {
      this.cb.onSelect(Number(idx));
      this.startDrag(e, Number(idx), 'move', 0);
      return;
    }
    if (mode && this.active >= 0) {
      e.preventDefault();
      this.startDrag(e, this.active, mode, Number(target.dataset.point ?? 0));
      return;
    }
    if (target === this.svg || target === this.image) this.cb.onSelect(-1);
  };

  private startDrag(e: PointerEvent, index: number, mode: DragMode, point: number): void {
    e.preventDefault();
    const a = this.areas[index]!;
    const start = this.toImage(e);
    const m0 = { ...a.mockup };
    const pts0 = a.params.points ? a.params.points.map((pt) => [...pt] as [number, number]) : [];
    const ratio = a.widthMm / a.heightMm;
    const cx = (m0.x + m0.w / 2) * this.imgW;
    const cy = (m0.y + m0.h / 2) * this.imgH;
    const move = (ev: PointerEvent): void => {
      const p = this.toImage(ev);
      const dx = (p.x - start.x) / this.imgW;
      const dy = (p.y - start.y) / this.imgH;
      if (mode === 'move') {
        a.mockup.x = Math.max(-0.5, Math.min(1.5 - m0.w, m0.x + dx));
        a.mockup.y = Math.max(-0.5, Math.min(1.5 - m0.h, m0.y + dy));
      } else if (mode === 'rotate') {
        a.mockup.rotation = Math.round((Math.atan2(p.y - cy, p.x - cx) * 180) / Math.PI + 90);
        if (ev.shiftKey) a.mockup.rotation = Math.round(a.mockup.rotation / 15) * 15;
      } else if (mode === 'point') {
        const pt = a.params.points?.[point];
        if (pt) {
          pt[0] = Math.max(0, Math.min(1, pts0[point]![0] + dx / m0.w));
          pt[1] = Math.max(0, Math.min(1, pts0[point]![1] + dy / m0.h));
        }
      } else {
        let { x, y, w, h } = m0;
        if (mode.includes('e')) w = Math.max(0.02, m0.w + dx);
        if (mode.includes('s')) h = Math.max(0.02, m0.h + dy);
        if (mode.includes('w')) { w = Math.max(0.02, m0.w - dx); x = m0.x + m0.w - w; }
        if (mode.includes('n')) { h = Math.max(0.02, m0.h - dy); y = m0.y + m0.h - h; }
        if (!ev.shiftKey) {
          // Keep the drawn box at the physical aspect ratio unless Shift is held (then the mm size follows).
          const aspect = this.imgH / this.imgW;
          if (mode === 'n' || mode === 's') w = h / aspect * ratio; else h = (w * aspect) / ratio;
          if (mode.includes('w')) x = m0.x + m0.w - w;
          if (mode.includes('n')) y = m0.y + m0.h - h;
        } else {
          a.heightMm = Math.round((a.widthMm * (h * this.imgH)) / (w * this.imgW) * 10) / 10;
        }
        a.mockup = { ...a.mockup, x, y, w, h };
      }
      this.render();
      this.cb.onChange();
    };
    const up = (): void => {
      window.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', up);
    };
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', up);
  }

  private drawRuler(): void {
    const a = this.areas[this.active];
    if (!a || a.viewId !== this.viewId) { this.ruler.textContent = ''; return; }
    const pxPerMm = (a.mockup.w * this.imgW * (600 * this.zoom / this.imgW)) / a.widthMm;
    this.ruler.textContent = fmt('teRuler', '1 cm = %1$s px on screen. Area %2$s x %3$s mm at %4$s dpi = %5$s x %6$s px', (pxPerMm * 10).toFixed(1), a.widthMm, a.heightMm, a.targetDpi, Math.round((a.widthMm / 25.4) * a.targetDpi), Math.round((a.heightMm / 25.4) * a.targetDpi));
  }
}
