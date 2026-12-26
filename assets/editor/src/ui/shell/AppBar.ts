import { h, icon, clear } from '../dom';
import type { Editor } from '../Editor';
import { MENUS } from '../commands/menus';
import { collect, first } from '../extensions';
import { formatKeys } from '../commands/CommandRegistry';
import { fmtSizeMm } from '../../core/units';

/**
 * Top application bar: brand, menu bar (a hamburger menu on small screens),
 * document title, undo and redo, collaborators, print check, price, save
 * state, share and the add to cart action.
 */
export class AppBar {
  el: HTMLElement;
  private menubar: HTMLElement;
  private title: HTMLElement;
  private right: HTMLElement;
  private openIndex = -1;

  constructor(private e: Editor) {
    const t = e.t;
    this.menubar = h('nav', { class: 'dsgn-menubar', role: 'menubar', 'aria-label': t('menu') });
    MENUS.forEach((menu, index) => {
      const btn = h('button', { type: 'button', role: 'menuitem', class: 'dsgn-menubar__item', 'aria-haspopup': 'menu', 'aria-expanded': 'false' }, t(menu.labelKey));
      btn.addEventListener('click', () => (this.openIndex === index ? e.menus.close() : this.openMenu(index)));
      btn.addEventListener('pointerenter', () => { if (this.openIndex >= 0 && this.openIndex !== index) this.openMenu(index); });
      btn.addEventListener('keydown', (ev) => { if (ev.key === 'ArrowDown') { ev.preventDefault(); this.openMenu(index); } });
      this.menubar.appendChild(btn);
    });
    const burger = h('button', { type: 'button', class: 'dsgn-iconbtn dsgn-appbar__burger', 'aria-label': t('menu'), onClick: (ev: MouseEvent) => {
      const r = (ev.currentTarget as HTMLElement).getBoundingClientRect();
      e.menus.openAt(r.left, r.bottom + 4, MENUS.map((m) => ({ labelKey: m.labelKey, items: m.items })));
    } }, icon('menu', 20));
    const brand = h('div', { class: 'dsgn-appbar__brand', title: 'Visuaro' }, h('span', { class: 'dsgn-logo', 'aria-hidden': 'true' }, 'V'));
    this.title = h('div', { class: 'dsgn-appbar__title' });
    this.right = h('div', { class: 'dsgn-appbar__right' });
    this.el = h('header', { class: 'dsgn-appbar' }, h('div', { class: 'dsgn-appbar__left' }, burger, brand, this.menubar), this.title, this.right);
  }

  private setOpen(index: number): void {
    this.openIndex = index;
    Array.from(this.menubar.children).forEach((b, i) => b.setAttribute('aria-expanded', String(i === index)));
  }

  private openMenu(index: number): void {
    const btn = this.menubar.children[index] as HTMLElement;
    const r = btn.getBoundingClientRect();
    this.e.menus.onNavigate = (dir) => this.openMenu((index + dir + MENUS.length) % MENUS.length);
    this.e.menus.openAt(r.left, r.bottom + 2, MENUS[index]!.items, () => this.setOpen(-1));
    this.setOpen(index);
  }

  update(): void {
    const e = this.e;
    const t = e.t;
    const area = e.activeArea();
    this.title.replaceChildren(h('strong', null, e.config.product.name), area ? h('small', null, `${area.name} · ${fmtSizeMm(area.widthMm, area.heightMm)}`) : '');
    clear(this.right);
    const cmdBtn = (id: string, iconName: string): HTMLElement => {
      const c = e.commands.get(id);
      return h('button', { type: 'button', class: 'dsgn-iconbtn', 'aria-label': c?.label ?? id, 'data-tip': `${c?.label ?? ''} ${formatKeys(c?.keys)}`.trim(), disabled: e.commands.isEnabled(id) ? undefined : true, onClick: () => e.commands.run(id) }, icon(iconName, 18));
    };
    this.right.append(cmdBtn('edit.undo', 'undo'), cmdBtn('edit.redo', 'redo'), h('span', { class: 'dsgn-vsep' }));
    this.right.append(...collect((x) => x.appBarStart?.(e)));
    const pf = e.preflight;
    const issues = pf ? pf.blockers + pf.warnings : 0;
    this.right.appendChild(h('button', { type: 'button', class: `dsgn-pill ${pf ? (pf.passed && !issues ? 'is-ok' : pf.blockers ? 'is-bad' : 'is-warn') : ''}`, onClick: () => e.openPanel('preflight') }, icon(pf && !pf.passed ? 'warning' : 'check', 15), h('span', { class: 'dsgn-hide-sm' }, pf && issues ? `${issues} ${issues === 1 ? t('issue') : t('issues')}` : t('printReady'))));
    const price = e.price;
    const priceEl = h('div', { class: 'dsgn-price', tabindex: 0, 'aria-live': 'polite' }, h('small', null, t('price')), h('strong', null, price ? price.formatted.unit_price : `${e.config.product.currency}${e.config.product.price.toFixed(2)}`));
    if (price && price.lines.length) {
      const lines = h('div', { class: 'dsgn-price__lines' });
      for (const line of price.formatted.lines) lines.appendChild(h('div', null, h('span', null, line.label), h('span', null, line.amount)));
      priceEl.appendChild(lines);
    }
    if (first((x) => x.showPrice?.(e)) !== false) this.right.appendChild(priceEl);
    const saveLabel = { idle: t('save'), dirty: t('unsaved'), saving: t('saving'), saved: t('saved'), error: t('error') }[e.saveState];
    this.right.appendChild(h('button', { type: 'button', class: `dsgn-pill dsgn-save dsgn-save--${e.saveState}`, 'data-tip': `${t('save')} ${formatKeys('Mod+S')}`, onClick: () => void e.save('saved') }, icon('save', 15), h('span', { class: 'dsgn-hide-sm' }, saveLabel)));
    this.right.append(...collect((x) => x.appBarEnd?.(e)));
    const primary = first((x) => x.primaryLabel?.(e)) ?? (e.bootstrap.cartKey ? t('updateCart') : t('addToCart'));
    this.right.appendChild(h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--primary dsgn-btn--sm dsgn-cart', 'aria-label': primary, onClick: () => void e.addToCart() }, icon(first((x) => x.primaryIcon?.(e)) ?? 'cart', 16), h('span', null, primary)));
    if (e.canClose()) this.right.appendChild(h('button', { type: 'button', class: 'dsgn-iconbtn', 'aria-label': t('close'), 'data-tip': t('close'), onClick: () => e.close() }, icon('close', 18)));
  }
}
