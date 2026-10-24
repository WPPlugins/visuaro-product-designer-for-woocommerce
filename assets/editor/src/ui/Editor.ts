import type { Bootstrap, ConfigResponse, PrintAreaDto, AssetDto, PreflightReportDto, PriceQuote, PreflightFinding, SavedDesign } from '../types/config';
import type { Layer } from '../types/document';
import { DocumentStore } from '../core/state/DocumentStore';
import { Viewport } from '../core/render/Viewport';
import type { Renderer } from '../core/render/Renderer';
import { PointerRouter, type RouterHost } from '../core/input/PointerRouter';
import { ImageCache } from '../engine/image/ImageCache';
import { MockupCompositor } from '../engine/mockup/MockupCompositor';
import { ApiClient } from '../api/ApiClient';
import { EventBus } from '../events/EventBus';
import { UpdateDocumentCommand } from '../core/history/Command';
import { makeTranslator } from '../i18n/t';
import { h, clear, setColorFactory } from './dom';
import type { EditorContext, PanelName, AlignKind } from './EditorContext';
import { LIBRARY_PANELS } from './EditorContext';
import { CommandPalette } from './panels/CommandPalette';
import { ContextMenu } from './ContextMenu';
import { LayerActions } from './LayerActions';
import { EditorPersistence } from './EditorPersistence';
import { blankDocument, migrateDocument, loadFonts } from './EditorSetup';
import { openInlineTextEditor } from './InlineTextEditor';
import { Workspace, type ToolId, type DockPanelName, type WorkspaceState } from '../core/state/Workspace';
import { CommandRegistry } from './commands/CommandRegistry';
import { studioCommands } from './commands/definitions';
import { StudioActions } from './StudioActions';
import { Dialogs } from './dialogs/Dialogs';
import { MenuLayer } from './shell/MenuLayer';
import { Studio } from './shell/Studio';
import { bindStudioKeys } from './EditorInput';
import { extensions, collect, first, applyMenuItems } from './extensions';
import { mountRendering, handleStoreChange } from './EditorBoot';
import { studioColorFactory } from './controls/ColorField';
import type { Tool } from '../core/tools/Tool';
import { SelectTool } from '../core/tools/SelectTool';
import { HandTool, ZoomTool, EyedropperTool } from '../core/tools/NavigationTools';
import { TextTool, ShapeTool } from '../core/tools/CreateTools';
import { PenTool, BrushTool } from '../core/tools/DrawTools';
import { toolAllowed, productPalette, productFonts } from './ProductRules';
import { checkChange, setAuthoring, isAuthoring, type ConstraintIssue } from '../core/state/LayerConstraints';
import { gridMm, setUnit } from '../core/units';
import { setLayerLabels } from '../core/state/LayerFactory';
import { startersAvailable } from './library/StartersPanel';

export interface EditorOptions {
  root: HTMLElement;
  bootstrap: Bootstrap;
  variationId?: number;
  onAddToCart?: (design: SavedDesign) => void;
  onClose?: () => void;
}

/**
 * Visuaro Studio. Owns the document, workspace, tools, commands and the
 * renderer, and implements the contexts the panels and tools talk to.
 */
export class Editor implements EditorContext, RouterHost {
  bootstrap: Bootstrap;
  config!: ConfigResponse;
  store!: DocumentStore;
  viewport = new Viewport();
  renderer!: Renderer;
  images = new ImageCache();
  api: ApiClient;
  bus = new EventBus();
  assets = new Map<string, AssetDto>();
  preflight: PreflightReportDto | null = null;
  price: PriceQuote | null = null;
  saveState: EditorContext['saveState'] = 'idle';
  colorway: string | null = null;
  activePanel: PanelName = null;
  t: (key: string) => string;
  workspace!: Workspace;
  commands = new CommandRegistry();
  studio = new StudioActions(this);
  dialogs = new Dialogs(this);
  menus!: MenuLayer;
  cursorDoc: { x: number; y: number } | null = null;
  canvas!: HTMLCanvasElement;
  mockup!: MockupCompositor;
  actions = new LayerActions(this);
  persist: EditorPersistence;
  variationId: number;
  areas = new Map<string, PrintAreaDto>();
  textEditor: HTMLTextAreaElement | null = null;
  interacted = false;

