import { h, icon } from '../dom';
import type { CommandRegistry } from '../commands/CommandRegistry';
import { formatKeys } from '../commands/CommandRegistry';
import type { MenuItem } from '../commands/menus';

export interface MenuDeps {
  registry: CommandRegistry;
  t: (key: string) => string;
}

/**
 * Renders menus (menu bar dropdowns and context menus) from command ids:
 * checkmarks, shortcuts, disabled states, hover submenus and full keyboard
 * navigation with the arrow keys, Enter and Escape.
 */
export class MenuLayer {
  private stack: HTMLElement[] = [];
  private onClose: (() => void) | null = null;
  onNavigate: ((direction: 1 | -1) => void) | null = null;

  constructor(private host: HTMLElement, private deps: MenuDeps) {
    document.addEventListener('pointerdown', (e) => {
      if (this.stack.length && !this.stack.some((m) => m.contains(e.target as Node)) && !(e.target as Element).closest?.('.dsgn-menubar__item')) this.close();
    }, true);
  }

  get isOpen(): boolean {
    return this.stack.length > 0;
  }

  openAt(x: number, y: number, items: MenuItem[], onClose?: () => void): void {
    this.close();
    this.onClose = onClose ?? null;
    const menu = this.build(items, 0);
    this.place(menu, x, y);
    menu.querySelector<HTMLButtonElement>('.dsgn-menu__item:not(:disabled)')?.focus({ preventScroll: true });
  }

  close(): void {
    this.stack.forEach((m) => m.remove());
    this.stack = [];
    const cb = this.onClose;
    this.onClose = null;
    cb?.();
  }

  private closeFrom(level: number): void {
    while (this.stack.length > level) this.stack.pop()!.remove();
  }

  private place(menu: HTMLElement, x: number, y: number, flipFrom?: DOMRect): void {
    this.host.appendChild(menu);
    const r = menu.getBoundingClientRect();
    let left = x;
    let top = y;
    if (left + r.width > window.innerWidth - 6) left = flipFrom ? flipFrom.left - r.width + 4 : window.innerWidth - r.width - 6;
    if (top + r.height > window.innerHeight - 6) top = Math.max(6, window.innerHeight - r.height - 6);
    menu.style.left = `${Math.max(6, left)}px`;
    menu.style.top = `${top}px`;
  }

  private build(items: MenuItem[], level: number): HTMLElement {
    const { registry, t } = this.deps;
    const menu = h('div', { class: 'dsgn-menu', role: 'menu' });
    const cleaned = items.filter((item, i, all) => item !== '-' || (i > 0 && all[i - 1] !== '-' && i < all.length - 1));
    for (const item of cleaned) {
      if (item === '-') {
        menu.appendChild(h('div', { class: 'dsgn-menu__sep', role: 'separator' }));
        continue;
      }
      if (typeof item === 'object') {
        const btn = h('button', { type: 'button', role: 'menuitem', class: 'dsgn-menu__item', 'aria-haspopup': 'menu' }, h('span', { class: 'dsgn-menu__check' }), h('span', { class: 'dsgn-menu__label' }, t(item.labelKey)), h('span', { class: 'dsgn-menu__keys' }, icon('chevronRight', 14)));
        const openSub = (): void => {
          this.closeFrom(level + 1);
          const r = btn.getBoundingClientRect();
          const sub = this.build(item.items, level + 1);
          this.place(sub, r.right - 2, r.top - 5, r);
        };
        btn.addEventListener('pointerenter', openSub);
        btn.addEventListener('click', openSub);
        btn.addEventListener('keydown', (e) => { if (e.key === 'ArrowRight' || e.key === 'Enter') { e.preventDefault(); openSub(); this.stack[level + 1]?.querySelector<HTMLButtonElement>('.dsgn-menu__item:not(:disabled)')?.focus(); } });
        menu.appendChild(btn);
        continue;
      }
      const command = registry.get(item);
      if (!command) continue;
      const enabled = registry.isEnabled(item);
      const checked = command.checked?.();
      const btn = h('button', { type: 'button', role: checked === undefined ? 'menuitem' : 'menuitemcheckbox', 'aria-checked': checked === undefined ? undefined : String(checked), class: 'dsgn-menu__item', disabled: !enabled ? true : undefined },
        h('span', { class: 'dsgn-menu__check' }, checked ? icon('check', 14) : ''),
        h('span', { class: 'dsgn-menu__label' }, command.label),
        h('span', { class: 'dsgn-menu__keys' }, formatKeys(command.keys)),
      );
      btn.addEventListener('pointerenter', () => { this.closeFrom(level + 1); btn.focus({ preventScroll: true }); });
      btn.addEventListener('click', () => { this.close(); registry.run(item); });
      menu.appendChild(btn);
    }
    menu.addEventListener('keydown', (e) => {
      const buttons = Array.from(menu.querySelectorAll<HTMLButtonElement>(':scope > .dsgn-menu__item:not(:disabled)'));
      const i = buttons.indexOf(document.activeElement as HTMLButtonElement);
      if (e.key === 'ArrowDown') { e.preventDefault(); buttons[(i + 1) % buttons.length]?.focus(); }
      if (e.key === 'ArrowUp') { e.preventDefault(); buttons[(i - 1 + buttons.length) % buttons.length]?.focus(); }
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (level > 0) { this.closeFrom(level); this.stack[level - 1]?.querySelector<HTMLButtonElement>('.dsgn-menu__item:focus, .dsgn-menu__item')?.focus(); } else this.close(); }
      if (e.key === 'ArrowLeft') { e.preventDefault(); if (level > 0) this.closeFrom(level); else this.onNavigate?.(-1); }
      if (e.key === 'ArrowRight' && !(document.activeElement as HTMLElement)?.hasAttribute('aria-haspopup') && level === 0) { e.preventDefault(); this.onNavigate?.(1); }
      if (e.key === 'Tab') { e.preventDefault(); this.close(); }
    });
    this.stack[level] = menu;
    return menu;
  }
}
