import type { ConfigResponse } from '../types/config';
import type { DesignDocument } from '../types/document';
import { h } from './dom';

/** A fresh document with one empty view per print area. */
export function blankDocument(config: ConfigResponse, productId: number, variationId: number): DesignDocument {
  return {
    schemaVersion: 1,
    id: '',
    name: '',
    productId,
    variationId,
    templateId: config.config.template?.id ?? 0,
    dpi: config.config.print_areas[0]?.targetDpi ?? 300,
    colorSpace: 'srgb',
    printMethod: config.config.print_method,
    colorway: '',
    views: config.config.print_areas.map((area) => ({ id: area.viewId, printAreaId: area.key, width: area.widthPt, height: area.heightPt, layers: [] })),
  };
}

/** Forward migration hook. Documents always carry schemaVersion; older versions are upgraded here. */
export function migrateDocument(config: ConfigResponse, doc: DesignDocument): DesignDocument {
  const known = new Set(config.config.print_areas.map((a) => a.viewId));
  const views = doc.views.filter((v) => known.has(v.id));
  for (const area of config.config.print_areas) {
    if (!views.some((v) => v.id === area.viewId)) views.push({ id: area.viewId, printAreaId: area.key, width: area.widthPt, height: area.heightPt, layers: [] });
  }
  return { ...doc, schemaVersion: 1, views };
}

/** Loads the store's fonts (served from this site) through FontFace, repainting when each is ready. */
export function loadFonts(config: ConfigResponse, invalidate: () => void): void {
  for (const font of config.fonts) {
    if (!font.url) continue;
    const face = new FontFace(font.family, `url(${font.url})`, { weight: String(font.weight), style: font.style });
    face.load().then((loaded) => { document.fonts.add(loaded); invalidate(); }).catch(() => undefined);
  }
}

/** Distinct hex colours used by fills, strokes and text across every view. */
export function documentColors(doc: DesignDocument): string[] {
  const colors = new Set<string>();
  for (const view of doc.views) for (const layer of view.layers) {
    for (const key of ['fill', 'stroke', 'color'] as const) {
      const v = (layer as unknown as Record<string, unknown>)[key];
      if (typeof v === 'string' && /^#[0-9a-f]{6}$/i.test(v)) colors.add(v.toLowerCase());
    }
  }
  return Array.from(colors);
}
