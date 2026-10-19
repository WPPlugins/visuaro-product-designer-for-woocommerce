import { h, icon } from '../dom';
import { collect } from '../extensions';
import type { Editor } from '../Editor';
import { scrubField, type ScrubEl } from '../controls/Fields';
import { formatKeys } from '../commands/CommandRegistry';
import { childrenBounds } from '../../core/geometry/Matrix';

const PT_TO_MM = 25.4 / 72;

/** Bottom status bar: zoom, document size and resolution, cursor position, selection size, tool hint and view toggles. */
export class StatusBar {
  el: HTMLElement;
  private zoom: ScrubEl;
  private doc = h('span', { class: 'dsgn-statusbar__item' });
  private cursor = h('span', { class: 'dsgn-statusbar__item dsgn-statusbar__mono' });
  private selection = h('span', { class: 'dsgn-statusbar__item dsgn-statusbar__mono' });
  private hint = h('span', { class: 'dsgn-statusbar__hint' });
  private toggles: HTMLElement;
  private meta = h('span', { class: 'dsgn-statusbar__item dsgn-statusbar__meta' });

  constructor(private e: Editor) {
    this.zoom = scrubField(100, { unit: '%', step: 5, min: 2, max: 4000, title: e.t('zoom'), label: '', icon: 'zoomIn', className: 'dsgn-scrub--zoom' }, (v) => {
      const vp = e.viewport;
      vp.zoomAt(v / 100 / vp.zoom, vp.width / 2, vp.height / 2);
      e.viewportChanged();
    });
    this.toggles = h('div', { class: 'dsgn-statusbar__toggles' });
    this.el = h('footer', { class: 'dsgn-statusbar' }, this.zoom, h('span', { class: 'dsgn-vsep' }), this.doc, this.cursor, this.selection, this.hint, this.toggles, this.meta);
  }

  private flashUntil = 0;

  /** Shows a short message in place of the tool hint for a few seconds (for example why an edit was refused). */
  flash(text: string): void {
    this.flashUntil = Date.now() + 4000;
    this.hint.textContent = text;
    this.hint.classList.add('is-flash');
    window.setTimeout(() => {
      if (Date.now() < this.flashUntil) return;
      this.hint.classList.remove('is-flash');
      this.update();
    }, 4100);
  }

  update(): void {
    const e = this.e;
    const t = e.t;
    this.zoom.setValue(Math.round(e.viewport.zoom * 100));
    const area = e.activeArea();
    this.doc.textContent = area ? `${Math.round(area.widthMm)} × ${Math.round(area.heightMm)} mm · ${area.targetDpi} dpi` : '';
    const c = e.cursorDoc;
    this.cursor.textContent = c ? `X ${(c.x * PT_TO_MM).toFixed(1)}  Y ${(c.y * PT_TO_MM).toFixed(1)}` : '';
    const b = childrenBounds(e.store.selectedLayers());
    this.selection.textContent = b ? `${t('selectionSize')} ${(b.w * PT_TO_MM).toFixed(1)} × ${(b.h * PT_TO_MM).toFixed(1)} mm` : '';
    if (Date.now() > this.flashUntil) this.hint.textContent = t(e.tool().hintKey);
    const ws = e.workspace.s;
    const toggle = (id: string, iconName: string, on: boolean): HTMLElement => {
      const cmd = e.commands.get(id);
      return h('button', { type: 'button', class: 'dsgn-iconbtn dsgn-iconbtn--xs', 'aria-pressed': String(on), 'aria-label': cmd?.label ?? id, 'data-tip': `${cmd?.label ?? ''}  ${formatKeys(cmd?.keys)}`.trim(), disabled: e.commands.isEnabled(id) ? undefined : true, onClick: () => e.commands.run(id) }, icon(iconName, 15));
    };
    this.toggles.replaceChildren(
      toggle('view.rulers', 'ruler', ws.rulers),
      toggle('view.grid', 'grid', ws.grid),
      toggle('view.snap', 'magnet', ws.snap),
      toggle('view.printGuides', 'target', ws.printGuides),
      toggle('view.mockup', 'shirt', ws.showMockup),
      ...collect((x) => x.statusToggles?.(e)).map((x) => toggle(x.command, x.icon, x.on)),
    );
    this.meta.textContent = e.renderer.backend === 'canvas2d' ? 'Canvas' : e.renderer.backend === 'webgl2' ? 'WebGL' : 'WebGPU';
  }
}
