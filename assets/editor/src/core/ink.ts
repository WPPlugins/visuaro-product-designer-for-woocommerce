import type { Layer } from '../types/document';

/** The studio's own dark ink, used until the customer picks a colour. */
export const DARK_INK = '#111827';
export const LIGHT_INK = '#ffffff';

/** Text colour that stays readable on the product colour. */
export function inkFor(productColor: string | null): string {
  const m = /^#?([0-9a-f]{6})$/i.exec((productColor ?? '').trim());
  if (!m) return DARK_INK;
  const v = parseInt(m[1]!, 16);
  return 0.2126 * ((v >> 16) & 255) + 0.7152 * ((v >> 8) & 255) + 0.0722 * (v & 255) < 110 ? LIGHT_INK : DARK_INK;
}

const isClear = (color: string | undefined): boolean => !color || color === 'transparent' || color === 'none';

/**
 * The part of a layer drawn in the given ink that may follow the product
 * colour: text, and outlines with nothing inside. Filled shapes keep their
 * colours, because other parts of the design may sit on them.
 */
export function inkPatch(layer: Layer, from: string, to: string): Partial<Layer> | null {
  if (layer.type === 'text' && layer.fill === from) return { fill: to };
  if ((layer.type === 'text' || layer.type === 'shape' || layer.type === 'path') && layer.stroke === from && isClear(layer.fill) && !layer.gradient) return { stroke: to };
  return null;
}
