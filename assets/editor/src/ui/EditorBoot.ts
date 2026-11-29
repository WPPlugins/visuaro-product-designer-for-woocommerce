import type { Editor } from './Editor';
import { createRenderer } from '../core/render/RendererFactory';
import { extensions } from './extensions';
import { PointerRouter } from '../core/input/PointerRouter';

/**
 * Creates the renderer and wires everything that paints or reacts to the
 * canvas: overlays (guides, tool previews, extension layers, rulers),
 * extension mounts, pointer routing and resize handling that keeps the view
 * centred when panels open or the window changes size.
 */
export async function mountRendering(e: Editor): Promise<void> {
    e.renderer = await createRenderer(e.bootstrap.renderer ?? 'auto', e.canvas, e.store, e.viewport, e.images, e.mockup, { areaFor: (id) => e.areaFor(id), assetUrl: (id) => e.assetUrl(id), frameHint: () => e.frames.hint() });
    e.renderer.overlayPainter = (ctx) => {
      e.shell.rulers.paintGuides(ctx);
      e.tool().overlay?.(ctx);
      for (const x of extensions()) x.overlay?.(e, ctx);
      e.shell.rulers.draw();
    };
    e.renderer.accent = e.bootstrap.primary;
    for (const x of extensions()) x.mount?.(e);
    e.router = new PointerRouter(e.canvas, e);
    e.router.attach();
    e.renderer.start();
    let fitted = false;
    e.resizeObserver = new ResizeObserver(() => {
      const center = e.viewport.screenToDoc(e.viewport.width / 2, e.viewport.height / 2);
      e.renderer.resize();
      if (!fitted) { fitted = true; e.fitViewport(); return; }
      e.viewport.panX = e.viewport.width / 2 - center.x * e.viewport.zoom;
      e.viewport.panY = e.viewport.height / 2 - center.y * e.viewport.zoom;
      e.viewportChanged();
    });
    e.resizeObserver.observe(e.canvas);
    e.renderer.resize();
    e.fitViewport();
}

/** Reacts to document, selection and view changes: dirty state, preflight, pricing, autosave and extension hooks. */
export function handleStoreChange(e: Editor, type: 'document' | 'selection' | 'view'): void {
  if (type === 'document') {
    e.saveState = 'dirty';
    e.interacted = true;
    e.bus.emit('design:changed', { label: 'edit' });
    e.persist.runPreflightLocal();
    e.persist.scheduleQuote(500);
    e.persist.scheduleAutosave();
    for (const x of extensions()) x.documentChanged?.(e);
  }
  if (type === 'selection') {
    e.bus.emit('selection:changed', { ids: e.store.selection });
    if (e.store.selection.length > 0) e.announce(`${e.store.selectedLayers()[0]?.name ?? ''} ${e.t('selected')}`);
  }
  if (type === 'view') {
    e.bus.emit('view:changed', { viewId: e.store.activeViewId });
    e.fitViewport();
  }
  e.refreshUi();
}
