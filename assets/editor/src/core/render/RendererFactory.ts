import type { Renderer } from './Renderer';
import { Canvas2dRenderer } from './Canvas2dRenderer';
import { WebGl2Renderer, webgl2Supports } from './gpu/WebGl2Renderer';
import { WebGpuRenderer, webgpuSupports } from './gpu/WebGpuRenderer';
import type { DocumentStore } from '../state/DocumentStore';
import type { Viewport } from './Viewport';
import type { ImageCache } from '../../engine/image/ImageCache';
import type { MockupCompositor } from '../../engine/mockup/MockupCompositor';
import type { PrintAreaDto } from '../../types/config';

export type RendererKind = 'auto' | 'webgpu' | 'webgl2' | 'canvas2d';

export interface RendererDeps {
  areaFor: (viewId: string) => PrintAreaDto | undefined;
  assetUrl: (assetId: string) => string | null;
  /** Label for empty photo frames in the live view (null hides them, as in print). */
  frameHint?: () => string | null;
}

/**
 * Picks WebGPU, then WebGL2, then Canvas2D. Documents that use blend modes
 * the GPU paths cannot express with fixed function blending (hue, color,
 * difference and friends) use Canvas2D, which
 * paints everything exactly.
 */
export async function createRenderer(kind: RendererKind, canvas: HTMLCanvasElement, store: DocumentStore, viewport: Viewport, images: ImageCache, mockup: MockupCompositor, deps: RendererDeps): Promise<Renderer> {
  const modes = new Set<string>();
  for (const view of store.doc.views) for (const layer of view.layers) modes.add(layer.blendMode);
  const gpuOk = Array.from(modes).every((m) => webgl2Supports(m) && webgpuSupports(m));
  // Phones and small tablets: one Canvas 2D surface composites reliably under overlays and sheets,
  // and GPU tiles bring little benefit at those sizes. An explicit backend setting still wins.
  const compact = kind === 'auto' && typeof window !== 'undefined' && window.matchMedia('(max-width: 900px), (pointer: coarse)').matches;
  if (compact) return new Canvas2dRenderer(canvas, store, viewport, images, mockup, deps);
  if (kind !== 'canvas2d' && gpuOk) {
    if ((kind === 'auto' || kind === 'webgpu') && WebGpuRenderer.available()) {
      try {
        const r = new WebGpuRenderer(canvas, store, viewport, images, mockup, deps);
        if (await r.init()) return r;
        r.stop();
      } catch {
        /* fall through */
      }
    }
    if ((kind === 'auto' || kind === 'webgl2' || kind === 'webgpu') && WebGl2Renderer.available()) {
      try {
        return new WebGl2Renderer(canvas, store, viewport, images, mockup, deps);
      } catch {
        /* fall through */
      }
    }
  }
  return new Canvas2dRenderer(canvas, store, viewport, images, mockup, deps);
}
