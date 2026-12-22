/** Data handed from PHP to the editor at boot (window.VisuaroBootstrap). */
export interface Bootstrap {
  restUrl: string;
  restNonce: string;
  editorNonce: string;
  productId: number;
  designUuid: string;
  cartKey: string;
  /** product: the modal opened from a product page; inline: shortcode or block; fullpage: the designer's own page. */
  mode: 'product' | 'inline' | 'fullpage';
  /** Product page, where Close returns to from the full page designer. */
  productUrl?: string;
  locale: string;
  rtl: boolean;
  theme: 'light' | 'dark' | 'auto';
  /** Measurement unit for sizes shown and typed in the designer (Settings, General). */
  unit?: 'mm' | 'cm' | 'in';
  primary: string;
  branding: boolean;
  cartUrl: string;
  /** Store API add to cart endpoint and nonce, used when the product form adds to the cart without a page load (block themes). */
  storeApiUrl?: string;
  storeApiNonce?: string;
  i18n: Record<string, string>;
  renderer?: 'auto' | 'webgpu' | 'webgl2' | 'canvas2d';
  /** Plugin assets folder URL (ends with a slash), used for bundled sticker artwork. */
  assetsUrl?: string;
  /** Store currency as an ISO 4217 code, for analytics events (added by Visuaro Pro). */
  currency?: string;
}

export interface PrintAreaDto {
  key: string;
  viewId: string;
  name: string;
  widthMm: number;
  heightMm: number;
  widthPt: number;
  heightPt: number;
  bleedMm: number;
  safeMm: number;
  targetDpi: number;
  shape: 'rect' | 'ellipse' | 'path';
  methods: string[];
  mockup: { x?: number; y?: number; w?: number; h?: number; rotation?: number };
  path: string | null;
  params?: Record<string, unknown>;
}

export interface TemplateLayerDto {
  role: 'base' | 'colorable' | 'shadow' | 'highlight' | 'texture' | 'overprint' | 'occlusion' | string;
  view: string;
  url: string | null;
  blend: string;
  opacity: number;
}

export interface TemplateDto {
  id: number;
  name: string;
  /** Template category, such as apparel/t-shirts. */
  category?: string;
  physical: { width_mm?: number; height_mm?: number };
  layers: TemplateLayerDto[];
  colorways: { name: string; hex: string }[];
  views: { id: string; name: string }[];
}

export interface PrintMethodProfileDto {
  method: string;
  label: string;
  minDpi: number;
  minTextPt: number;
  minStrokePt: number;
  maxColors: number | null;
  allowGradients: boolean;
  allowRaster: boolean;
  vectorOnly: boolean;
  tacLimit: number;
}

export interface ProductConfigDto {
  product_id: number;
  variation_id: number;
  template: TemplateDto | null;
  print_areas: PrintAreaDto[];
  print_method: string;
  profile: PrintMethodProfileDto;
  settings: Record<string, unknown> & {
    allow_uploads?: boolean;
    allow_text?: boolean;
    allow_shapes?: boolean;
    allow_clipart?: boolean;
    allow_qr?: boolean;
    max_layers?: number;
    require_design?: boolean;
    /** Customer layout on this product: '' follows the store setting. */
    editor_layout?: '' | 'studio' | 'simple';
    /** Ready-made design applied when the designer opens on a new design (Visuaro Pro). */
    start_design?: string;
  };
}

export interface FontDto {
  family: string;
  weight: number;
  style: string;
  url: string | null;
  source: 'system' | 'upload' | 'google' | string;
}

export interface AssetDto {
  id: string;
  name: string;
  mime: string;
  format: 'raster' | 'svg';
  width: number;
  height: number;
  dpi: number;
  bytes: number;
  preview: string | null;
  url: string;
  kind: string;
  /** Clipart only: category slug and display name ('' when uncategorised). */
  categoryId?: string;
  category?: string;
  /** Clipart only: the surcharge shown on the tile, already formatted (for example "+$1.00"). */
  priceLabel?: string;
}

export interface ConfigResponse {
  config: ProductConfigDto;
  fonts: FontDto[];
  clipart: AssetDto[];
  nonce: string;
  user: { logged_in: boolean; can_save: boolean };
  product: { id: number; name: string; type: string; price: number; currency: string };
  settings: {
    autosave_seconds: number;
    require_preflight_pass: boolean;
    max_upload_mb: number;
    theme: string;
    primary_color: string;
    show_branding: boolean;
    /** What the designer shows first on a blank design (Settings, General). */
    editor_start?: 'start' | 'templates';
    /** Built-in example layouts in the Templates panel (Settings, General). */
    starter_layouts?: boolean;
    /** Customer layout (Settings, General): the full studio or the simple layout. */
    editor_layout?: 'studio' | 'simple';
    /** Light and shade of the product photo falls across the design on screen (Settings, General). */
    realistic_print?: boolean;
    /** Raster mime types the server decodes; uploads in other formats are converted to PNG in the browser. */
    image_formats?: string[];
  };
}

export interface PriceQuote {
  base_price: number;
  quantity: number;
  lines: { label: string; amount: number; per_unit: boolean; rule_id: number }[];
  unit_surcharge: number;
  setup_fees: number;
  unit_price: number;
  total: number;
  formatted: { unit_price: string; total: string; lines: { label: string; amount: string; per_unit: boolean }[] };
}

export interface PreflightFinding {
  code: string;
  severity: 'blocker' | 'warning' | 'info';
  message: string;
  viewId: string;
  layerIds: string[];
  /** Fix types: remove_layer, fit_to_area, fit_to_safe, set, scale_to_dpi, reset_aspect, clamp_ink and replace_colors (replace maps lowercase hex to the new colour). */
  autoFix: { type: string | null; key?: string; value?: number | string; dpi?: number; colors?: string[]; replace?: Record<string, string> } | null;
}

export interface PreflightReportDto {
  passed: boolean;
  blockers: number;
  warnings: number;
  infos: number;
  findings: PreflightFinding[];
}

export interface SavedDesign {
  id: string;
  name: string;
  status: string;
  product_id: number;
  variation_id: number;
  hash: string;
  version_id: number;
  thumbnail: string | null;
  updated_at: string;
  document: import('./document').DesignDocument | null;
  /** Images the document references, so a reopened design can resolve them. */
  assets?: AssetDto[];
}
