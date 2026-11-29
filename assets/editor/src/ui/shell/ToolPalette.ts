import { h, icon } from '../dom';
import type { Editor } from '../Editor';
import type { ToolId } from '../../core/state/Workspace';
import type { ShapeKind } from '../../types/document';
import { formatKeys } from '../commands/CommandRegistry';
import { openPopover } from '../controls/Popover';
import { colorPicker } from '../controls/ColorPicker';
import { shapePath } from '../../engine/vector/ShapeFactory';
import { libraryTabs } from '../panels/Toolbar';
import { documentColors } from '../EditorSetup';
import { toolAllowed } from '../ProductRules';

const TOOL_GROUPS: ToolId[][] = [['select', 'hand', 'zoom'], ['text', 'shape', 'pen', 'brush'], ['eyedropper']];
const TOOL_ICON: Record<ToolId, string> = { select: 'cursor', hand: 'hand', zoom: 'zoomIn', text: 'text', shape: 'shapes', pen: 'pen', brush: 'brush', eyedropper: 'eyedropper' };
export const SHAPE_KINDS: ShapeKind[] = ['rect', 'ellipse', 'triangle', 'polygon', 'star', 'heart', 'arrow', 'line'];

export function shapeIcon(kind: ShapeKind, size = 18): SVGSVGElement {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('width', String(size));
  svg.setAttribute('height', String(size));
  const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  path.setAttribute('d', shapePath({ shape: kind, width: 18, height: kind === 'line' ? 3 : 18, cornerRadius: 0, sides: 6, innerRadius: 0.45 }));
  path.setAttribute('transform', `translate(3 ${kind === 'line' ? 10.5 : 3})`);
  path.setAttribute('fill', kind === 'line' ? 'none' : 'currentColor');
  path.setAttribute('stroke', 'currentColor');
  path.setAttribute('stroke-width', kind === 'line' ? '2' : '0');
  svg.appendChild(path);
  return svg;
}

/**
 * Vertical tool palette (a horizontal bottom bar on phones): tools with
 * shortcut tooltips, the shape flyout, asset library launchers and the
 * foreground and background colour chips.
 */
export class ToolPalette {
  el: HTMLElement;
  private toolButtons = new Map<ToolId, HTMLButtonElement>();
  private libButtons = new Map<string, HTMLButtonElement>();
  private sheetButtons = new Map<string, HTMLButtonElement>();
  private fg: HTMLButtonElement;
  private bg: HTMLButtonElement;
  private shapeGlyph: HTMLElement;