  private root: HTMLElement;
  router!: PointerRouter;
  shell!: Studio;
  private palette!: CommandPalette;
  menu!: ContextMenu;
  private live!: HTMLElement;
  private tools!: Record<ToolId, Tool>;
  private unbindKeys: (() => void) | null = null;
  resizeObserver: ResizeObserver | null = null;
  private cursorFrame = 0;
  private mobileQuery = window.matchMedia('(max-width: 900px)');

  constructor(private options: EditorOptions) {
    this.root = options.root;
    this.bootstrap = options.bootstrap;
    this.variationId = options.variationId ?? 0;
    this.api = new ApiClient(options.bootstrap);
    this.api.setHeaders(Object.assign({}, ...collect((x) => (x.headers ? [x.headers(this)] : []))));
    this.persist = new EditorPersistence(this, (design) => options.onAddToCart?.(design));
    this.t = makeTranslator(options.bootstrap.i18n);
    setUnit(options.bootstrap.unit, { mm: this.t('unitMm'), cm: this.t('unitCm'), in: this.t('unitIn') });
    setLayerLabels((key, fallback) => { const v = this.t(key); return v && v !== key ? v : fallback; });
  }

  get rootEl(): HTMLElement {
    return this.root;
  }

  async boot(): Promise<void> {
    this.root.classList.add('dsgn-editor', 'dsgn-studio');
    this.root.style.setProperty('--dsgn-primary', this.bootstrap.primary);
    if (this.bootstrap.rtl) this.root.dir = 'rtl';
    this.workspace = new Workspace(this.bootstrap.theme === 'light' ? 'light' : this.bootstrap.theme === 'auto' ? 'auto' : 'dark', `p${this.bootstrap.productId}`);
    this.applyTheme();
    this.root.appendChild(h('div', { class: 'dsgn-loading' }, h('div', { class: 'dsgn-spinner' }), this.t('loading')));
    this.config = await this.api.config(this.bootstrap.productId, this.variationId);
    this.api.setEditorNonce(this.config.nonce, this.config.settings.image_formats);
    this.restrictFonts();
    for (const area of this.config.config.print_areas) this.areas.set(area.viewId, area);
    for (const asset of this.config.clipart) this.assets.set(asset.id, asset);
    loadFonts(this.config, () => this.renderer?.invalidate());
    let doc = blankDocument(this.config, this.bootstrap.productId, this.variationId);
    if (this.bootstrap.designUuid) {
      try {
        const saved = await (first((x) => x.loadDesign?.(this)) ?? this.api.getDesign(this.bootstrap.designUuid));
        if (saved.document) {
          for (const asset of saved.assets ?? []) this.assets.set(asset.id, asset);
          doc = migrateDocument(this.config, saved.document);
          this.persist.designUuid = saved.id;
          this.persist.designHash = saved.hash;
        }
      } catch {
        /* start fresh */
      }
    }
    this.store = new DocumentStore(doc);
    this.store.guard = (before, after) => checkChange(before, after, { palette: this.colorPalette(), fonts: productFonts(this.config.config.settings) });
    this.store.onRefused = (reason) => this.refused(reason as ConstraintIssue);
    this.mockup = new MockupCompositor(this.config.config.template, this.images);
    this.colorway = doc.colorway || (this.config.config.template?.colorways?.[0]?.hex ?? null);
    this.mockup.setColorway(this.colorway);
    for (const x of extensions()) await x.setup?.(this);
    let imageTimer = 0;
    this.images.onChange(() => { window.clearTimeout(imageTimer); imageTimer = window.setTimeout(() => { this.persist.runPreflightLocal(); this.refreshUi(); }, 120); });
    setColorFactory(studioColorFactory(this));
    this.tools = { select: new SelectTool(this), hand: new HandTool(this), zoom: new ZoomTool(this), text: new TextTool(this), shape: new ShapeTool(this), pen: new PenTool(this), brush: new BrushTool(this), eyedropper: new EyedropperTool(this) };
    this.commands.register(...studioCommands(this), ...collect((x) => x.commands?.(this)));
    applyMenuItems();
    clear(this.root);
    this.canvas = h('canvas', { class: 'dsgn-canvas', tabindex: 0, role: 'img', 'aria-label': this.t('canvasLabel') });
    this.live = h('div', { class: 'dsgn-sr-only', 'aria-live': 'polite' });
    this.menus = new MenuLayer(this.root, { registry: this.commands, t: this.t });
    this.shell = new Studio(this, this.canvas);
    this.palette = new CommandPalette(this);
    this.menu = new ContextMenu(this);
    this.root.append(this.palette.el, this.live);
    await mountRendering(this);
    this.applyWorkspace([]);
    this.workspace.subscribe((keys) => this.applyWorkspace(keys));
    this.store.subscribe((change) => handleStoreChange(this, change.type));
    this.mobileQuery.addEventListener('change', this.onMediaChange);
    this.unbindKeys = bindStudioKeys(this);
    this.refreshUi();
    this.persist.runPreflightLocal();
    this.persist.scheduleQuote(0);
    if (this.bootstrap.designUuid && this.persist.designUuid) this.bus.emit('design:loaded', { id: this.persist.designUuid });
    // Settings, General, Designer opens with: Templates shows the Templates panel on a blank design.
    if (this.config.settings.editor_start === 'templates' && startersAvailable(this) && !this.store.view()?.layers.length) this.openPanel('starters');
    this.api.event('editor_open', this.bootstrap.productId);
    this.bus.emit('editor:ready', { productId: this.bootstrap.productId, total: this.config.product.price, currency: this.bootstrap.currency ?? '' });
    if (this.config.config.print_areas.length === 0 || !this.store.view()) this.announce(this.t('error'));
  }

