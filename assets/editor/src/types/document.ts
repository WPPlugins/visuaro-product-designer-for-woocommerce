/**
 * Design document types. Mirrors assets/shared/design-schema/design-schema.json.
 * Geometry is in PostScript points relative to the print area's top left corner.
 */

export type BlendMode =
  | 'normal' | 'multiply' | 'screen' | 'overlay' | 'darken' | 'lighten' | 'color-dodge' | 'color-burn'
  | 'hard-light' | 'soft-light' | 'difference' | 'exclusion' | 'hue' | 'saturation' | 'color' | 'luminosity';

export type ShapeKind = 'rect' | 'ellipse' | 'triangle' | 'polygon' | 'star' | 'line' | 'arrow' | 'heart';

export interface Gradient {
  type: 'linear' | 'radial';
  angle: number;
  stops: { offset: number; color: string }[];
}

export interface Shadow {
  color: string;
  blur: number;
  x: number;
  y: number;
}

export interface BaseLayer {
  id: string;
  type: LayerType;
  name: string;
  x: number;
  y: number;
  width: number;
  height: number;
  rotation: number;
  scaleX: number;
  scaleY: number;
  opacity: number;
  blendMode: BlendMode;
  visible: boolean;
  locked: boolean;
  editable: boolean;
  removable: boolean;
  /** Set by the store: position, size, rotation and flips are fixed for customers. */
  lockTransform?: boolean;
  /** Set by the store: a text's wording may change but not its style. */
  styleLocked?: boolean;
  flipX: boolean;
  flipY: boolean;
  fill?: string;
  gradient?: Gradient;
  stroke?: string;
  strokeWidth: number;
  shadow?: Shadow;
}

export interface TextLayer extends BaseLayer {
  type: 'text';
  text: string;
  fontFamily: string;
  fontSize: number;
  fontWeight: number;
  fontStyle: 'normal' | 'italic';
  align: 'left' | 'center' | 'right' | 'justify';
  lineHeight: number;
  letterSpacing: number;
  underline: boolean;
  uppercase: boolean;
  curve: number;
  autoFit: boolean;
  maxChars: number;
  /** Field label shown to the customer above the text box (for example "Name"). */
  label?: string;
}

export interface ImageLayer extends BaseLayer {
  type: 'image';
  assetId: string;
  source: 'upload' | 'clipart' | 'template' | 'ai';
  format: 'raster' | 'svg';
  fit: 'cover' | 'contain';
  label: string;
  allowDistortion: boolean;
  crop?: { x: number; y: number; w: number; h: number };
  filters?: Record<string, number>;
  tint?: string;
  /** Clip the image to a shape (circle, heart...) or none. */
  mask?: ShapeKind | 'none';
  cornerRadius?: number;
  /** Set by the store: a photo frame. The customer's photo fills it and moves or zooms inside it (crop only); empty when assetId is ''. */
  frame?: boolean;
}

export interface PlaceholderLayer extends Omit<ImageLayer, 'type'> {
  type: 'placeholder';
}

export interface ShapeLayer extends BaseLayer {
  type: 'shape';
  shape: ShapeKind;
  cornerRadius: number;
  sides: number;
  innerRadius: number;
}

export interface PathLayer extends BaseLayer {
  type: 'path';
  d: string;
  viewBox: [number, number, number, number];
  fillRule: 'nonzero' | 'evenodd';
}

export interface GroupLayer extends BaseLayer {
  type: 'group';
  children: Layer[];
}

export interface QrLayer extends BaseLayer {
  type: 'qrcode';
  data: string;
  ecLevel: 'L' | 'M' | 'Q' | 'H';
  color: string;
  background: string;
}

export interface BarcodeLayer extends BaseLayer {
  type: 'barcode';
  data: string;
  symbology: 'code128' | 'ean13' | 'upca' | 'code39';
  color: string;
  showText: boolean;
}

export interface FieldLayer extends BaseLayer {
  type: 'field';
  key: string;
  label: string;
  value: string;
  fontFamily: string;
  fontSize: number;
}

export type Layer = TextLayer | ImageLayer | PlaceholderLayer | ShapeLayer | PathLayer | GroupLayer | QrLayer | BarcodeLayer | FieldLayer;
export type LayerType = Layer['type'];

export interface View {
  id: string;
  printAreaId: string;
  width: number;
  height: number;
  background?: string;
  layers: Layer[];
}

export interface DesignDocument {
  schemaVersion: 1;
  id: string;
  name: string;
  productId: number;
  variationId: number;
  templateId: number;
  dpi: number;
  colorSpace: 'srgb' | 'adobe-rgb' | 'display-p3';
  printMethod: string;
  colorway: string;
  meta?: Record<string, string | number | boolean>;
  views: View[];
}

/** Exhaustiveness helper for discriminated unions. */
export function assertNever(value: never): never {
  throw new Error(`Unhandled layer type: ${JSON.stringify(value)}`);
}
