import { h, icon } from '../dom';
import type { Editor } from '../Editor';

/** Photoshop style history: every step is listed; click one to jump back or forward to it. */
export class HistoryPanel {
  el: HTMLElement;
  private list = h('ol', { class: 'dsgn-history', role: 'listbox' });
  private signature = '';

  constructor(private e: Editor) {
    this.el = h('div', { class: 'dsgn-panel dsgn-panel--history' }, this.list);
  }

  private label(raw: string): string {
    const key = `hist${raw.replace(/[^a-z]/gi, '')}`;
    const tr = this.e.t(key);
    return tr === key ? raw : tr;
  }

  update(): void {
    if (!this.e.isPanelVisible('history')) return;
    const { done, undone } = this.e.store.historyState();
    const sig = `${done.join('|')}#${undone.join('|')}`;
    if (sig === this.signature) return;
    this.signature = sig;
    const rows: HTMLElement[] = [];
    const row = (label: string, index: number, state: 'done' | 'current' | 'undone'): HTMLElement => h('li', { role: 'option', 'aria-selected': String(state === 'current'), class: `dsgn-history__row is-${state}`, tabindex: 0, onClick: () => this.e.store.goToHistory(index), onKeydown: (ev: KeyboardEvent) => { if (ev.key === 'Enter') this.e.store.goToHistory(index); } }, icon(index === 0 ? 'folder' : 'history', 14), h('span', null, label));
    rows.push(row(this.e.t('historyOpen'), 0, done.length === 0 ? 'current' : 'done'));
    done.forEach((label, i) => rows.push(row(this.label(label), i + 1, i === done.length - 1 ? 'current' : 'done')));
    undone.forEach((label, i) => rows.push(row(this.label(label), done.length + i + 1, 'undone')));
    this.list.replaceChildren(...rows);
    this.list.querySelector('.is-current')?.scrollIntoView({ block: 'nearest' });
  }
}
