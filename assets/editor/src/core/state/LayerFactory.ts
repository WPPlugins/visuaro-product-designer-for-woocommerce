import type { BaseLayer, ImageLayer, Layer, QrLayer, ShapeKind, ShapeLayer, TextLayer, BarcodeLayer, PathLayer } from '../../types/document';
import type { AssetDto } from '../../types/config';

let counter = 0;

export function newId(prefix = 'l'): string {
  counter += 1;
  return `${prefix}${Date.now().toString(36)}${counter.toString(36)}${Math.random().toString(36).slice(2, 6)}`;
}

/** Default layer names, translated once the editor has its strings (English until then). */
let label: (key: string, fallback: string) => string = (_key, fallback) => fallback;
export function setLayerLabels(lookup: (key: string, fallback: string) => string): void {
  label = lookup;
}

function base(type: Layer['type'], name: string, w: number, h: number): BaseLayer {
  return {
    id: newId(),
    type,
    name,
    x: 0,
    y: 0,
    width: w,
    height: h,
    rotation: 0,
    scaleX: 1,
    scaleY: 1,
    opacity: 1,
    blendMode: 'normal',
    visible: true,
    locked: false,
    editable: true,
    removable: true,
    flipX: false,
    flipY: false,
    strokeWidth: 0,
  };
}

export function createText(text: string, fontFamily: string, areaWidth: number): TextLayer {
  const fontSize = Math.max(12, Math.round(areaWidth / 8));
  return {
    ...base('text', label('layerNameText', 'Text'), Math.min(areaWidth * 0.8, fontSize * Math.max(4, text.length * 0.6)), fontSize * 1.3),
    type: 'text',
    text,
    fontFamily,
    fontSize,
    fontWeight: 400,
    fontStyle: 'normal',
    align: 'center',
    lineHeight: 1.2,
    letterSpacing: 0,
    underline: false,
    uppercase: false,
    curve: 0,
    autoFit: false,
    maxChars: 0,
    fill: '#111827',
  };
}

export function createShape(shape: ShapeKind, size: number): ShapeLayer {
  const isLine = shape === 'line';
  return {
    ...base('shape', label(`shape_${shape}`, shape.charAt(0).toUpperCase() + shape.slice(1)), size, isLine ? Math.max(4, size / 20) : size),
    type: 'shape',
    shape,
    cornerRadius: 0,
    sides: 5,
    innerRadius: 0.5,
    fill: isLine ? '#111827' : '#2563eb',
  };
}

export function createImage(asset: AssetDto, maxSize: number, source: ImageLayer['source'] = 'upload'): ImageLayer {
  const ratio = asset.width > 0 && asset.height > 0 ? asset.width / asset.height : 1;
  const w = ratio >= 1 ? maxSize : maxSize * ratio;
  const h = ratio >= 1 ? maxSize / ratio : maxSize;
  return {
    ...base('image', asset.name || label('layerNameImage', 'Image'), w, h),
    type: 'image',
    assetId: asset.id,
    source,
    format: asset.format,
    fit: 'contain',
    label: '',
    allowDistortion: false,
  };
}

export function createQr(data: string, size: number): QrLayer {
  return { ...base('qrcode', label('layerNameQr', 'QR code'), size, size), type: 'qrcode', data, ecLevel: 'M', color: '#000000', background: 'transparent' };
}

export function createBarcode(data: string, w: number, h: number): BarcodeLayer {
  return { ...base('barcode', label('layerNameBarcode', 'Barcode'), w, h), type: 'barcode', data, symbology: 'code128', color: '#000000', showText: true };
}

export function createPath(d: string, viewBox: [number, number, number, number], size: number): PathLayer {
  const ratio = viewBox[2] / Math.max(0.0001, viewBox[3]);
  return { ...base('path', label('toolShape', 'Shape'), ratio >= 1 ? size : size * ratio, ratio >= 1 ? size / ratio : size), type: 'path', d, viewBox, fillRule: 'nonzero', fill: '#2563eb' };
}

export function cloneLayer(layer: Layer, offset = 12): Layer {
  const copy = JSON.parse(JSON.stringify(layer)) as Layer;
  copy.id = newId();
  copy.x += offset;
  copy.y += offset;
  if (copy.type === 'group') {
    copy.x -= offset;
    copy.y -= offset;
    copy.children = copy.children.map((c) => cloneLayer(c, offset));
  }
  return copy;
}
