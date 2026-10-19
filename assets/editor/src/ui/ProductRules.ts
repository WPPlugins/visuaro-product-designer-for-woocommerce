import type { Layer } from '../types/document';
import type { ToolId } from '../core/state/Workspace';
import type { ConfigResponse } from '../types/config';

type ProductSettings = ConfigResponse['config']['settings'];

/**
 * What the product's Designer tab allows (text, uploads, shapes, clipart and
 * stickers, QR codes and barcodes, and the object limit). The same rules are
 * enforced on the server by Domain\Preflight\ProductRules.
 */
export function layerAllowed(layer: Layer, s: ProductSettings): boolean {
  switch (layer.type) {
    case 'text':
    case 'field':
      return s.allow_text !== false;
    case 'image':
      if (layer.source === 'clipart') return s.allow_clipart !== false;
      if (layer.source === 'template') return true;
      return s.allow_uploads !== false;
    case 'shape':
    case 'path':
      return s.allow_shapes !== false;
    case 'qrcode':
    case 'barcode':
      return s.allow_qr !== false;
    case 'group':
      return layer.children.every((child) => layerAllowed(child, s));
    default:
      return true;
  }
}

export function toolAllowed(tool: ToolId, s: ProductSettings): boolean {
  if (tool === 'text') return s.allow_text !== false;
  if (tool === 'shape' || tool === 'pen' || tool === 'brush') return s.allow_shapes !== false;
  return true;
}

export function maxLayers(s: ProductSettings): number {
  return s.max_layers ?? 200;
}

function list(value: unknown): string[] {
  const items = typeof value === 'string' ? value.split(/[\r\n,]+/) : Array.isArray(value) ? value : [];
  return items.map((v) => (typeof v === 'string' ? v.trim() : '')).filter(Boolean);
}

/** The product's colour palette (lowercase #rrggbb), or null when every colour is allowed. */
export function productPalette(s: ProductSettings): string[] | null {
  const colors = list(s.palette).map((c) => c.toLowerCase()).filter((c) => /^#[0-9a-f]{6}$/.test(c));
  return colors.length ? Array.from(new Set(colors)) : null;
}

/** The font families the product offers, or null when every font is allowed. */
export function productFonts(s: ProductSettings): string[] | null {
  const fonts = list(s.allowed_fonts);
  return fonts.length ? fonts : null;
}
