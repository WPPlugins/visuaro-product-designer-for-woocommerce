import { h, icon } from '../dom';
import type { Editor } from '../Editor';
import type { DockPanelName } from '../../core/state/Workspace';
import { collect, extensions } from '../extensions';

export interface DockPanel {
  el: HTMLElement;
  update(): void;
}

interface Group {
  id: string;
  tabs: DockPanelName[];
}

const CORE_GROUPS: Group[] = [
  { id: 'inspect', tabs: ['properties', 'preflight'] },
  { id: 'stack', tabs: ['layers', 'history'] },
  { id: 'paint', tabs: ['color', 'navigator'] },
];

/** Simple layout: one group with the customer's fields first. */
const SIMPLE_GROUPS: Group[] = [{ id: 'inspect', tabs: ['personalise', 'properties', 'preflight'] }];

const CORE_ICONS: Record<string, string> = { personalise: 'wand', properties: 'sliders', preflight: 'check', layers: 'layers', history: 'history', color: 'palette', navigator: 'compass' };

/**
 * Right hand panel dock with three tabbed, collapsible groups and a drag
 * handle to resize. On phones the same panels open one at a time in a
 * bottom sheet.
 */
export class Dock {
  el: HTMLElement;
  private groupEls = new Map<string, { root: HTMLElement; head: HTMLElement; body: HTMLElement }>();
  private sheetHead: HTMLElement;
  private groups: Group[];
  private icons: Record<string, string> = { ...CORE_ICONS };

  constructor(private e: Editor, private panels: Partial<Record<DockPanelName, DockPanel>>) {
    this.groups = (e.simple ? SIMPLE_GROUPS : CORE_GROUPS).map((g) => ({ id: g.id, tabs: [...g.tabs] }));
    for (const tab of e.simple ? [] : collect((x) => x.dockTabs)) {
      this.groups.find((g) => g.id === tab.group)?.tabs.push(tab.name);
      this.icons[tab.name] = tab.icon;
    }
    const resizer = h('div', { class: 'dsgn-dock__resizer', role: 'separator', 'aria-orientation': 'vertical', 'aria-label': e.t('resizePanels'), tabindex: 0 });
    resizer.addEventListener('pointerdown', (ev) => {
      resizer.setPointerCapture(ev.pointerId);
      const startX = ev.clientX;
      const startW = e.workspace.s.dockWidth;
      const move = (m: PointerEvent): void => e.workspace.set({ dockWidth: Math.max(240, Math.min(520, startW + (startX - m.clientX))) });
      const up = (): void => { resizer.removeEventListener('pointermove', move); resizer.removeEventListener('pointerup', up); };
      resizer.addEventListener('pointermove', move);
      resizer.addEventListener('pointerup', up);
    });
    resizer.addEventListener('keydown', (ev) => {
      if (ev.key === 'ArrowLeft') e.workspace.set({ dockWidth: Math.min(520, e.workspace.s.dockWidth + 16) });
      if (ev.key === 'ArrowRight') e.workspace.set({ dockWidth: Math.max(240, e.workspace.s.dockWidth - 16) });
    });
    this.sheetHead = h('div', { class: 'dsgn-sheet__head dsgn-mobile-only' });
    this.el = h('aside', { class: 'dsgn-dock', 'aria-label': e.t('panels') }, resizer, this.sheetHead);
    for (const group of this.groups) {
      const head = h('div', { class: 'dsgn-dock__head', role: 'tablist' });
      const body = h('div', { class: 'dsgn-dock__body' });
      const root = h('section', { class: `dsgn-dock__group dsgn-dock__group--${group.id}` }, head, body);
      for (const name of group.tabs) {
        const panel = panels[name];
        if (panel) body.appendChild(h('div', { class: 'dsgn-dock__pane', dataset: { pane: name } }, panel.el));
      }
      this.groupEls.set(group.id, { root, head, body });
      this.el.appendChild(root);
    }
  }

  private available(name: DockPanelName): boolean {
    if (!this.panels[name]) return false;
    if (name in CORE_ICONS) return true;
    return extensions().some((x) => x.panelAvailable?.(this.e, name) === true);
  }

