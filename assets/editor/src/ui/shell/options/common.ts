import { h, icon } from '../../dom';
import type { Editor } from '../../Editor';
import { formatKeys } from '../../commands/CommandRegistry';

export interface OptionsBuild {
  add(...nodes: (HTMLElement | null)[]): void;
  sep(): void;
  sync(fn: () => void): void;
}

export const PT_TO_MM = 25.4 / 72;

export function cmdIcon(e: Editor, id: string, iconName?: string): HTMLElement | null {
  const c = e.commands.get(id);
  if (!c) return null;
  return h('button', { type: 'button', class: 'dsgn-iconbtn', 'aria-label': c.label, 'aria-pressed': c.checked ? String(c.checked()) : undefined, 'data-tip': `${c.label}  ${formatKeys(c.keys)}`.trim(), disabled: e.commands.isEnabled(id) ? undefined : true, onClick: () => e.commands.run(id) }, icon(iconName ?? c.icon ?? 'more', 17));
}

export function labelChip(text: string, iconName?: string): HTMLElement {
  return h('span', { class: 'dsgn-opt__label' }, iconName ? icon(iconName, 15) : null, h('span', null, text));
}
