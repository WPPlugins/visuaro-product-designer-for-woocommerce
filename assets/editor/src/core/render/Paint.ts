import type { Layer } from '../../types/document';

/** Fill style for a layer: solid colour or its gradient, built in layer local space. */
export function fillStyleFor(ctx: CanvasRenderingContext2D, layer: Layer): string | CanvasGradient {
  if (!layer.gradient) return layer.fill ?? '#000';
  const g = layer.gradient;
  let gradient: CanvasGradient;
  if (g.type === 'radial') {
    gradient = ctx.createRadialGradient(layer.width / 2, layer.height / 2, 0, layer.width / 2, layer.height / 2, Math.max(layer.width, layer.height) / 2);
  } else {
    const a = (g.angle * Math.PI) / 180;
    const cx = layer.width / 2;
    const cy = layer.height / 2;
    const len = Math.abs(Math.cos(a)) * layer.width + Math.abs(Math.sin(a)) * layer.height;
    gradient = ctx.createLinearGradient(cx - (Math.cos(a) * len) / 2, cy - (Math.sin(a) * len) / 2, cx + (Math.cos(a) * len) / 2, cy + (Math.sin(a) * len) / 2);
  }
  for (const stop of g.stops) gradient.addColorStop(Math.max(0, Math.min(1, stop.offset)), stop.color);
  return gradient;
}

/** Previews up to this size are drawn at twice the size and scaled down, so thin lines and curves get smooth edges. */
export function previewDetail(maxSize: number): number {
  return maxSize <= 1500 ? 2 : 1;
}

/** Scales a finished preview down to its own size. */
export function shrink(source: HTMLCanvasElement, factor: number): HTMLCanvasElement {
  if (factor === 1) return source;
  const out = document.createElement('canvas');
  out.width = Math.max(1, Math.round(source.width / factor));
  out.height = Math.max(1, Math.round(source.height / factor));
  const ctx = out.getContext('2d');
  if (!ctx) return source;
  ctx.imageSmoothingEnabled = true;
  ctx.imageSmoothingQuality = 'high';
  ctx.drawImage(source, 0, 0, out.width, out.height);
  return out;
}
