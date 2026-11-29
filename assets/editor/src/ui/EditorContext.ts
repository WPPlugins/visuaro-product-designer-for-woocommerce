import type { Bootstrap, ConfigResponse, PrintAreaDto, AssetDto, PreflightReportDto, PriceQuote, PreflightFinding } from '../types/config';
import type { Layer } from '../types/document';
import type { DocumentStore } from '../core/state/DocumentStore';
import type { Viewport } from '../core/render/Viewport';
import type { Renderer } from '../core/render/Renderer';
import type { ImageCache } from '../engine/image/ImageCache';
import type { ApiClient } from '../api/ApiClient';
import type { EventBus } from '../events/EventBus';
import type { DockPanelName, Workspace } from '../core/state/Workspace';

export type AlignKind = 'left' | 'centerH' | 'right' | 'top' | 'centerV' | 'bottom' | 'distributeH' | 'distributeV';
export const LIBRARY_PANELS = ['text', 'uploads', 'shapes', 'clipart', 'qr', 'stickers', 'starters'] as const;
export type LibraryPanelName = (typeof LIBRARY_PANELS)[number];
export type PanelName = LibraryPanelName | DockPanelName | null;

/** Everything a panel needs. Implemented by the Editor so panels stay decoupled from each other. */
export interface EditorContext {
  bootstrap: Bootstrap;
  config: ConfigResponse;
  store: DocumentStore;
  viewport: Viewport;
  renderer: Renderer;
  images: ImageCache;
  api: ApiClient;
  bus: EventBus;
  assets: Map<string, AssetDto>;
  preflight: PreflightReportDto | null;
  price: PriceQuote | null;
  saveState: 'idle' | 'dirty' | 'saving' | 'saved' | 'error';
  colorway: string | null;
  activePanel: PanelName;
  workspace: Workspace;
  isPanelVisible(name: PanelName): boolean;
  designId(): string;
  t(key: string): string;
  areaFor(viewId: string): PrintAreaDto | undefined;
  activeArea(): PrintAreaDto | undefined;
  assetUrl(assetId: string): string | null;
  registerAsset(asset: AssetDto): void;
  /** Places an image from the library: an upload fills a photo frame when there is one to fill. */
  placeImage(asset: AssetDto, source: 'upload' | 'clipart', filled?: Set<string>): void;
  addLayer(layer: Layer, select?: boolean): void;
  updateLayer(id: string, patch: Partial<Layer>, mergeKey?: string | null, label?: string): void;
  updateSelected(patch: Partial<Layer>, mergeKey?: string | null, label?: string): void;
  removeSelected(): void;
  duplicateSelected(): void;
  reorderSelected(delta: number): void;
  alignSelected(kind: 'centerH' | 'centerV' | 'fit' | 'fitSafe'): void;
  alignMultiple(kind: AlignKind): void;
  fitViewport(): void;
  zoomBy(factor: number): void;
  openPanel(name: PanelName): void;
  editText(id: string): void;
  applyAutoFix(finding: PreflightFinding): void;
  setColorway(hex: string | null): void;
  save(status?: 'draft' | 'saved'): Promise<boolean>;
  addToCart(): Promise<void>;
  close(): void;
  showPalette(): void;
  refreshUi(): void;
}
