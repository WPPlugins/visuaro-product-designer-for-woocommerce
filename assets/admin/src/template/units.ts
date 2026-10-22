import { str } from '../api';

/**
 * Measurement unit for print area sizes in the template editor (Settings,
 * General, Measurement unit). Templates are always stored in millimetres;
 * fields convert on display and on input.
 */
type Unit = 'mm' | 'cm' | 'in';

const MM_PER_UNIT: Record<Unit, number> = { mm: 1, cm: 10, in: 25.4 };

function unit(): Unit {
  const value = (window as unknown as { VisuaroAdmin?: { unit?: string } }).VisuaroAdmin?.unit;
  return value === 'cm' || value === 'in' ? value : 'mm';
}

export const mmToUnit = (mm: number): number => mm / MM_PER_UNIT[unit()];
/** Millimetres for a typed value, rounded to 0.01 mm. */
export const unitToMm = (value: number): number => Math.round(value * MM_PER_UNIT[unit()] * 100) / 100;
export const unitLabel = (): string => ({ mm: str('unitMm', 'mm'), cm: str('unitCm', 'cm'), in: str('unitIn', 'in') })[unit()];
/** Input step: the millimetre step, or 0.05 cm and 0.05 in. */
export const unitStep = (mmStep: number): number => (unit() === 'mm' ? mmStep : 0.05);

/** A size in the current unit without trailing zeros. */
export function fmtLength(mm: number): string {
  const digits = unit() === 'mm' ? 0 : 2;
  const fixed = mmToUnit(mm).toFixed(digits);
  return fixed.includes('.') ? fixed.replace(/\.?0+$/, '') : fixed;
}
