import { h, button, field, slider, colorInput, SWATCHES } from '../../dom';
import type { EditorContext } from '../../EditorContext';
import type { ImageLayer, Layer, ShapeKind } from '../../../types/document';
import { effectiveDpi } from '../../../engine/preflight/PreflightRunner';
import { isAuthoring } from '../../../core/state/LayerConstraints';
import { MAX_FRAME_ZOOM } from '../../../core/state/PhotoFrame';
import type { Editor } from '../../Editor';

/** Photo frame controls: add or replace the photo, zoom, back to fit. The photo is dragged on the canvas. */
export function frameSection(ctx: EditorContext, layer: ImageLayer, body: HTMLElement): void {
  const t = ctx.t;
  const frames = (ctx as unknown as Editor).frames;
  const probe: Layer = layer;
  if (!frames.canFill(probe)) {
    if (!layer.assetId) body.appendChild(h('p', { class: 'dsgn-hint dsgn-hint--small' }, t('frameNoUploads')));
    return;
  }
  const wrap = h('div', { class: 'dsgn-effect dsgn-frame' }, h('div', { class: 'dsgn-effect__head' }, h('span', null, layer.label || t('photoFrame'))));
  wrap.appendChild(button(layer.assetId ? t('frameReplacePhoto') : t('frameAddPhotoButton'), { icon: 'upload', class: `dsgn-btn--block ${layer.assetId ? '' : 'dsgn-btn--primary'}`, onClick: () => frames.pick(layer.id) }));
  if (layer.assetId && frames.photoOf(layer)) {
    wrap.appendChild(field(t('frameZoom'), slider(Math.round(frames.zoomOf(layer) * 100), 100, MAX_FRAME_ZOOM * 100, 5, (v, final) => frames.setZoom(layer.id, v / 100, final))));
    wrap.appendChild(h('div', { class: 'dsgn-actions' }, button(t('frameFit'), { class: 'dsgn-btn--xs', onClick: () => frames.fit(layer.id) })));
    wrap.appendChild(h('p', { class: 'dsgn-hint dsgn-hint--small' }, t('frameDragHint')));
  }
  body.appendChild(wrap);
}

/** Mask shapes with the string key of their label. */
const MASKS: { kind: ShapeKind | 'none'; label: string }[] = [
  { kind: 'none', label: 'none' }, { kind: 'ellipse', label: 'circle' }, { kind: 'heart', label: 'shape_heart' }, { kind: 'star', label: 'shape_star' }, { kind: 'polygon', label: 'shape_hexagon' }, { kind: 'triangle', label: 'shape_triangle' },
];

/** Image only controls: print quality, crop, mask, corners, border, adjustments. */
export function imageSection(ctx: EditorContext, layer: ImageLayer, body: HTMLElement): void {
  const t = ctx.t;
  const asset = ctx.assets.get(layer.assetId);
  if (asset && asset.format === 'raster') {
    const dpi = Math.round(effectiveDpi(layer, { width: asset.width, height: asset.height, format: 'raster' }));
    const min = ctx.config.config.profile.minDpi;
    const cls = dpi >= 300 ? 'is-good' : dpi >= min ? 'is-warn' : 'is-bad';
    body.appendChild(h('div', { class: `dsgn-dpi ${cls}`, role: 'status' }, h('strong', null, `${dpi} ${t('dpi')}`), h('span', null, dpi >= 300 ? t('dpiGood') : dpi >= min ? t('dpiWarn') : t('dpiBad'))));
  }
  const current = (): ImageLayer => ctx.store.layer(layer.id) as ImageLayer;
  if (layer.frame) {
    frameSection(ctx, layer, body);
  } else {
    cropControls(ctx, layer, body, current);
  }
  // A frame's shape is part of the store's design; staff set it while authoring.
  if (!layer.frame || isAuthoring()) maskControls(ctx, layer, body);
  else body.appendChild(field(t('border'), h('div', { class: 'dsgn-inline' }, colorInput(layer.stroke ?? '#ffffff', (hex, final) => ctx.updateSelected({ stroke: hex, strokeWidth: layer.strokeWidth || 4 }, final ? null : `stroke:${layer.id}`, 'Border'), SWATCHES), slider(layer.strokeWidth, 0, 40, 0.5, (v, final) => ctx.updateSelected({ strokeWidth: v }, final ? null : `sw:${layer.id}`, 'Border')))));
  if (!layer.assetId) return;
  adjustControls(ctx, layer, body, current, asset?.format === 'svg');
}

