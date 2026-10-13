import { h } from '../dom';
import type { Editor } from '../Editor';
import { childrenBounds } from '../../core/geometry/Matrix';

const MM_TO_PT = 72 / 25.4;
const STEPS = [0.5, 1, 2, 5, 10, 20, 50, 100, 200, 500, 1000];

/**
 * Millimetre rulers along the top and left of the canvas, measured from
 * the print area's corner, with cursor and selection markers. Drag from a
 * ruler to create a guide; drag a guide back onto a ruler to delete it.
 */
export class Rulers {
  top: HTMLCanvasElement;
  left: HTMLCanvasElement;
  corner: HTMLElement;
  private preview: { axis: 'x' | 'y'; pos: number } | null = null;

  constructor(private e: Editor) {
    this.top = h('canvas', { class: 'dsgn-ruler dsgn-ruler--top', 'aria-hidden': 'true' });
    this.left = h('canvas', { class: 'dsgn-ruler dsgn-ruler--left', 'aria-hidden': 'true' });
    this.corner = h('button', { type: 'button', class: 'dsgn-ruler__corner', 'aria-label': e.t('clearGuides'), 'data-tip': e.t('clearGuides'), onClick: () => e.commands.run('view.clearGuides') });
    this.bindGuideDrag(this.top, 'y');
    this.bindGuideDrag(this.left, 'x');
  }

  private bindGuideDrag(ruler: HTMLCanvasElement, axis: 'x' | 'y'): void {
    ruler.addEventListener('pointerdown', (ev) => {
      if (this.e.workspace.s.guidesLocked) return;
      ruler.setPointerCapture(ev.pointerId);
      const move = (m: PointerEvent): void => {
        const r = this.e.canvas.getBoundingClientRect();
        const doc = this.e.viewport.screenToDoc(m.clientX - r.left, m.clientY - r.top);
        this.preview = { axis, pos: axis === 'x' ? doc.x : doc.y };
        this.e.renderer.invalidate();
      };
      const up = (m: PointerEvent): void => {
        ruler.removeEventListener('pointermove', move);
        ruler.removeEventListener('pointerup', up);
        const r = this.e.canvas.getBoundingClientRect();
        const inside = m.clientX > r.left && m.clientX < r.right && m.clientY > r.top && m.clientY < r.bottom;
        if (this.preview && inside) {
          const viewId = this.e.store.activeViewId;
          this.e.workspace.set({ userGuides: true });
          this.e.workspace.setGuides(viewId, [...this.e.workspace.guidesFor(viewId), { axis: this.preview.axis, pos: Math.round(this.preview.pos * 100) / 100 }]);
        }
        this.preview = null;
        this.e.renderer.invalidate();
      };
      ruler.addEventListener('pointermove', move);
      ruler.addEventListener('pointerup', up);
    });
  }

  /** Guides in screen space over the canvas (called from the renderer overlay). */
  paintGuides(ctx: CanvasRenderingContext2D): void {
    const { workspace, viewport, store } = this.e;
    const guides = workspace.s.userGuides ? workspace.guidesFor(store.activeViewId) : [];
    const all = this.preview ? [...guides, this.preview] : guides;
    if (!all.length) return;
    ctx.save();
    ctx.lineWidth = 1;
    for (const g of all) {
      ctx.strokeStyle = g === this.preview ? 'rgba(0,194,255,.9)' : workspace.s.guidesLocked ? 'rgba(0,194,255,.45)' : 'rgba(0,194,255,.85)';
      const s = viewport.docToScreen(g.pos, g.pos);
      ctx.beginPath();
      if (g.axis === 'x') { ctx.moveTo(Math.round(s.x) + 0.5, 0); ctx.lineTo(Math.round(s.x) + 0.5, viewport.height); } else { ctx.moveTo(0, Math.round(s.y) + 0.5); ctx.lineTo(viewport.width, Math.round(s.y) + 0.5); }
      ctx.stroke();
    }
    ctx.restore();
  }

