/**
 * Measurement unit for everything the designer shows or lets the shopper type
 * (Settings, General, Measurement unit). Documents stay in points and print
 * areas in millimetres; only display and input are converted.
 */
export type Unit = 'mm' | 'cm' | 'in';

const PT_PER_UNIT: Record<Unit, number> = { mm: 72 / 25.4, cm: 72 / 2.54, in: 72 };
const DIGITS: Record<Unit, number> = { mm: 1, cm: 2, in: 2 };
/** Ruler major step candidates per unit, smallest first. */
const RULER_STEPS: Record<Unit, number[]> = {
  mm: [0.5, 1, 2, 5, 10, 20, 50, 100, 200, 500, 1000],
  cm: [0.05, 0.1, 0.2, 0.5, 1, 2, 5, 10, 20, 50, 100],
  in: [0.125, 0.25, 0.5, 1, 2, 4, 6, 12, 24, 48],
};

let unit: Unit = 'mm';
let labels: Record<Unit, string> = { mm: 'mm', cm: 'cm', in: 'in' };

export function setUnit(value: string | undefined, names?: Partial<Record<Unit, string>>): void {
  unit = value === 'cm' || value === 'in' ? value : 'mm';
  if (names) labels = { ...labels, ...Object.fromEntries(Object.entries(names).filter(([, v]) => typeof v === 'string' && v !== '')) };
}

export const currentUnit = (): Unit => unit;
export const unitLabel = (): string => labels[unit];
export const unitDigits = (): number => DIGITS[unit];

/** Points to the current unit, and back. */
export const ptToUnit = (pt: number): number => pt / PT_PER_UNIT[unit];
export const unitToPt = (value: number): number => value * PT_PER_UNIT[unit];
/** Millimetres to the current unit, and back. */
export const mmToUnit = (mm: number): number => (mm * (72 / 25.4)) / PT_PER_UNIT[unit];
export const unitToMm = (value: number): number => (value * PT_PER_UNIT[unit]) / (72 / 25.4);

/** A number in the current unit with its usual precision, without trailing zeros. */
export function formatValue(value: number, digits = DIGITS[unit]): string {
  const fixed = value.toFixed(digits);
  return fixed.includes('.') ? fixed.replace(/\.?0+$/, '') : fixed;
}
/** Points shown in the current unit, fixed decimals (stable width for live labels). */
export const fmtPt = (pt: number): string => ptToUnit(pt).toFixed(DIGITS[unit]);
/** Millimetres shown in the current unit, trimmed. */
export const fmtMm = (mm: number): string => formatValue(mmToUnit(mm));
/** "305 x 406 mm" style size of a print area, in the current unit. */
export const fmtSizeMm = (wMm: number, hMm: number): string => `${formatValue(mmToUnit(wMm), unit === 'mm' ? 0 : DIGITS[unit])} × ${formatValue(mmToUnit(hMm), unit === 'mm' ? 0 : DIGITS[unit])} ${labels[unit]}`;

/** Step for number inputs and scrub fields in the current unit. */
export const inputStep = (): number => (unit === 'mm' ? 0.1 : 0.01);
export const scrubStep = (): number => (unit === 'mm' ? 0.5 : unit === 'cm' ? 0.05 : 0.02);

/** Snapping grid spacing in millimetres: 5 mm, or a quarter inch. */
export const gridMm = (): number => (unit === 'in' ? 6.35 : 5);

/** Ruler steps in the current unit for a zoom given in pixels per unit. */
export function rulerSteps(pxPerUnit: number): { major: number; minor: number } {
  const steps = RULER_STEPS[unit];
  const major = steps.find((s) => s * pxPerUnit >= 60) ?? steps[steps.length - 1]!;
  if (unit === 'in') return { major, minor: major >= 1 ? major / 8 : major / 4 };
  // Millimetres keep the original rule; centimetres use the same rule one decade lower.
  const big = unit === 'mm' ? major >= 10 : major >= 1;
  return { major, minor: major / (big && String(major).startsWith('5') ? 5 : 10) };
}
export const ptPerUnit = (): number => PT_PER_UNIT[unit];
