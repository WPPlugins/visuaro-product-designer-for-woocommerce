import { h, clear } from '../dom';
import type { Editor } from '../Editor';
import { toolOptions } from './options/ToolOptions';
import { selectionOptions } from './options/SelectionOptions';

/**
 * Contextual options bar under the app bar (Photoshop's options bar):
 * tool settings for brush, pen, shape, zoom and eyedropper, otherwise the
 * selection's transform, typography, paint, opacity, alignment and
 * arrange controls. Rebuilt only when the tool or selection changes;
 * values refresh in place during edits so scrubbing never loses focus.
 */
export class OptionsBar {
  el: HTMLElement;
  private inner: HTMLElement;
  private signature = '';
  private syncers: (() => void)[] = [];

  constructor(private e: Editor) {
    this.inner = h('div', { class: 'dsgn-options__inner' });
    this.el = h('div', { class: 'dsgn-options', role: 'toolbar', 'aria-label': e.t('options') }, this.inner);
  }

  update(): void {
    const e = this.e;
    const layers = e.store.selectedLayers();
    const tool = e.workspace.s.tool;
    const selectionTools = tool === 'select' || tool === 'text';
    const sig = [tool, selectionTools ? layers.map((l) => `${l.id}:${l.type}:${l.type === 'shape' ? l.shape : ''}:${l.locked}`).join(',') : ''].join('|');
    if (sig === this.signature) {
      this.syncers.forEach((fn) => fn());
      return;
    }
    if (this.inner.contains(document.activeElement) && sig.split('|')[1] === this.signature.split('|')[1] && sig.split('|')[0] === this.signature.split('|')[0]) {
      this.syncers.forEach((fn) => fn());
      return;
    }
    this.signature = sig;
    this.syncers = [];
    clear(this.inner);
    const build = {
      add: (...nodes: (HTMLElement | null)[]) => nodes.forEach((n) => n && this.inner.appendChild(n)),
      sep: () => this.inner.appendChild(h('span', { class: 'dsgn-vsep' })),
      sync: (fn: () => void) => this.syncers.push(fn),
    };
    if (!(selectionTools && layers.length) && toolOptions(e, build)) return;
    if (layers.length) selectionOptions(e, build);
    else toolOptions(e, build);
    const last = this.inner.lastElementChild;
    if (last?.classList.contains('dsgn-vsep')) last.remove();
  }
}