function cropControls(ctx: EditorContext, layer: ImageLayer, body: HTMLElement, current: () => ImageLayer): void {
  const t = ctx.t;
  // Crop: edges as percentages, plus aspect presets that keep the layer centred.
  const crop = layer.crop ?? { x: 0, y: 0, w: 1, h: 1 };
  const cropWrap = h('div', { class: 'dsgn-effect' }, h('div', { class: 'dsgn-effect__head' }, h('span', null, t('crop'))));
  const setCrop = (c: { x: number; y: number; w: number; h: number }, key: string | null): void => {
    const cl = current();
    const prev = cl.crop ?? { x: 0, y: 0, w: 1, h: 1 };
    // Keep the on canvas scale of the image constant so cropping trims instead of stretching.
    const width = (cl.width / prev.w) * c.w;
    const height = (cl.height / prev.h) * c.h;
    ctx.updateLayer(layer.id, { crop: c, width, height, x: cl.x + (cl.width - width) / 2, y: cl.y + (cl.height - height) / 2 } as Partial<Layer>, key, 'Crop');
  };
  const edge = (label: string, get: () => number, apply: (v: number) => { x: number; y: number; w: number; h: number }): HTMLElement =>
    field(label, slider(Math.round(get() * 100), 0, 90, 1, (v, final) => setCrop(apply(v / 100), final ? null : `crop:${label}:${layer.id}`)));
  cropWrap.append(
    edge(t('left'), () => crop.x, (v) => { const c = current().crop ?? { x: 0, y: 0, w: 1, h: 1 }; const right = c.x + c.w; return { ...c, x: Math.min(v, right - 0.05), w: right - Math.min(v, right - 0.05) }; }),
    edge(t('right'), () => 1 - (crop.x + crop.w), (v) => { const c = current().crop ?? { x: 0, y: 0, w: 1, h: 1 }; return { ...c, w: Math.max(0.05, 1 - v - c.x) }; }),
    edge(t('top'), () => crop.y, (v) => { const c = current().crop ?? { x: 0, y: 0, w: 1, h: 1 }; const bottom = c.y + c.h; return { ...c, y: Math.min(v, bottom - 0.05), h: bottom - Math.min(v, bottom - 0.05) }; }),
    edge(t('bottom'), () => 1 - (crop.y + crop.h), (v) => { const c = current().crop ?? { x: 0, y: 0, w: 1, h: 1 }; return { ...c, h: Math.max(0.05, 1 - v - c.y) }; }),
  );
  const presets = h('div', { class: 'dsgn-actions' });
  for (const [label, ratio] of [['1:1', 1], ['4:5', 0.8], ['16:9', 16 / 9], ['3:2', 1.5]] as [string, number][]) {
    presets.appendChild(button(label, { class: 'dsgn-btn--xs', onClick: () => {
      const a = ctx.assets.get(layer.assetId);
      if (!a) return;
      const full = a.width / a.height;
      const w = ratio >= full ? 1 : ratio / full;
      const hh = ratio >= full ? full / ratio : 1;
      setCrop({ x: (1 - w) / 2, y: (1 - hh) / 2, w, h: hh }, null);
    } }));
  }
  presets.appendChild(button(t('reset'), { class: 'dsgn-btn--xs', onClick: () => setCrop({ x: 0, y: 0, w: 1, h: 1 }, null) }));
  cropWrap.appendChild(presets);
  body.appendChild(cropWrap);
}

function maskControls(ctx: EditorContext, layer: ImageLayer, body: HTMLElement): void {
  const t = ctx.t;
  // Mask and corners
  const masks = h('div', { class: 'dsgn-actions' });
  for (const m of MASKS) masks.appendChild(button(t(m.label), { class: 'dsgn-btn--xs', pressed: (layer.mask ?? 'none') === m.kind, onClick: () => ctx.updateSelected({ mask: m.kind } as Partial<Layer>, null, 'Mask') }));
  body.appendChild(field(t('mask'), masks));
  if (!layer.mask || layer.mask === 'none') body.appendChild(field(t('corners'), slider(layer.cornerRadius ?? 0, 0, Math.min(layer.width, layer.height) / 2, 1, (v, final) => ctx.updateSelected({ cornerRadius: v } as Partial<Layer>, final ? null : `cr:${layer.id}`, 'Corners'))));
  body.appendChild(field(t('border'), h('div', { class: 'dsgn-inline' }, colorInput(layer.stroke ?? '#ffffff', (hex, final) => ctx.updateSelected({ stroke: hex, strokeWidth: layer.strokeWidth || 4 }, final ? null : `stroke:${layer.id}`, 'Border'), SWATCHES), slider(layer.strokeWidth, 0, 40, 0.5, (v, final) => ctx.updateSelected({ strokeWidth: v }, final ? null : `sw:${layer.id}`, 'Border')))));
}

function adjustControls(ctx: EditorContext, layer: ImageLayer, body: HTMLElement, current: () => ImageLayer, svg: boolean): void {
  const t = ctx.t;
  // Adjustments
  const filters = layer.filters ?? {};
  const adj = h('div', { class: 'dsgn-effect' }, h('div', { class: 'dsgn-effect__head' }, h('span', null, t('adjust')), button(t('reset'), { class: 'dsgn-btn--xs', onClick: () => ctx.updateSelected({ filters: {} } as Partial<Layer>, null, 'Reset') })));
  for (const [key, label, min, max] of [['brightness', t('brightness'), -100, 100], ['contrast', t('contrast'), -100, 100], ['saturation', t('saturation'), -100, 100], ['hue', t('hue'), 0, 360], ['grayscale', t('grayscale'), 0, 100], ['sepia', t('sepia'), 0, 100], ['blur', t('blur'), 0, 20], ['invert', t('invert'), 0, 100]] as [string, string, number, number][]) {
    adj.appendChild(field(label, slider(filters[key] ?? 0, min, max, 1, (v, final) => ctx.updateSelected({ filters: { ...(current().filters ?? {}), [key]: v } } as Partial<Layer>, final ? null : `f:${key}:${layer.id}`, label))));
  }
  const looks = h('div', { class: 'dsgn-actions' });
  for (const [label, f] of [[t('lookBw'), { grayscale: 100, contrast: 15 }], [t('lookVintage'), { sepia: 45, contrast: -10, brightness: 5 }], [t('lookPop'), { saturation: 40, contrast: 20 }], [t('lookSoft'), { brightness: 10, contrast: -15 }]] as [string, Record<string, number>][]) {
    looks.appendChild(button(label, { class: 'dsgn-btn--xs', onClick: () => ctx.updateSelected({ filters: f } as Partial<Layer>, null, label) }));
  }
  adj.appendChild(looks);
  body.appendChild(adj);
  if (svg) body.appendChild(field(t('tint'), colorInput(layer.tint ?? '#000000', (hex, final) => ctx.updateSelected({ tint: hex } as Partial<Layer>, final ? null : `tint:${layer.id}`, 'Tint'), SWATCHES)));
}
