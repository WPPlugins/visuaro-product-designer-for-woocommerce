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
