import type { DesignDocument, Layer } from '../../types/document';
import type { PreflightFinding, PreflightReportDto, PrintAreaDto, PrintMethodProfileDto } from '../../types/config';
import { boundsInside, boundsIntersect, layerBounds } from '../../core/geometry/Matrix';

export interface AssetSize {
  width: number;
  height: number;
  format: 'raster' | 'svg';
}

const MM_TO_PT = 72 / 25.4;

function flatten(layers: Layer[]): Layer[] {
  const out: Layer[] = [];
  for (const layer of layers) {
    out.push(layer);
    if (layer.type === 'group') out.push(...flatten(layer.children));
  }
  return out;
}

/** Client side mirror of the server PreflightEngine, for instant feedback. The server run is authoritative. */
export function runPreflight(doc: DesignDocument, areas: Record<string, PrintAreaDto>, assets: Map<string, AssetSize>, profile: PrintMethodProfileDto, t: (k: string) => string): PreflightReportDto {
  const findings: PreflightFinding[] = [];
  let hasContent = false;
  for (const view of doc.views) {
    const area = areas[view.id];
    const layers = flatten(view.layers).filter((l) => l.type !== 'group' && l.visible);
    if (!area) continue;
    const trim = { x: 0, y: 0, w: area.widthPt, h: area.heightPt };
    const safe = area.safeMm * MM_TO_PT;
    const safeBox = { x: safe, y: safe, w: area.widthPt - 2 * safe, h: area.heightPt - 2 * safe };
    for (const layer of layers) {
      hasContent = true;
      const b = layerBounds(layer);
      if (b.w <= 0.01 || b.h <= 0.01) continue;
      if (!boundsIntersect(b, trim)) {
        findings.push({ code: 'off_canvas', severity: 'blocker', message: t('pfOffCanvas'), viewId: view.id, layerIds: [layer.id], autoFix: { type: 'remove_layer' } });
        continue;
      }
      if (!boundsInside(b, trim)) {
        findings.push({ code: 'crosses_trim', severity: 'warning', message: t('pfCrossesTrim'), viewId: view.id, layerIds: [layer.id], autoFix: { type: 'fit_to_area' } });
      } else if (!boundsInside(b, safeBox)) {
        findings.push({ code: 'outside_safe_zone', severity: 'warning', message: t('pfSafeZone'), viewId: view.id, layerIds: [layer.id], autoFix: { type: 'fit_to_safe' } });
      }
      if (layer.type === 'text') {
        if (layer.text.trim() === '') findings.push({ code: 'empty_text', severity: 'info', message: t('pfEmptyText'), viewId: view.id, layerIds: [layer.id], autoFix: { type: 'remove_layer' } });
        else if (layer.fontSize * layer.scaleY < profile.minTextPt) findings.push({ code: 'text_too_small', severity: 'warning', message: t('pfTextSmall'), viewId: view.id, layerIds: [layer.id], autoFix: { type: 'set', key: 'fontSize', value: profile.minTextPt } });
      }
      if (layer.type === 'image' && layer.frame && !layer.assetId) {
        findings.push({ code: 'frame_empty', severity: 'warning', message: t('pfFrameEmpty'), viewId: view.id, layerIds: [layer.id], autoFix: null });
      } else if (layer.type === 'image' || layer.type === 'placeholder') {
        const asset = assets.get(layer.assetId);
        if (!asset) {
          if (layer.type === 'image') findings.push({ code: 'missing_asset', severity: 'blocker', message: t('pfMissingAsset'), viewId: view.id, layerIds: [layer.id], autoFix: null });
        } else if (asset.format === 'raster' && profile.minDpi > 0) {
          const dpi = effectiveDpi(layer, asset);
          // A photo frame keeps its size, so the fix can only zoom the photo out; at full view it needs a sharper photo.
          const fixable = !(layer.type === 'image' && layer.frame) || (layer.crop ? Math.max(layer.crop.w, layer.crop.h) < 0.99 : false);
          if (dpi < profile.minDpi) findings.push({ code: 'low_dpi', severity: dpi < profile.minDpi / 2 ? 'blocker' : 'warning', message: `${t('pfLowDpi')} ${Math.round(dpi)} DPI${fixable ? '' : `. ${t('frameNeedsSharperPhoto')}`}`, viewId: view.id, layerIds: [layer.id], autoFix: fixable ? { type: 'scale_to_dpi', dpi: profile.minDpi } : null });
        } else if (asset.format === 'raster' && !profile.allowRaster) {
          findings.push({ code: 'raster_not_allowed', severity: 'blocker', message: t('pfRasterNotAllowed'), viewId: view.id, layerIds: [layer.id], autoFix: null });
        }
      }
      if (layer.stroke && layer.strokeWidth > 0 && layer.strokeWidth < profile.minStrokePt) {
        findings.push({ code: 'hairline', severity: 'warning', message: t('pfHairline'), viewId: view.id, layerIds: [layer.id], autoFix: { type: 'set', key: 'strokeWidth', value: profile.minStrokePt } });
      }
    }
  }
  if (!hasContent) findings.push({ code: 'empty_design', severity: 'blocker', message: t('pfEmptyDesign'), viewId: '', layerIds: [], autoFix: null });
  const blockers = findings.filter((f) => f.severity === 'blocker').length;
  return { passed: blockers === 0, blockers, warnings: findings.filter((f) => f.severity === 'warning').length, infos: findings.filter((f) => f.severity === 'info').length, findings };
}

/** Fraction of the source image visible after the crop, per axis (mirrors PreflightEngine::cropFraction). */
export function cropFraction(layer: Layer): { w: number; h: number } {
  const crop = layer.type === 'image' || layer.type === 'placeholder' ? layer.crop : undefined;
  const clamp = (v: number | undefined): number => Math.min(1, Math.max(0.01, typeof v === 'number' && Number.isFinite(v) ? v : 1));
  return { w: clamp(crop?.w), h: clamp(crop?.h) };
}

/** Print resolution of an image layer: only the cropped part of the source fills the placed box. */
export function effectiveDpi(layer: Layer, asset: AssetSize): number {
  const w = layer.width * Math.abs(layer.scaleX);
  const h = layer.height * Math.abs(layer.scaleY);
  if (w <= 0 || h <= 0) return 0;
  const crop = cropFraction(layer);
  return Math.min((asset.width * crop.w) / (w / 72), (asset.height * crop.h) / (h / 72));
}
