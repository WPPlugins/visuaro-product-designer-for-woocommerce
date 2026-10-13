import { fillStyleFor } from '../../core/render/Paint';
import type { TextLayer, FieldLayer } from '../../types/document';

export interface TextLayout {
  lines: string[];
  lineHeight: number;
  fontSize: number;
}

export function fontString(layer: Pick<TextLayer, 'fontStyle' | 'fontWeight' | 'fontFamily'>, size: number): string {
  const family = /[\s"']/.test(layer.fontFamily) ? `"${layer.fontFamily.replace(/"/g, '')}"` : layer.fontFamily;
  return `${layer.fontStyle} ${layer.fontWeight} ${size}px ${family}, sans-serif`;
}

function measure(ctx: CanvasRenderingContext2D, text: string, spacing: number): number {
  return ctx.measureText(text).width + Math.max(0, text.length - 1) * spacing;
}

/**
 * Greedy word wrap on the layer width with explicit newlines honoured. Same
 * algorithm as the server TextLayout so print files match the preview.
 */
export function layoutText(ctx: CanvasRenderingContext2D, layer: TextLayer): TextLayout {
  const text = layer.uppercase ? layer.text.toUpperCase() : layer.text;
  let fontSize = Math.max(1, layer.fontSize);
  let lineHeight = fontSize * layer.lineHeight;
  ctx.font = fontString(layer, fontSize);
  const maxWidth = Math.max(1, layer.width);
  const lines: string[] = [];
  for (const paragraph of text.split(/\r\n|\r|\n/)) {
    const words = paragraph.split(/(\s+)/).filter((w) => w.length > 0);
    let current = '';
    for (const word of words) {
      const candidate = current + word;
      if (current !== '' && measure(ctx, candidate.trimEnd(), layer.letterSpacing) > maxWidth && word.trim() !== '') {
        lines.push(current.trimEnd());
        current = word.trimStart();
      } else {
        current = candidate;
      }
    }
    lines.push(current.trimEnd());
  }
  if (layer.autoFit) {
    let widest = 0;
    for (const line of lines) widest = Math.max(widest, measure(ctx, line, layer.letterSpacing));
    const scale = Math.min(1, maxWidth / Math.max(1, widest), Math.max(1, layer.height) / Math.max(1, lines.length * lineHeight));
    if (scale < 1) {
      fontSize *= scale;
      lineHeight *= scale;
    }
  }
  return { lines, lineHeight, fontSize };
}

export function drawText(ctx: CanvasRenderingContext2D, layer: TextLayer): void {
  if (layer.curve !== 0) {
    drawCurvedText(ctx, layer);
    return;
  }
  const layout = layoutText(ctx, layer);
  ctx.font = fontString(layer, layout.fontSize);
  ctx.textBaseline = 'alphabetic';
  ctx.fillStyle = fillStyleFor(ctx, layer);
  if ('letterSpacing' in ctx) (ctx as CanvasRenderingContext2D & { letterSpacing: string }).letterSpacing = `${layer.letterSpacing}px`;
  let y = layout.fontSize * 0.8 + (layout.lineHeight - layout.fontSize) / 2;
  for (const line of layout.lines) {
    const width = measure(ctx, line, 0);
    const x = layer.align === 'center' ? (layer.width - width) / 2 : layer.align === 'right' ? layer.width - width : 0;
    if (layer.stroke && layer.strokeWidth > 0) {
      ctx.lineWidth = layer.strokeWidth;
      ctx.strokeStyle = layer.stroke;
      ctx.lineJoin = 'round';
      ctx.strokeText(line, x, y);
    }
    ctx.fillText(line, x, y);
    if (layer.underline) {
      ctx.fillRect(x, y + layout.fontSize * 0.08, width, Math.max(1, layout.fontSize / 14));
    }
    y += layout.lineHeight;
  }
  if ('letterSpacing' in ctx) (ctx as CanvasRenderingContext2D & { letterSpacing: string }).letterSpacing = '0px';
}

/** Text along an arc. curve is the total sweep in degrees; positive bends downward. */
export function drawCurvedText(ctx: CanvasRenderingContext2D, layer: TextLayer): void {
  const text = (layer.uppercase ? layer.text.toUpperCase() : layer.text).replace(/\s+/g, ' ');
  const fontSize = layer.fontSize;
  ctx.font = fontString(layer, fontSize);
  ctx.textBaseline = 'middle';
  ctx.textAlign = 'center';
  ctx.fillStyle = layer.fill ?? '#000';
  const sweep = (Math.max(-360, Math.min(360, layer.curve)) * Math.PI) / 180;
  const widths = Array.from(text).map((ch) => ctx.measureText(ch).width + layer.letterSpacing);
  const total = widths.reduce((a, b) => a + b, 0);
  const radius = Math.abs(sweep) < 0.001 ? 1e9 : total / Math.abs(sweep);
  const cx = layer.width / 2;
  const cy = sweep > 0 ? fontSize / 2 + radius : layer.height - fontSize / 2 - radius;
  let angle = -Math.abs(sweep) / 2;
  Array.from(text).forEach((ch, i) => {
    const half = widths[i]! / (2 * radius);
    const a = angle + half;
    ctx.save();
    if (sweep > 0) {
      ctx.translate(cx + radius * Math.sin(a), cy - radius * Math.cos(a));
      ctx.rotate(a);
    } else {
      ctx.translate(cx + radius * Math.sin(a), cy + radius * Math.cos(a));
      ctx.rotate(-a);
    }
    ctx.fillText(ch, 0, 0);
    ctx.restore();
    angle += widths[i]! / radius;
  });
  ctx.textAlign = 'left';
}

export function drawField(ctx: CanvasRenderingContext2D, layer: FieldLayer): void {
  drawText(ctx, {
    ...layer,
    type: 'text',
    text: layer.value || layer.label,
    fontWeight: 400,
    fontStyle: 'normal',
    align: 'center',
    lineHeight: 1.2,
    letterSpacing: 0,
    underline: false,
    uppercase: false,
    curve: 0,
    autoFit: true,
    maxChars: 0,
  });
}

let measureCtx: CanvasRenderingContext2D | null = null;

/** Height in points the layer needs to show all of its wrapped lines. */
export function requiredTextHeight(layer: TextLayer): number {
  if (!measureCtx) measureCtx = document.createElement('canvas').getContext('2d');
  if (!measureCtx) return layer.height;
  if (layer.curve !== 0) return layer.height;
  const layout = layoutText(measureCtx, layer);
  return Math.max(layout.fontSize * layer.lineHeight, layout.lines.length * layout.lineHeight);
}

/**
 * Shrinks a single line text layer until it fits its width on one line, then
 * sets the height it needs. Used for ready made layouts, whose font sizes are
 * estimates that a wide font or heavy weight can push onto a second line.
 */
export function fitOneLine(layer: TextLayer): void {
  if (!measureCtx) measureCtx = document.createElement('canvas').getContext('2d');
  if (!measureCtx || layer.curve !== 0 || /\r|\n/.test(layer.text)) return;
  while (layer.fontSize > 4 && layoutText(measureCtx, layer).lines.length > 1) layer.fontSize *= 0.95;
  layer.height = requiredTextHeight(layer);
}
