import { h, clear } from '../dom';
import type { EditorContext } from '../EditorContext';
import type { Editor } from '../Editor';
import { formatKeys } from '../commands/CommandRegistry';
import { libraryTabs } from './Toolbar';

interface Action {
  label: string;
  keys?: string;
  run: () => void;
}

/** Ctrl/Cmd+K searchable action list. Every action has a keyboard path. */
export class CommandPalette {
  el: HTMLElement;
  private input: HTMLInputElement;
  private list: HTMLElement;
  private actions: Action[] = [];
  private cursor = 0;

  constructor(private ctx: EditorContext) {
    this.input = h('input', { type: 'search', class: 'dsgn-palette__input', placeholder: ctx.t('search'), 'aria-label': ctx.t('commandPalette') }) as HTMLInputElement;
    this.list = h('div', { class: 'dsgn-palette__list', role: 'listbox' });
    this.el = h('div', { class: 'dsgn-palette', hidden: true, role: 'dialog', 'aria-modal': 'true', 'aria-label': ctx.t('commandPalette') }, h('div', { class: 'dsgn-palette__box' }, this.input, this.list));
    this.el.addEventListener('click', (e) => { if (e.target === this.el) this.hide(); });
    this.input.addEventListener('input', () => this.render());
    this.input.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { e.stopPropagation(); this.hide(); }
      if (e.key === 'ArrowDown') { e.preventDefault(); this.cursor++; this.render(); }
      if (e.key === 'ArrowUp') { e.preventDefault(); this.cursor--; this.render(); }
      if (e.key === 'Enter') { e.preventDefault(); this.filtered()[this.cursor]?.run(); this.hide(); }
    });
  }

  private buildActions(): Action[] {
    const e = this.ctx as unknown as Editor;
    const t = this.ctx.t;
    const out: Action[] = e.commands.all()
      .filter((c) => (!c.hidden || c.id.startsWith('tool.')) && e.commands.isEnabled(c.id))
      .map((c) => ({ label: c.label, keys: formatKeys(c.keys), run: () => e.commands.run(c.id) }));
    for (const tab of libraryTabs(this.ctx)) if (tab.enabled) out.push({ label: `${t('library')}: ${tab.label}`, run: () => this.ctx.openPanel(tab.name) });
    for (const a of this.ctx.config.config.print_areas) out.push({ label: `${t('views')}: ${a.name}`, run: () => this.ctx.store.setActiveView(a.viewId) });
    return out;
  }

  show(): void {
    this.actions = this.buildActions();
    this.cursor = 0;
    this.input.value = '';
    this.el.hidden = false;
    this.render();
    this.input.focus();
  }

  hide(): void {
    this.el.hidden = true;
  }

  private filtered(): Action[] {
    const q = this.input.value.trim().toLowerCase();
    return q ? this.actions.filter((a) => a.label.toLowerCase().includes(q)) : this.actions;
  }

  private render(): void {
    clear(this.list);
    const items = this.filtered();
    this.cursor = Math.max(0, Math.min(this.cursor, items.length - 1));
    items.forEach((action, i) => {
      this.list.appendChild(h('button', { type: 'button', role: 'option', class: `dsgn-palette__item ${i === this.cursor ? 'is-active' : ''}`, 'aria-selected': String(i === this.cursor), onClick: () => { action.run(); this.hide(); } }, h('span', null, action.label), action.keys ? h('kbd', null, action.keys) : null));
    });
  }
}
