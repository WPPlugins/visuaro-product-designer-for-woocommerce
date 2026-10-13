import { h, icon } from '../dom';
import type { Editor } from '../Editor';

const THUMB_W = 260;

/** Navigator: live thumbnail of the view with the visible area outlined; drag to pan, slider to zoom. */
export class NavigatorPanel {
  el: HTMLElement;
  private canvas: HTMLCanvasElement;
  private image: HTMLImageElement | null = null;
  private docRef: unknown = null;
  private viewRef = '';
  private timer = 0;
  private zoom: HTMLInputElement;

  constructor(private e: Editor) {
    this.canvas = h('canvas', { class: 'dsgn-nav__canvas', width: THUMB_W, height: 200, 'aria-label': e.t('navigator') });
    this.zoom = h('input', { type: 'range', class: 'dsgn-range', min: 0, max: 100, step: 1, 'aria-label': e.t('zoom') }) as HTMLInputElement;
    this.zoom.addEventListener('input', () => {
      const target = 0.05 * Math.pow(40 / 0.05, Number(this.zoom.value) / 100);
      e.viewport.zoomAt(target / e.viewport.zoom, e.viewport.width / 2, e.viewport.height / 2);
      e.viewportChanged();
    });
    this.el = h('div', { class: 'dsgn-panel dsgn-panel--nav' }, this.canvas, h('div', { class: 'dsgn-nav__zoom' }, h('button', { type: 'button', class: 'dsgn-iconbtn dsgn-iconbtn--xs', 'aria-label': e.t('zoomOut'), onClick: () => e.zoomBy(0.8) }, icon('zoomOut', 15)), this.zoom, h('button', { type: 'button', class: 'dsgn-iconbtn dsgn-iconbtn--xs', 'aria-label': e.t('zoomIn'), onClick: () => e.zoomBy(1.25) }, icon('zoomIn', 15))));
    const pan = (ev: PointerEvent): void => {
      const box = this.box();
      if (!box) return;
      const r = this.canvas.getBoundingClientRect();
      const scale = box.w / r.width;
      const dx = box.x + (ev.clientX - r.left) * scale;
      const dy = box.y + (ev.clientY - r.top) * scale;
      e.viewport.panX = e.viewport.width / 2 - dx * e.viewport.zoom;
      e.viewport.panY = e.viewport.height / 2 - dy * e.viewport.zoom;
      e.viewportChanged();
    };
    this.canvas.addEventListener('pointerdown', (ev) => {
      this.canvas.setPointerCapture(ev.pointerId);
      pan(ev);
      const move = (m: PointerEvent): void => pan(m);
      const up = (): void => { this.canvas.removeEventListener('pointermove', move); this.canvas.removeEventListener('pointerup', up); };
      this.canvas.addEventListener('pointermove', move);
      this.canvas.addEventListener('pointerup', up);
    });
  }

  private box(): { x: number; y: number; w: number; h: number } | null {
    const area = this.e.activeArea();
    if (!area) return null;
    const rect = this.e.mockup.hasMockup(area.viewId) ? this.e.mockup.imageRect(area) : null;
    return rect ?? { x: 0, y: 0, w: area.widthPt, h: area.heightPt };
  }

  update(): void {
    if (!this.e.isPanelVisible('navigator')) return;
    const doc = this.e.store.doc;
    if (doc !== this.docRef || this.viewRef !== this.e.store.activeViewId || !this.image) {
      this.docRef = doc;
      this.viewRef = this.e.store.activeViewId;
      window.clearTimeout(this.timer);
      this.timer = window.setTimeout(() => void this.e.renderer.snapshot(this.viewRef, 360, this.e.workspace.s.showMockup).then((url) => {
        if (!url) return;
        const img = new Image();
        img.onload = () => { this.image = img; this.paint(); };
        img.src = url;
      }), this.image ? 500 : 0);
    }
    this.paint();
    const z = this.e.viewport.zoom;
    this.zoom.value = String(Math.round((Math.log(z / 0.05) / Math.log(40 / 0.05)) * 100));
  }

  private paint(): void {
    const box = this.box();
    const ctx = this.canvas.getContext('2d');
    if (!box || !ctx) return;
    const height = Math.round((THUMB_W * box.h) / box.w);
    if (this.canvas.height !== height) this.canvas.height = height;
    ctx.clearRect(0, 0, THUMB_W, height);
    if (this.image) ctx.drawImage(this.image, 0, 0, THUMB_W, height);
    const { viewport } = this.e;
    const s = THUMB_W / box.w;
    const a = viewport.screenToDoc(0, 0);
    const b = viewport.screenToDoc(viewport.width, viewport.height);
    ctx.strokeStyle = getComputedStyle(this.e.rootEl).getPropertyValue('--dsgn-primary').trim() || '#2563eb';
    ctx.lineWidth = 2;
    ctx.strokeRect((a.x - box.x) * s, (a.y - box.y) * s, (b.x - a.x) * s, (b.y - a.y) * s);
  }
}