  constructor(private e: Editor) {
    const t = e.t;
    this.el = h('nav', { class: 'dsgn-tools', 'aria-label': t('tools') });
    this.shapeGlyph = h('span', { class: 'dsgn-tools__glyph' });
    for (const group of TOOL_GROUPS) {
      const wrap = h('div', { class: 'dsgn-tools__group' });
      for (const id of group) {
        if (!toolAllowed(id, e.config.config.settings)) continue;
        const command = e.commands.get(`tool.${id}`);
        const btn = h('button', { type: 'button', class: 'dsgn-tool', 'aria-label': command?.label ?? id, 'aria-pressed': 'false', 'data-tip': `${command?.label ?? id}  ${formatKeys(command?.keys)}`, onClick: () => {
          if (id === 'shape' && e.workspace.s.tool === 'shape') this.shapeFlyout(btn);
          else e.setTool(id);
        } }, id === 'shape' ? this.shapeGlyph : icon(TOOL_ICON[id], 20));
        if (id === 'shape') {
          btn.classList.add('has-flyout');
          btn.addEventListener('contextmenu', (ev) => { ev.preventDefault(); this.shapeFlyout(btn); });
          let timer = 0;
          btn.addEventListener('pointerdown', () => { timer = window.setTimeout(() => this.shapeFlyout(btn), 450); });
          btn.addEventListener('pointerup', () => window.clearTimeout(timer));
          btn.addEventListener('pointerleave', () => window.clearTimeout(timer));
        }
        this.toolButtons.set(id, btn);
        wrap.appendChild(btn);
      }
      this.el.appendChild(wrap);
    }
    const lib = h('div', { class: 'dsgn-tools__group dsgn-tools__group--lib' });
    for (const tab of libraryTabs(e)) {
      if (!tab.enabled) continue;
      const btn = h('button', { type: 'button', class: 'dsgn-tool dsgn-tool--lib', 'aria-label': tab.label, 'aria-pressed': 'false', 'data-tip': tab.label, onClick: () => e.openPanel(e.activePanel === tab.name ? null : tab.name) }, icon(tab.icon, 20), h('span', { class: 'dsgn-tool__label' }, tab.label));
      this.libButtons.set(tab.name, btn);
      lib.appendChild(btn);
    }
    this.el.appendChild(lib);
    const sheets = h('div', { class: 'dsgn-tools__group dsgn-mobile-only' });
    const sheetList: [string, string, string][] = e.simple ? [['personalise', 'wand', t('personalise')], ['properties', 'sliders', t('properties')]] : [['layers', 'layers', t('layers')], ['properties', 'sliders', t('properties')], ['color', 'palette', t('color')]];
    for (const [name, iconName, label] of sheetList) {
      const btn = h('button', { type: 'button', class: 'dsgn-tool dsgn-tool--lib', 'aria-label': label, 'aria-pressed': 'false', onClick: () => e.openPanel(name) }, icon(iconName, 20), h('span', { class: 'dsgn-tool__label' }, label));
      this.sheetButtons.set(name, btn);
      sheets.appendChild(btn);
    }
    this.el.appendChild(sheets);
    this.fg = h('button', { type: 'button', class: 'dsgn-colors__fg', 'aria-label': t('foreground'), 'data-tip': t('foreground'), onClick: () => this.pick('foreground', this.fg) });
    this.bg = h('button', { type: 'button', class: 'dsgn-colors__bg', 'aria-label': t('backgroundColor'), 'data-tip': t('backgroundColor'), onClick: () => this.pick('background', this.bg) });
    const colors = h('div', { class: 'dsgn-colors' }, this.bg, this.fg,
      h('button', { type: 'button', class: 'dsgn-colors__swap', 'aria-label': t('swapColors'), 'data-tip': `${t('swapColors')}  X`, onClick: () => e.workspace.swapColors() }, icon('swap', 12)),
      h('button', { type: 'button', class: 'dsgn-colors__reset', 'aria-label': t('defaultColors'), 'data-tip': `${t('defaultColors')}  D`, onClick: () => e.commands.run('color.reset') }),
    );
    this.el.appendChild(colors);
  }

  private pick(key: 'foreground' | 'background', anchor: HTMLElement): void {
    const ws = this.e.workspace;
    const picker = colorPicker(ws.s[key], (hex, final) => { ws.set({ [key]: hex }); if (final) ws.pushRecentColor(hex); }, [
      { title: this.e.t('documentColors'), colors: documentColors(this.e.store.doc) },
      { title: this.e.t('recentColors'), colors: ws.s.recentColors },
    ]);
    openPopover(anchor, picker, { placement: 'right-start', className: 'dsgn-popover--color', label: this.e.t(key === 'foreground' ? 'foreground' : 'backgroundColor') });
  }

  private shapeFlyout(anchor: HTMLElement): void {
    const grid = h('div', { class: 'dsgn-flyout' });
    let close = (): void => undefined;
    for (const kind of SHAPE_KINDS) {
      grid.appendChild(h('button', { type: 'button', class: 'dsgn-flyout__item', 'aria-pressed': String(this.e.workspace.s.shapeKind === kind), onClick: () => { this.e.workspace.set({ shapeKind: kind }); this.e.setTool('shape'); close(); } }, shapeIcon(kind, 20), h('span', null, this.e.t(`shape_${kind}`))));
    }
    close = openPopover(anchor, grid, { placement: 'right-start', label: this.e.t('toolShape') });
  }

  update(): void {
    const ws = this.e.workspace.s;
    this.toolButtons.forEach((btn, id) => btn.setAttribute('aria-pressed', String(ws.tool === id)));
    this.libButtons.forEach((btn, name) => btn.setAttribute('aria-pressed', String(this.e.activePanel === name)));
    this.sheetButtons.forEach((btn, name) => btn.setAttribute('aria-pressed', String(ws.sheet === name)));
    this.shapeGlyph.replaceChildren(shapeIcon(ws.shapeKind, 20));
    this.fg.style.background = ws.foreground;
    this.bg.style.background = ws.background;
  }
}