  draw(): void {
    if (!this.e.workspace.s.rulers || this.e.isMobile()) return;
    const style = getComputedStyle(this.e.rootEl);
    const colors = { bg: style.getPropertyValue('--dsgn-ruler-bg').trim() || '#2a2b2f', ink: style.getPropertyValue('--dsgn-ruler-ink').trim() || '#9a9ba3', mark: style.getPropertyValue('--dsgn-primary').trim() || '#2563eb' };
    this.paint(this.top, 'x', colors);
    this.paint(this.left, 'y', colors);
  }

  private paint(canvas: HTMLCanvasElement, axis: 'x' | 'y', colors: { bg: string; ink: string; mark: string }): void {
    const rect = canvas.getBoundingClientRect();
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const w = Math.max(1, Math.round(rect.width * dpr));
    const hgt = Math.max(1, Math.round(rect.height * dpr));
    if (canvas.width !== w || canvas.height !== hgt) { canvas.width = w; canvas.height = hgt; }
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    const { viewport } = this.e;
    const length = axis === 'x' ? rect.width : rect.height;
    const thick = axis === 'x' ? rect.height : rect.width;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.fillStyle = colors.bg;
    ctx.fillRect(0, 0, rect.width, rect.height);
    const pxPerMm = viewport.zoom * MM_TO_PT;
    const major = STEPS.find((s) => s * pxPerMm >= 60) ?? 1000;
    const minor = major / (major >= 10 && String(major).startsWith('5') ? 5 : 10);
    const origin = axis === 'x' ? viewport.panX : viewport.panY;
    const b = childrenBounds(this.e.store.selectedLayers());
    if (b) {
      const s0 = origin + (axis === 'x' ? b.x : b.y) * viewport.zoom;
      const s1 = s0 + (axis === 'x' ? b.w : b.h) * viewport.zoom;
      ctx.fillStyle = `${colors.mark}33`;
      if (axis === 'x') ctx.fillRect(s0, 0, s1 - s0, thick); else ctx.fillRect(0, s0, thick, s1 - s0);
    }
    ctx.strokeStyle = colors.ink;
    ctx.fillStyle = colors.ink;
    ctx.lineWidth = 1;
    ctx.font = '9px Inter, system-ui, sans-serif';
    const startMm = Math.floor(-origin / pxPerMm / minor) * minor;
    const endMm = (length - origin) / pxPerMm;
    ctx.beginPath();
    for (let mm = startMm; mm <= endMm; mm += minor) {
      const p = Math.round(origin + mm * pxPerMm) + 0.5;
      const isMajor = Math.abs(mm / major - Math.round(mm / major)) < 1e-6;
      const len = isMajor ? thick : Math.abs(mm / (major / 2) - Math.round(mm / (major / 2))) < 1e-6 ? thick * 0.45 : thick * 0.25;
      if (axis === 'x') { ctx.moveTo(p, thick); ctx.lineTo(p, thick - len); } else { ctx.moveTo(thick, p); ctx.lineTo(thick - len, p); }
      if (isMajor) {
        const label = String(Math.round(mm * 10) / 10);
        if (axis === 'x') ctx.fillText(label, p + 3, 9);
        else { ctx.save(); ctx.translate(9, p + 3); ctx.rotate(-Math.PI / 2); ctx.textAlign = 'right'; ctx.fillText(label, 0, 0); ctx.restore(); }
      }
    }
    ctx.stroke();
    const c = this.e.cursorDoc;
    if (c) {
      const p = Math.round(origin + (axis === 'x' ? c.x : c.y) * viewport.zoom) + 0.5;
      ctx.strokeStyle = colors.mark;
      ctx.beginPath();
      if (axis === 'x') { ctx.moveTo(p, 0); ctx.lineTo(p, thick); } else { ctx.moveTo(0, p); ctx.lineTo(thick, p); }
      ctx.stroke();
    }
  }
}
