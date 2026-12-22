import { h, icon } from '../dom';
import type { Editor } from '../Editor';
import { AppBar } from './AppBar';
import { OptionsBar } from './OptionsBar';
import { ToolPalette } from './ToolPalette';
import { DocTabs } from './DocTabs';
import { Rulers } from './Rulers';
import { StatusBar } from './StatusBar';
import { Dock } from './Dock';
import { Toolbar } from '../panels/Toolbar';
import { PropertiesPanel } from '../panels/PropertiesPanel';
import { PreflightPanel } from '../panels/PreflightPanel';
import { LayersPanel } from '../panels/LayersPanel';
import { HistoryPanel } from '../panels/HistoryPanel';
import { ColorPanel } from '../panels/ColorPanel';
import { NavigatorPanel } from '../panels/NavigatorPanel';
import { PersonalisePanel } from '../panels/PersonalisePanel';
import { createText } from '../../core/state/LayerFactory';
import { collect } from '../extensions';
import { startersAvailable } from '../library/StartersPanel';

/**
 * Studio layout: app bar, options bar, tool palette, asset library drawer,
 * document tabs, rulers and canvas, panel dock and status bar. Phones get
 * a bottom tool bar and sheets instead of the side columns.
 */
export class Studio {
  appBar: AppBar;
  options: OptionsBar;
  tools: ToolPalette;
  docTabs: DocTabs;
  rulers: Rulers;
  status: StatusBar;
  dock: Dock;
  library: Toolbar;
  stage: HTMLElement;
  private empty: HTMLElement;
  private backdrop: HTMLElement;
  private navigator: NavigatorPanel;

  constructor(private e: Editor, canvas: HTMLCanvasElement) {
    const t = e.t;
    this.appBar = new AppBar(e);
    this.options = new OptionsBar(e);
    this.tools = new ToolPalette(e);
    this.docTabs = new DocTabs(e);
    this.rulers = new Rulers(e);
    this.status = new StatusBar(e);
    this.library = new Toolbar(e);
    this.navigator = new NavigatorPanel(e);
    this.dock = new Dock(e, { ...(e.simple ? { personalise: new PersonalisePanel(e) } : {}), properties: new PropertiesPanel(e), preflight: new PreflightPanel(e), layers: new LayersPanel(e), history: new HistoryPanel(e), color: new ColorPanel(e), navigator: this.navigator, ...Object.assign({}, ...collect((x) => (x.panels ? [x.panels(e)] : []))) });
    // Only the starting points the product allows.
    const allow = e.config.config.settings;
    const start = (label: string, hint: string, iconName: string, run: () => void): HTMLElement => h('button', { type: 'button', class: 'dsgn-start__action', onClick: run }, h('span', { class: 'dsgn-start__icon' }, icon(iconName, 22)), h('strong', null, label), h('small', null, hint));
    this.empty = h('div', { class: 'dsgn-start', role: 'region', 'aria-label': t('startTitle') },
      h('div', { class: 'dsgn-start__card' },
        h('h2', null, t('startTitle')),
        h('p', null, t('startSubtitle')),
        h('div', { class: 'dsgn-start__grid' },
          ...[
            allow.allow_text !== false ? start(t('addText'), t('startTextHint'), 'text', () => this.addStarterText()) : null,
            allow.allow_uploads !== false ? start(t('placeImage'), t('startUploadHint'), 'upload', () => e.commands.run('file.place')) : null,
            startersAvailable(e) ? start(t('starters'), t('startStartersHint'), 'wand', () => e.openPanel('starters')) : null,
            allow.allow_shapes !== false ? start(t('shapes'), t('startShapesHint'), 'shapes', () => e.openPanel('shapes')) : null,
            ...collect((x) => x.startActions?.(e)).map((a) => start(a.label, a.hint, a.icon, a.run)),
          ].filter((el): el is HTMLElement => el !== null),
        ),
        allow.allow_uploads !== false ? h('p', { class: 'dsgn-start__foot' }, t('startDrop')) : null,
      ),
    );
    this.stage = h('div', { class: 'dsgn-stage' }, canvas, this.empty);
    const canvasWrap = h('div', { class: 'dsgn-canvaswrap' }, this.rulers.corner, this.rulers.top, this.rulers.left, this.stage);
    const viewport = h('main', { class: 'dsgn-viewport' }, this.docTabs.el, canvasWrap);
    this.backdrop = h('div', { class: 'dsgn-backdrop', hidden: true, onClick: () => { e.workspace.set({ sheet: null }); e.openPanel(null); } });
    const work = h('div', { class: 'dsgn-work' }, this.tools.el, this.library.panel, viewport, this.dock.el, this.backdrop);
    e.rootEl.append(this.appBar.el, this.options.el, work, this.status.el);
    if (e.bootstrap.branding) this.status.el.appendChild(h('a', { class: 'dsgn-statusbar__brand', href: 'https://propluginslab.io/', target: '_blank', rel: 'noopener' }, t('poweredBy')));
  }

  private addStarterText(): void {
    const e = this.e;
    const area = e.activeArea();
    const layer = createText(e.t('typeHere'), e.defaultFont(), area?.widthPt ?? 300);
    layer.fill = e.workspace.s.foreground;
    layer.x = ((area?.widthPt ?? 300) - layer.width) / 2;
    layer.y = ((area?.heightPt ?? 300) - layer.height) / 2;
    e.addLayer(layer, true);
    e.editText(layer.id);
  }

  update(): void {
    this.appBar.update();
    this.options.update();
    this.tools.update();
    this.docTabs.update();
    this.status.update();
    this.library.update();
    this.dock.update();
    const view = this.e.store.view();
    // The start card steps aside while the Templates panel is open; it offers the same choices.
    this.empty.hidden = !view || view.layers.length > 0 || this.e.workspace.s.tool !== 'select' || this.e.activePanel === 'starters';
    this.backdrop.hidden = !(this.e.isMobile() && (this.e.workspace.s.sheet || this.e.activePanel));
    this.e.rootEl.classList.toggle('has-library', !!this.e.activePanel);
  }

  viewportChanged(): void {
    this.status.update();
    this.options.update();
    if (this.e.isPanelVisible('navigator')) this.navigator.update();
  }
}
