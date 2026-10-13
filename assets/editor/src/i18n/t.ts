import { STUDIO_STRINGS } from './studioStrings';

const FALLBACK: Record<string, string> = {
  pfOffCanvas: 'An object is completely outside the print area.',
  pfCrossesTrim: 'An object extends past the print area edge and will be cut off.',
  pfSafeZone: 'An object is inside the safe margin and may be trimmed.',
  pfEmptyText: 'A text object is empty.',
  pfTextSmall: 'Text is too small to print clearly.',
  pfMissingAsset: 'An image file is missing.',
  pfLowDpi: 'Image resolution is too low:',
  pfRasterNotAllowed: 'This print method needs vector artwork.',
  pfHairline: 'A stroke is too thin to print.',
  pfEmptyDesign: 'The design is empty. Add text, an image or a shape.',
};

export function makeTranslator(strings: Record<string, string>): (key: string) => string {
  return (key: string): string => strings[key] ?? FALLBACK[key] ?? STUDIO_STRINGS[key] ?? key;
}