  private groupOf(name: DockPanelName): Group | undefined {
    return this.groups.find((g) => g.tabs.includes(name));
  }

  /** Brings a panel to the front of its group (or opens the sheet on phones). */
  activate(name: DockPanelName): void {
    const ws = this.e.workspace;
    if (this.e.isMobile()) {
      ws.set({ sheet: ws.s.sheet === name ? null : name });
      return;
    }
    const group = this.groupOf(name);
    if (!group) return;
    ws.set({ dockTabs: { ...ws.s.dockTabs, [group.id]: name }, dockCollapsed: { ...ws.s.dockCollapsed, [group.id]: false }, panelsHidden: false });
  }

  isVisible(name: DockPanelName): boolean {
    const ws = this.e.workspace.s;
    if (!this.available(name)) return false;
    if (this.e.isMobile()) return ws.sheet === name;
    const group = this.groupOf(name);
    return !!group && !ws.panelsHidden && !ws.dockCollapsed[group.id] && (ws.dockTabs[group.id] ?? group.tabs[0]) === name;
  }

  update(): void {
    const e = this.e;
    const ws = e.workspace.s;
    const mobile = e.isMobile();
    this.el.style.setProperty('--dsgn-dock-w', `${ws.dockWidth}px`);
    this.el.classList.toggle('is-sheet', mobile && !!ws.sheet);
    this.el.hidden = mobile ? !ws.sheet : ws.panelsHidden;
    if (mobile) {
      this.sheetHead.replaceChildren(
        h('div', { class: 'dsgn-sheet__tabs' }, ...this.groups.flatMap((g) => g.tabs).filter((n) => this.available(n)).map((n) => h('button', { type: 'button', class: 'dsgn-dock__tab', 'aria-selected': String(ws.sheet === n), onClick: () => e.workspace.set({ sheet: n }) }, icon(this.icons[n] ?? 'sliders', 15), h('span', null, e.t(n === 'preflight' ? 'preflight' : n))))),
        h('button', { type: 'button', class: 'dsgn-iconbtn', 'aria-label': e.t('close'), onClick: () => e.workspace.set({ sheet: null }) }, icon('close', 18)),
      );
    }
    for (const group of this.groups) {
      const parts = this.groupEls.get(group.id)!;
      const tabs = group.tabs.filter((n) => this.available(n));
      const active = mobile ? ws.sheet : ws.dockTabs[group.id] && tabs.includes(ws.dockTabs[group.id]!) ? ws.dockTabs[group.id]! : tabs[0];
      const collapsed = !mobile && !!ws.dockCollapsed[group.id];
      parts.root.hidden = mobile ? !group.tabs.includes(ws.sheet as DockPanelName) : !tabs.length;
      parts.root.classList.toggle('is-collapsed', collapsed);
      parts.head.replaceChildren(
        ...tabs.map((n) => h('button', { type: 'button', role: 'tab', class: 'dsgn-dock__tab', 'aria-selected': String(n === active), onClick: () => { if (n === active && !collapsed) e.workspace.set({ dockCollapsed: { ...ws.dockCollapsed, [group.id]: true } }); else this.activate(n); } }, h('span', null, e.t(n)), n === 'preflight' && e.preflight && e.preflight.blockers + e.preflight.warnings > 0 ? h('span', { class: 'dsgn-badge' }, String(e.preflight.blockers + e.preflight.warnings)) : null)),
        h('button', { type: 'button', class: 'dsgn-iconbtn dsgn-iconbtn--xs dsgn-dock__collapse', 'aria-label': collapsed ? e.t('expand') : e.t('collapse'), 'aria-expanded': String(!collapsed), onClick: () => e.workspace.set({ dockCollapsed: { ...ws.dockCollapsed, [group.id]: !collapsed } }) }, icon('chevronDown', 16)),
      );
      parts.body.hidden = collapsed;
      parts.body.querySelectorAll<HTMLElement>('.dsgn-dock__pane').forEach((pane) => { pane.hidden = pane.dataset.pane !== active; });
      if (!collapsed && active && (!mobile || ws.sheet === active)) this.panels[active]?.update();
    }
  }
}
