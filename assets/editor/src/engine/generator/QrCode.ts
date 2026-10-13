/**
 * ISO 18004 QR encoder, byte mode, versions 1 to 10. Identical output to the
 * PHP encoder so the on screen preview matches the print file exactly.
 */
const EC_INDEX: Record<string, number> = { L: 0, M: 1, Q: 2, H: 3 };
const TABLE: [number, number, number, number][][] = [
  [[7, 1, 19, 0], [10, 1, 16, 0], [13, 1, 13, 0], [17, 1, 9, 0]],
  [[10, 1, 34, 0], [16, 1, 28, 0], [22, 1, 22, 0], [28, 1, 16, 0]],
  [[15, 1, 55, 0], [26, 1, 44, 0], [18, 2, 17, 0], [22, 2, 13, 0]],
  [[20, 1, 80, 0], [18, 2, 32, 0], [26, 2, 24, 0], [16, 4, 9, 0]],
  [[26, 1, 108, 0], [24, 2, 43, 0], [18, 2, 15, 2], [22, 2, 11, 2]],
  [[18, 2, 68, 0], [16, 4, 27, 0], [24, 4, 19, 0], [28, 4, 15, 0]],
  [[20, 2, 78, 0], [18, 4, 31, 0], [18, 2, 14, 4], [26, 4, 13, 1]],
  [[24, 2, 97, 0], [22, 2, 38, 2], [22, 4, 18, 2], [26, 4, 14, 2]],
  [[30, 2, 116, 0], [22, 3, 36, 2], [20, 4, 16, 4], [24, 4, 12, 4]],
  [[18, 2, 68, 2], [26, 4, 43, 1], [24, 6, 19, 2], [28, 6, 15, 2]],
];
const ALIGN: number[][] = [[], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];

let EXP: number[] | null = null;
let LOG: number[] | null = null;
function tables(): void {
  if (EXP) return;
  EXP = new Array<number>(512).fill(0);
  LOG = new Array<number>(256).fill(0);
  let x = 1;
  for (let i = 0; i < 255; i++) {
    EXP[i] = x;
    LOG[x] = i;
    x <<= 1;
    if (x & 0x100) x ^= 0x11d;
  }
  for (let i = 255; i < 512; i++) EXP[i] = EXP[i - 255]!;
}
function mul(a: number, b: number): number {
  if (a === 0 || b === 0) return 0;
  return EXP![LOG![a]! + LOG![b]!]!;
}
function rs(data: number[], ecCount: number): number[] {
  tables();
  let gen = [1];
  for (let i = 0; i < ecCount; i++) {
    const next = new Array<number>(gen.length + 1).fill(0);
    gen.forEach((coef, j) => {
      next[j] = (next[j] ?? 0) ^ coef;
      next[j + 1] = (next[j + 1] ?? 0) ^ mul(coef, EXP![i]!);
    });
    gen = next;
  }
  const rem = data.concat(new Array<number>(ecCount).fill(0));
  for (let i = 0; i < data.length; i++) {
    const coef = rem[i]!;
    if (coef === 0) continue;
    gen.forEach((g, j) => {
      rem[i + j] = (rem[i + j] ?? 0) ^ mul(g, coef);
    });
  }
  return rem.slice(data.length);
}

export function encodeQr(text: string, level: 'L' | 'M' | 'Q' | 'H' = 'M'): boolean[][] | null {
  const bytes = Array.from(new TextEncoder().encode(text));
  const ec = EC_INDEX[level] ?? 1;
  let version = 0;
  for (let v = 1; v <= 10; v++) {
    const row = TABLE[v - 1]![ec]!;
    const capacity = row[1] * row[2] + row[3] * (row[2] + 1);
    if (capacity - (v < 10 ? 2 : 3) >= bytes.length) {
      version = v;
      break;
    }
  }
  if (!version) return null;
  const row = TABLE[version - 1]![ec]!;
  const total = row[1] * row[2] + row[3] * (row[2] + 1);
  let bits = '0100' + bytes.length.toString(2).padStart(version < 10 ? 8 : 16, '0');
  for (const b of bytes) bits += b.toString(2).padStart(8, '0');
  bits = (bits + '0000').slice(0, Math.min(bits.length + 4, total * 8));
  bits = bits.padEnd(Math.ceil(bits.length / 8) * 8, '0');
  const pad = [0xec, 0x11];
  let p = 0;
  while (bits.length < total * 8) bits += pad[p++ % 2]!.toString(2).padStart(8, '0');
  const codewords: number[] = [];
  for (let i = 0; i < bits.length; i += 8) codewords.push(parseInt(bits.slice(i, i + 8), 2));

  const blocks: number[][] = [];
  const ecBlocks: number[][] = [];
  let offset = 0;
  for (let b = 0; b < row[1] + row[3]; b++) {
    const size = b < row[1] ? row[2] : row[2] + 1;
    const block = codewords.slice(offset, offset + size);
    offset += size;
    blocks.push(block);
    ecBlocks.push(rs(block, row[0]));
  }
  const interleaved: number[] = [];
  const max = row[2] + (row[3] > 0 ? 1 : 0);
  for (let i = 0; i < max; i++) for (const block of blocks) if (i < block.length) interleaved.push(block[i]!);
  for (let i = 0; i < row[0]; i++) for (const block of ecBlocks) interleaved.push(block[i]!);
  return build(version, ec, interleaved, ALIGN[version - 1]!);
}