  destroy(): void {
    for (const x of extensions()) x.destroy?.(this);
    this.renderer?.stop();
    this.router?.detach();
    this.unbindKeys?.();
    this.resizeObserver?.disconnect();
    this.mobileQuery.removeEventListener('change', this.onMediaChange);
    this.persist.dispose();
    this.menus?.close();
    clear(this.root);
    this.root.classList.remove('dsgn-editor', 'dsgn-studio', 'dsgn-theme-dark', 'dsgn-theme-light', 'dsgn-theme-auto');
  }

  private onMediaChange = (): void => {
    this.workspace.set({ sheet: null });
    this.refreshUi();
  };

  private applyTheme(): void {
    this.root.classList.remove('dsgn-theme-dark', 'dsgn-theme-light', 'dsgn-theme-auto');
    this.root.classList.add(`dsgn-theme-${this.workspace.s.theme}`);
  }
  private applyWorkspace(keys: (keyof WorkspaceState)[]): void {
    const ws = this.workspace.s;
    this.applyTheme();
    this.renderer.showGuides = ws.printGuides;
    this.renderer.gridMm = ws.grid ? gridMm() : 0;
    this.mockup.visible = ws.showMockup;
    this.root.classList.toggle('no-rulers', !ws.rulers);
    this.root.classList.toggle('panels-hidden', ws.panelsHidden);
    this.root.dataset.tool = ws.tool;
    if (keys.includes('showMockup')) this.fitViewport();
    this.renderer.invalidate();
    if (keys.length) this.refreshUi();
  }

  refreshUi(): void {
    this.shell?.update();
    this.root.dataset.panel = this.activePanel ?? '';
    this.root.classList.toggle('has-selection', !!this.store && this.store.selection.length > 0);
  }

