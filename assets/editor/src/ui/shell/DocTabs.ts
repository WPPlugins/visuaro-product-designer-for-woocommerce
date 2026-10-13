import { h, icon } from '../dom';
import type { Editor } from '../Editor';

/** Document tabs for the print views, plus the product colour and product visibility. */
export class DocTabs {
  el: HTMLElement;
  private tabs = h('div', { class: 'dsgn-doctabs__tabs', role: 'tablist' });
  private tools = h('div', { class: 'dsgn-doctabs__tools' });

  constructor(private e: Editor) {
    this.el = h('div', { class: 'dsgn-doctabs' }, this.tabs, this.tools);
  }

  update(): void {
    const e = this.e;
    const t = e.t;
    this.tabs.replaceChildren(...e.config.config.print_areas.map((area) => {
      const count = e.store.view(area.viewId)?.layers.length ?? 0;
      const selected = e.store.activeViewId === area.viewId;
      return h('button', { type: 'button', role: 'tab', class: 'dsgn-doctab', 'aria-selected': String(selected), onClick: () => e.store.setActiveView(area.viewId) },
        h('span', { class: 'dsgn-doctab__name' }, area.name),
        count ? h('span', { class: 'dsgn-doctab__count' }, String(count)) : null,
      );
    }));
    const colorways = e.config.config.template?.colorways ?? [];
    const out: HTMLElement[] = [];
    if (colorways.length) {
      out.push(h('span', { class: 'dsgn-doctabs__label' }, t('colorway')));
      out.push(h('div', { class: 'dsgn-colorways', role: 'radiogroup', 'aria-label': t('colorway') }, ...colorways.map((c) => h('button', { type: 'button', role: 'radio', class: 'dsgn-colorways__swatch', 'aria-checked': String(e.colorway === c.hex), 'aria-label': c.name, 'data-tip': c.name, style: { background: c.hex }, onClick: () => e.setColorway(c.hex) }))));
    }
    out.push(h('button', { type: 'button', class: 'dsgn-iconbtn dsgn-iconbtn--xs', 'aria-pressed': String(e.workspace.s.showMockup), 'aria-label': t('showProduct'), 'data-tip': t('showProduct'), onClick: () => e.commands.run('view.mockup') }, icon('shirt', 15)));
    this.tools.replaceChildren(...out);
  }
}