function build(version: number, ec: number, codewords: number[], align: number[]): boolean[][] {
  const size = 17 + 4 * version;
  const matrix: boolean[][] = Array.from({ length: size }, () => new Array<boolean>(size).fill(false));
  const reserved: boolean[][] = Array.from({ length: size }, () => new Array<boolean>(size).fill(false));
  const finder = (r: number, c: number): void => {
    for (let dr = -1; dr <= 7; dr++)
      for (let dc = -1; dc <= 7; dc++) {
        const rr = r + dr;
        const cc = c + dc;
        if (rr < 0 || cc < 0 || rr >= size || cc >= size) continue;
        const on = (dr >= 0 && dr <= 6 && (dc === 0 || dc === 6)) || (dc >= 0 && dc <= 6 && (dr === 0 || dr === 6)) || (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4);
        matrix[rr]![cc] = on;
        reserved[rr]![cc] = true;
      }
  };
  finder(0, 0);
  finder(0, size - 7);
  finder(size - 7, 0);
  for (const r of align)
    for (const c of align) {
      if (reserved[r]![c]) continue;
      for (let dr = -2; dr <= 2; dr++)
        for (let dc = -2; dc <= 2; dc++) {
          matrix[r + dr]![c + dc] = Math.max(Math.abs(dr), Math.abs(dc)) === 2 || (dr === 0 && dc === 0);
          reserved[r + dr]![c + dc] = true;
        }
    }
  for (let i = 8; i < size - 8; i++) {
    matrix[6]![i] = i % 2 === 0;
    matrix[i]![6] = i % 2 === 0;
    reserved[6]![i] = true;
    reserved[i]![6] = true;
  }
  for (let i = 0; i < 9; i++) {
    reserved[8]![i] = true;
    reserved[i]![8] = true;
    if (i < 8) {
      reserved[8]![size - 1 - i] = true;
      reserved[size - 1 - i]![8] = true;
    }
  }
  matrix[size - 8]![8] = true;
  reserved[size - 8]![8] = true;
  let bits = '';
  for (const cw of codewords) bits += cw.toString(2).padStart(8, '0');
  let index = 0;
  let up = true;
  for (let col = size - 1; col > 0; col -= 2) {
    if (col === 6) col--;
    for (let k = 0; k < size; k++) {
      const r = up ? size - 1 - k : k;
      for (const c of [col, col - 1]) {
        if (reserved[r]![c]) continue;
        matrix[r]![c] = bits[index] === '1';
        index++;
      }
    }
    up = !up;
  }
  let best = matrix;
  let bestScore = Infinity;
  for (let mask = 0; mask < 8; mask++) {
    const candidate = applyMask(matrix, reserved, mask, size);
    writeFormat(candidate, size, ec, mask);
    const score = penalty(candidate, size);
    if (score < bestScore) {
      bestScore = score;
      best = candidate;
    }
  }
  return best;
}

function applyMask(matrix: boolean[][], reserved: boolean[][], mask: number, size: number): boolean[][] {
  const out = matrix.map((row) => row.slice());
  for (let r = 0; r < size; r++)
    for (let c = 0; c < size; c++) {
      if (reserved[r]![c]) continue;
      let flip = false;
      switch (mask) {
        case 0: flip = (r + c) % 2 === 0; break;
        case 1: flip = r % 2 === 0; break;
        case 2: flip = c % 3 === 0; break;
        case 3: flip = (r + c) % 3 === 0; break;
        case 4: flip = (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0; break;
        case 5: flip = ((r * c) % 2) + ((r * c) % 3) === 0; break;
        case 6: flip = (((r * c) % 2) + ((r * c) % 3)) % 2 === 0; break;
        default: flip = (((r + c) % 2) + ((r * c) % 3)) % 2 === 0;
      }
      if (flip) out[r]![c] = !out[r]![c];
    }
  return out;
}

function writeFormat(m: boolean[][], size: number, ec: number, mask: number): void {
  const data = ([1, 0, 3, 2][ec]! << 3) | mask;
  let rem = data << 10;
  for (let i = 14; i >= 10; i--) if (rem & (1 << i)) rem ^= 0x537 << (i - 10);
  const format = ((data << 10) | rem) ^ 0x5412;
  for (let i = 0; i < 15; i++) {
    const bit = ((format >> i) & 1) === 1;
    if (i < 6) m[i]![8] = bit;
    else if (i < 8) m[i + 1]![8] = bit;
    else m[8]![14 - i] = bit;
    if (i < 8) m[8]![size - 1 - i] = bit;
    else m[size - 15 + i]![8] = bit;
  }
}

function penalty(m: boolean[][], size: number): number {
  let score = 0;
  for (let r = 0; r < size; r++) {
    let runR = 1;
    let runC = 1;
    for (let c = 1; c < size; c++) {
      runR = m[r]![c] === m[r]![c - 1] ? runR + 1 : 1;
      runC = m[c]![r] === m[c - 1]![r] ? runC + 1 : 1;
      if (runR === 5) score += 3; else if (runR > 5) score++;
      if (runC === 5) score += 3; else if (runC > 5) score++;
    }
  }
  for (let r = 0; r < size - 1; r++)
    for (let c = 0; c < size - 1; c++) {
      const v = m[r]![c];
      if (v === m[r]![c + 1] && v === m[r + 1]![c] && v === m[r + 1]![c + 1]) score += 3;
    }
  let dark = 0;
  for (const row of m) for (const v of row) if (v) dark++;
  score += Math.floor(Math.abs((dark * 100) / (size * size) - 50) / 5) * 10;
  return score;
}