  refreshTop(): void {
    this.shell?.appBar.update();
  }

  announce(text: string): void {
    if (this.live) this.live.textContent = text;
  }

  /** The product's colour palette, or null when every colour is allowed. */
  colorPalette(): string[] | null {
    return productPalette(this.config.config.settings);
  }

  /** Store staff authoring a ready-made design are not held to the layer constraints. */
  get authoring(): boolean {
    return isAuthoring();
  }

  setAuthoring(on: boolean): void {
    setAuthoring(on);
    this.renderer?.invalidate();
    this.refreshUi();
  }

  private refused(reason: ConstraintIssue): void {
    const keys: Record<ConstraintIssue, string> = { required: 'lockedRequired', moved: 'lockedPosition', style: 'lockedStyle', content: 'lockedContent', tooLong: 'lockedTooLong', flags: 'lockedByStore', color: 'paletteOnly', font: 'fontNotOffered' };
    const text = this.t(keys[reason]);
    this.announce(text);
    this.shell?.status.flash(text);
  }

  /** Only the fonts the product offers (Product Designer tab), when it limits them. */
  private restrictFonts(): void {
    const allowed = productFonts(this.config.config.settings);
    if (!allowed) return;
    const wanted = allowed.map((f) => f.toLowerCase());
    const kept = this.config.fonts.filter((f) => wanted.includes(f.family.toLowerCase()));
    const missing = allowed.filter((f) => !kept.some((k) => k.family.toLowerCase() === f.toLowerCase()));
    this.config.fonts = [...kept, ...missing.map((family) => ({ family, weight: 400, style: 'normal', url: null, source: 'system' }))];
  }

  /* Tools and input */

  tool(): Tool {
    return this.tools[this.workspace.s.tool];
  }

  setTool(id: ToolId): void {
    if (this.workspace.s.tool === id) return;
    if (!toolAllowed(id, this.config.config.settings)) {
      this.announce(this.t('notAllowedOnProduct'));
      return;
    }
    this.tool().cancel?.();
    this.renderer.hoverId = null;
    this.workspace.set({ tool: id });
    this.canvas.style.cursor = this.tool().cursor(null);
    this.renderer.invalidate();
  }

  isMobile(): boolean {
    return this.mobileQuery.matches;
  }

  onCursor(doc: { x: number; y: number } | null): void {
    this.cursorDoc = doc;
    cancelAnimationFrame(this.cursorFrame);
    this.cursorFrame = requestAnimationFrame(() => { this.shell.rulers.draw(); this.shell.status.update(); });
  }

  onContextMenu(x: number, y: number, layerId: string | null): void {
    this.menu.show(x, y, layerId);
  }

  onDropFiles(files: File[], at: { x: number; y: number }): void {
    void this.studio.uploadAndPlace(files, at);
  }

  viewportChanged(): void {
    this.textEditor?.blur();
    this.renderer.invalidate();
    this.shell?.viewportChanged();
  }

  defaultFont(): string {
    return this.config.fonts[0]?.family ?? 'Arial';
  }

  sampleColor(x: number, y: number): string | null {
    return this.studio.sampleColor(x, y);
  }

  applyColor(hex: string): void {
    this.studio.applyColor(hex);
  }

  /* Panels */

  openPanel(name: PanelName): void {
    if (name === null) {
      this.activePanel = null;
    } else if ((LIBRARY_PANELS as readonly string[]).includes(name)) {
      this.activePanel = name;
      if (this.isMobile()) this.workspace.set({ sheet: null });
    } else {
      if (this.isMobile()) this.activePanel = null;
      this.shell.dock.activate(name as DockPanelName);
    }
    this.refreshUi();
  }

  closeLibrary(): void {
    if (!this.activePanel) return;
    this.activePanel = null;
    this.refreshUi();
  }

