import { encodeCode128 } from './Code128';

/**
 * Barcode bars for the preview, the same as the print files
 * (Infrastructure\Render\BarcodeBars): EAN-13 and UPC-A take 12/13 or 11/12
 * digits (a missing check digit is added, a wrong one corrected), Code 39
 * takes 0-9, A-Z and - . space $ / + % with a 3:1 wide to narrow ratio. Data
 * a symbology cannot carry falls back to Code 128.
 */

export type Symbology = 'code128' | 'ean13' | 'upca' | 'code39';

const EAN_L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
const EAN_G = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];
const EAN_R = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];
const EAN_PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

/** Code 39 elements, bar first, 1 = wide. */
const CODE39: Record<string, string> = {
  '0': '000110100', '1': '100100001', '2': '001100001', '3': '101100000', '4': '000110001', '5': '100110000', '6': '001110000', '7': '000100101', '8': '100100100', '9': '001100100',
  A: '100001001', B: '001001001', C: '101001000', D: '000011001', E: '100011000', F: '001011000', G: '000001101', H: '100001100', I: '001001100', J: '000011100',
  K: '100000011', L: '001000011', M: '101000010', N: '000010011', O: '100010010', P: '001010010', Q: '000000111', R: '100000110', S: '001000110', T: '000010110',
  U: '110000001', V: '011000001', W: '111000000', X: '010010001', Y: '110010000', Z: '011010000', '-': '010000101', '.': '110000100', ' ': '011000100', $: '010101000',
  '/': '010100010', '+': '010001010', '%': '000101010', '*': '010010100',
};

/** EAN-13 check digit for the first 12 digits. */
export function eanCheckDigit(digits12: string): number {
  let sum = 0;
  for (let i = 0; i < 12; i++) sum += Number(digits12[i]) * (i % 2 === 0 ? 1 : 3);
  return (10 - (sum % 10)) % 10;
}

function runs(bits: string): [number, number][] {
  const out: [number, number][] = [];
  for (const m of bits.matchAll(/(1+)(0*)/g)) out.push([m[1]!.length, m[2]!.length]);
  return out;
}

export function encodeEan13(data: string): [number, number][] | null {
  let digits = data.replace(/\s+/g, '');
  if (!/^\d{12,13}$/.test(digits)) return null;
  digits = digits.slice(0, 12) + String(eanCheckDigit(digits));
  const parity = EAN_PARITY[Number(digits[0])]!;
  let bits = '101';
  for (let i = 1; i <= 6; i++) bits += parity[i - 1] === 'L' ? EAN_L[Number(digits[i])] : EAN_G[Number(digits[i])];
  bits += '01010';
  for (let i = 7; i <= 12; i++) bits += EAN_R[Number(digits[i])];
  return runs(`${bits}101`);
}

/** UPC-A is EAN-13 with a leading zero. */
export function encodeUpcA(data: string): [number, number][] | null {
  const digits = data.replace(/\s+/g, '');
  if (!/^\d{11,12}$/.test(digits)) return null;
  return encodeEan13(`0${digits.slice(0, 11)}`);
}

export function encodeCode39(data: string): [number, number][] | null {
  const text = data.replace(/^[ *\t\n\r]+|[ *\t\n\r]+$/g, '').toUpperCase();
  if (!text || text.length > 80 || text.includes('*')) return null;
  const out: [number, number][] = [];
  for (const char of `*${text}*`) {
    const pattern = CODE39[char];
    if (!pattern) return null;
    for (let e = 0; e < 9; e += 2) out.push([pattern[e] === '1' ? 3 : 1, e === 8 ? 1 : pattern[e + 1] === '1' ? 3 : 1]);
  }
  out[out.length - 1]![1] = 0;
  return out;
}

function encodeOnly(symbology: string, data: string): [number, number][] | null {
  switch (symbology) {
    case 'ean13': return encodeEan13(data);
    case 'upca': return encodeUpcA(data);
    case 'code39': return encodeCode39(data);
    default: return null;
  }
}

/** [bar, space] module widths for a barcode layer. */
export function encodeBarcode(symbology: string, data: string): [number, number][] | null {
  return encodeOnly((symbology || 'code128').toLowerCase(), data) ?? encodeCode128(data);
}

/** True when the data does not fit the chosen symbology, so Code 128 is printed instead. */
export function barcodeFallback(symbology: string, data: string): boolean {
  const s = (symbology || 'code128').toLowerCase();
  return s !== 'code128' && encodeOnly(s, data) === null;
}
