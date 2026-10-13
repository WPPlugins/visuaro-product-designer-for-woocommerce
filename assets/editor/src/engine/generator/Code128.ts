const PATTERNS = ['212222','222122','222221','121223','121322','131222','122213','122312','132212','221213','221312','231212','112232','122132','122231','113222','123122','123221','223211','221132','221231','213212','223112','312131','311222','321122','321221','312212','322112','322211','212123','212321','232121','111323','131123','131321','112313','132113','132311','211313','231113','231311','112133','112331','132131','113123','113321','133121','313121','211331','231131','213113','213311','213131','311123','311321','331121','312113','312311','332111','314111','221411','431111','111224','111422','121124','121421','141122','141221','112214','112412','122114','122411','142112','142211','241211','221114','413111','241112','134111','111242','121142','121241','114212','124112','124211','411212','421112','421211','212141','214121','412121','111143','111341','131141','114113','114311','411113','411311','113141','114131','311141','411131','211412','211214','211232','2331112'];

/** Code 128 (B with C compression). Returns [bar, space] module pairs or null for unsupported input. */
export function encodeCode128(text: string): [number, number][] | null {
  if (!text || text.length > 80 || /[^\x20-\x7E]/.test(text)) return null;
  const values = [104];
  let i = 0;
  let modeC = false;
  while (i < text.length) {
    let digits = 0;
    while (i + digits < text.length && /\d/.test(text[i + digits]!)) digits++;
    if (digits >= 4) {
      if (!modeC) {
        values.push(99);
        modeC = true;
      }
      for (let p = 0; p < Math.floor(digits / 2); p++) {
        values.push(parseInt(text.slice(i, i + 2), 10));
        i += 2;
      }
      continue;
    }
    if (modeC) {
      values.push(100);
      modeC = false;
    }
    values.push(text.charCodeAt(i) - 32);
    i++;
  }
  let sum = values[0]!;
  for (let k = 1; k < values.length; k++) sum += values[k]! * k;
  values.push(sum % 103, 106);
  const bars: [number, number][] = [];
  for (const v of values) {
    const digits = PATTERNS[v]!.split('');
    for (let d = 0; d < digits.length; d += 2) bars.push([parseInt(digits[d]!, 10), parseInt(digits[d + 1] ?? '0', 10)]);
  }
  return bars;
}
