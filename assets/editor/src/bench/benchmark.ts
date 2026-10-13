import type { Editor } from '../ui/Editor';
import { createShape, createText } from '../core/state/LayerFactory';
import { AddLayerCommand, BatchCommand, UpdateLayerCommand } from '../core/history/Command';

export interface BenchResult {
  backend: string;
  hidden: boolean;
  layers: number;
  dragFrames: number;
  avgFrameMs: number;
  maxFrameMs: number;
  fps: number;
  undoMs: number;
  openMs: number;
}

/** Next animation frame, or a short timeout when the tab is hidden and frames are paused. */
function frame(): Promise<void> {
  return new Promise((resolve) => {
    const timer = window.setTimeout(resolve, 100);
    requestAnimationFrame(() => { window.clearTimeout(timer); resolve(); });
  });
}

/**
 * Fills the active view with N layers, simulates a 2 second drag at 60
 * updates per second, and reports frame times. Run from the console:
 *   await Visuaro.benchmark(2000)
 * The CI budget is 16.6 ms average during drag at 500 and 2000 layers.
 */
export async function runBenchmark(editor: Editor, count = 2000): Promise<BenchResult> {
  const store = editor.store;
  const area = editor.activeArea();
  const w = area?.widthPt ?? 300;
  const h = area?.heightPt ?? 300;
  const t0 = performance.now();
  const layers = [];
  for (let i = 0; i < count; i++) {
    const layer = i % 5 === 0 ? createText(`Item ${i}`, 'Arial', 60) : createShape((['rect', 'ellipse', 'star', 'heart'] as const)[i % 4]!, 10 + (i % 7) * 4);
    layer.x = Math.random() * (w - 40);
    layer.y = Math.random() * (h - 40);
    layer.rotation = (i * 37) % 360;
    layer.fill = `hsl(${(i * 47) % 360} 70% 50%)`;
    layers.push(layer);
  }
  store.execute(new BatchCommand(layers.map((l) => new AddLayerCommand(store.activeViewId, l)), 'Benchmark'));
  await frame();
  await frame();
  const openMs = performance.now() - t0;
  editor.renderer.stats();
  const target = layers[Math.floor(layers.length / 2)]!;
  editor.renderer.setProxy(true);
  const frames = 120;
  for (let f = 0; f < frames; f++) {
    store.execute(new UpdateLayerCommand(store.activeViewId, target.id, { x: target.x + f, y: target.y + f / 2 }, 'Move'), `bench:${target.id}`);
    await frame();
  }
  editor.renderer.setProxy(false);
  const stats = editor.renderer.stats();
  const u0 = performance.now();
  store.undo();
  const undoMs = performance.now() - u0;
  store.redo();
  return { backend: editor.renderer.backend, hidden: document.hidden, layers: count, dragFrames: stats.frames, avgFrameMs: Math.round(stats.avgMs * 100) / 100, maxFrameMs: Math.round(stats.maxMs * 100) / 100, fps: stats.avgMs > 0 ? Math.round(Math.min(60, 1000 / stats.avgMs)) : 60, undoMs: Math.round(undoMs * 100) / 100, openMs: Math.round(openMs) };
}