  isPanelVisible(name: PanelName): boolean {
    if (!name) return false;
    if ((LIBRARY_PANELS as readonly string[]).includes(name)) return this.activePanel === name;
    return !!this.shell && this.shell.dock.isVisible(name as DockPanelName);
  }

  showPalette(): void {
    this.palette.show();
  }

  /* Document helpers */

  areaFor(viewId: string): PrintAreaDto | undefined {
    return this.areas.get(viewId);
  }

  activeArea(): PrintAreaDto | undefined {
    return this.areas.get(this.store.activeViewId);
  }

  assetUrl(assetId: string): string | null {
    return this.assets.get(assetId)?.url ?? null;
  }

  registerAsset(asset: AssetDto): void {
    this.assets.set(asset.id, asset);
    this.persist.runPreflightLocal();
  }

  addLayer(layer: Layer, select = true): void { this.actions.addLayer(layer, select); }
  updateLayer(id: string, patch: Partial<Layer>, mergeKey: string | null = null, label = 'Edit'): void { this.actions.updateLayer(id, patch, mergeKey, label); }
  updateSelected(patch: Partial<Layer>, mergeKey: string | null = null, label = 'Edit'): void { this.actions.updateSelected(patch, mergeKey, label); }
  removeSelected(): void { this.actions.removeSelected(); }
  duplicateSelected(offset = 12): void { this.actions.duplicateSelected(offset); }
  reorderSelected(delta: number): void { this.studio.arrange(delta > 0 ? 'forward' : 'backward'); }
  alignSelected(kind: 'centerH' | 'centerV' | 'fit' | 'fitSafe'): void { this.actions.alignSelected(kind); }
  alignMultiple(kind: AlignKind): void { this.actions.alignMultiple(kind); }
  applyAutoFix(finding: PreflightFinding): void { this.actions.applyAutoFix(finding); }
  save(status: 'draft' | 'saved' = 'draft'): Promise<boolean> { return this.persist.save(status); }
  addToCart(): Promise<void> { return first((x) => x.primaryAction?.(this)) ?? this.persist.addToCart(); }
  currentDesign(): { id: string; hash: string } { return this.persist.currentDesign(); }
  designId(): string { return this.persist.designUuid; }

  editText(id: string): void {
    this.textEditor?.blur();
    this.textEditor?.remove();
    this.textEditor = openInlineTextEditor(this, id);
    this.renderer.editingId = this.textEditor ? id : null;
    this.renderer.invalidate();
  }


  fitViewport(): void {
    const area = this.activeArea();
    if (!area) return;
    const rect = this.mockup.hasMockup(area.viewId) ? this.mockup.imageRect(area) : null;
    const pad = this.isMobile() ? 16 : 40;
    if (rect) {
      this.viewport.fit(rect.w, rect.h, pad);
      this.viewport.panX -= rect.x * this.viewport.zoom;
      this.viewport.panY -= rect.y * this.viewport.zoom;
    } else {
      this.viewport.fit(area.widthPt, area.heightPt, pad);
    }
    this.viewportChanged();
  }

  zoomBy(factor: number): void {
    this.viewport.zoomAt(factor, this.viewport.width / 2, this.viewport.height / 2);
    this.viewportChanged();
  }

  setColorway(hex: string | null): void {
    this.colorway = hex;
    this.mockup.setColorway(hex);
    this.store.execute(new UpdateDocumentCommand({ colorway: hex ?? '' }, 'Colorway'));
    this.renderer.invalidate();
  }

  /** Whether the shopper can leave the designer from inside it (modal and full page, not inline). */
  canClose(): boolean {
    return this.bootstrap.mode !== 'inline' && !!this.options.onClose;
  }

  close(): void {
    if (!this.canClose()) return;
    if (this.store.dirty && !window.confirm(this.t('confirmClose'))) return;
    this.bus.emit('editor:close', {});
    this.options.onClose?.();
  }
}
