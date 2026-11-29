import { h, icon } from '../../dom';
import { collect } from '../../extensions';
import type { Editor } from '../../Editor';
import type { Layer, TextLayer } from '../../../types/document';
import type { OptionsBuild } from './common';
import { cmdIcon } from './common';
import { scrubField, fontPicker, segmented } from '../../controls/Fields';
import { colorChip } from '../../controls/ColorField';
import { childrenBounds, frameOf, layerBounds, scaleChildren, translatePatch } from '../../../core/geometry/Matrix';
import { BatchCommand, UpdateLayerCommand } from '../../../core/history/Command';
import { isTransformFixed } from '../../../core/state/LayerConstraints';
import { MAX_FRAME_ZOOM } from '../../../core/state/PhotoFrame';
import { mmToUnit, ptToUnit, scrubStep, unitDigits, unitLabel, unitToPt } from '../../../core/units';

const TYPE_ICON: Record<string, string> = { text: 'text', image: 'image', placeholder: 'image', shape: 'shapes', path: 'pen', qrcode: 'qr', barcode: 'qr', group: 'group', field: 'text' };
const WEIGHTS = [[100, 'Thin'], [300, 'Light'], [400, 'Regular'], [500, 'Medium'], [600, 'Semibold'], [700, 'Bold'], [800, 'Extra bold'], [900, 'Black']] as const;

/** Contextual controls for the current selection: transform, then type specific options, then opacity and arrange. */
export function selectionOptions(e: Editor, b: OptionsBuild): void {
  const t = e.t;
  const layers = e.store.selectedLayers();
  const first = layers[0];
  if (!first) return;
  const live = (): Layer | undefined => e.store.layer(first.id);
  const many = layers.length > 1;
  b.add(h('span', { class: 'dsgn-opt__label' }, icon(many ? 'layers' : TYPE_ICON[first.type] ?? 'more', 15), h('span', null, many ? `${layers.length} ${t('layersSelected')}` : first.name || first.type)));
  b.sep();
  // Transform in the store's measurement unit
  const box = (): { x: number; y: number; w: number; h: number } => childrenBounds(e.store.selectedLayers()) ?? { x: 0, y: 0, w: 0, h: 0 };
  const moveTo = (axis: 'x' | 'y', value: number, final: boolean): void => {
    const current = box();
    const delta = unitToPt(value) - current[axis];
    const commands = e.store.selectedLayers().filter((l) => !isTransformFixed(l)).map((l) => new UpdateLayerCommand(e.store.viewIdOf(l.id) ?? e.store.activeViewId, l.id, translatePatch(l, axis === 'x' ? delta : 0, axis === 'y' ? delta : 0), 'Move'));
    if (commands.length) e.store.execute(new BatchCommand(commands, 'Move'), final ? null : 'opt-move');
    if (final) e.store.seal();
  };
  const x = scrubField(ptToUnit(box().x), { label: 'X', unit: unitLabel(), step: scrubStep(), precision: unitDigits(), title: t('positionX') }, (v, f) => moveTo('x', v, f));
  const y = scrubField(ptToUnit(box().y), { label: 'Y', unit: unitLabel(), step: scrubStep(), precision: unitDigits(), title: t('positionY') }, (v, f) => moveTo('y', v, f));
  b.add(x, y);
  b.sync(() => { const bx = box(); x.setValue(ptToUnit(bx.x)); y.setValue(ptToUnit(bx.y)); });
  if (!many) {
    let linked = first.type === 'image' || first.type === 'text' || first.type === 'group' || first.type === 'qrcode';
    const resize = (dim: 'w' | 'h', value: number, final: boolean): void => {
      const layer = live();
      if (!layer || isTransformFixed(layer)) return;
      const f = frameOf(layer);
      const ratio = f.width / Math.max(0.0001, f.height);
      const wPt = dim === 'w' ? unitToPt(value) : linked ? unitToPt(value) * ratio : f.width;
      const hPt = dim === 'h' ? unitToPt(value) : linked ? unitToPt(value) / ratio : f.height;
      const patch: Partial<Layer> = layer.type === 'group'
        ? ({ children: scaleChildren(layer.children, { x: f.x, y: f.y, w: f.width, h: f.height }, { x: f.x, y: f.y, w: wPt, h: hPt }) } as Partial<Layer>)
        : { width: wPt / Math.abs(layer.scaleX), height: hPt / Math.abs(layer.scaleY), x: layer.x + (layer.width - wPt) / 2, y: layer.y + (layer.height - hPt) / 2 };
      if (layer.type === 'text' && linked) (patch as Partial<TextLayer>).fontSize = Math.max(1, Math.round(layer.fontSize * (wPt / f.width) * 10) / 10);
      e.updateLayer(layer.id, patch, final ? null : 'opt-size', 'Resize');
    };
    const w = scrubField(ptToUnit(frameOf(first).width), { label: 'W', unit: unitLabel(), step: scrubStep(), precision: unitDigits(), min: mmToUnit(0.5), title: t('width') }, (v, f) => resize('w', v, f));
    const hh = scrubField(ptToUnit(frameOf(first).height), { label: 'H', unit: unitLabel(), step: scrubStep(), precision: unitDigits(), min: mmToUnit(0.5), title: t('height') }, (v, f) => resize('h', v, f));
    const link = h('button', { type: 'button', class: 'dsgn-iconbtn dsgn-iconbtn--xs', 'aria-pressed': String(linked), 'aria-label': t('lockRatio'), 'data-tip': t('lockRatio'), onClick: () => { linked = !linked; link.setAttribute('aria-pressed', String(linked)); } }, icon('link', 14));
    b.add(w, link, hh);
    b.sync(() => { const l = live(); if (l) { const f = frameOf(l); w.setValue(ptToUnit(f.width)); hh.setValue(ptToUnit(f.height)); } });
    if (first.type !== 'group') {
      const angle = scrubField(first.rotation, { icon: 'rotateCw', unit: '°', step: 1, min: -180, max: 180, title: t('rotation') }, (v, f) => e.updateLayer(first.id, { rotation: v }, f ? null : 'opt-rot', 'Rotate'));
      b.sync(() => angle.setValue(live()?.rotation ?? 0));
      b.add(angle);
    }
  }
  b.sep();
  if (!many && first.type === 'text') textOptions(e, b, first);
  if (!many && (first.type === 'shape' || first.type === 'path')) {
    const fill = colorChip(e, first.fill && first.fill !== 'transparent' ? first.fill : '#ffffff', (hex, final) => e.updateLayer(first.id, { fill: hex, gradient: undefined }, final ? null : 'opt-fill', 'Fill'), { label: t('fill'), empty: !first.fill || first.fill === 'transparent' });
    const stroke = colorChip(e, first.stroke ?? '#111827', (hex, final) => e.updateLayer(first.id, { stroke: hex, strokeWidth: live()?.strokeWidth || 2 }, final ? null : 'opt-stroke', 'Stroke'), { label: t('stroke'), empty: !first.stroke || !first.strokeWidth });
    const sw = scrubField(first.strokeWidth, { icon: 'stroke', unit: 'pt', step: 0.5, min: 0, max: 200, title: t('strokeWidth') }, (v, f) => e.updateLayer(first.id, { strokeWidth: v }, f ? null : 'opt-sw', 'Stroke'));
    b.sync(() => { const l = live(); if (l) sw.setValue(l.strokeWidth); });
    b.add(fill, stroke, sw);
    if (first.type === 'shape' && first.shape === 'rect') {
      const radius = scrubField(ptToUnit(first.cornerRadius), { label: t('radiusShort'), unit: unitLabel(), step: scrubStep(), min: 0, precision: unitDigits(), title: t('corners') }, (v, f) => e.updateLayer(first.id, { cornerRadius: unitToPt(v) } as Partial<Layer>, f ? null : 'opt-r', 'Corners'));
      b.add(radius);
    }
    b.sep();
  }
  if (!many && first.type === 'image' && first.frame && e.frames.canFill(first)) {
    // Photo frame: the photo changes and moves inside; the frame stays put.
    b.add(h('button', { type: 'button', class: `dsgn-btn dsgn-btn--sm ${first.assetId ? '' : 'dsgn-btn--primary'}`, onClick: () => e.frames.pick(first.id) }, icon('upload', 15), h('span', null, first.assetId ? t('frameReplacePhoto') : t('frameAddPhotoButton'))));
    if (first.assetId) {
      const zoom = scrubField(Math.round(e.frames.zoomOf(first) * 100), { icon: 'zoomIn', unit: '%', step: 5, min: 100, max: MAX_FRAME_ZOOM * 100, title: t('frameZoom') }, (v, f) => e.frames.setZoom(first.id, v / 100, f));
      b.sync(() => { const l = live(); if (l && l.type === 'image') zoom.setValue(Math.round(e.frames.zoomOf(l) * 100)); });
      b.add(zoom, h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm', onClick: () => e.frames.fit(first.id) }, h('span', null, t('frameFit'))));
    }
    b.sep();
  } else if (!many && (first.type === 'image' || first.type === 'placeholder')) {
    b.add(h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm', onClick: () => e.commands.run('object.replaceImage') }, icon('image', 15), h('span', null, t('replaceImage'))));
    for (const el of collect((x) => x.imageButtons?.(e))) b.add(el);
    b.sep();
  }
  if (!many && (first.type === 'qrcode' || first.type === 'barcode')) {
    b.add(colorChip(e, first.color, (hex, final) => e.updateLayer(first.id, { color: hex } as Partial<Layer>, final ? null : 'opt-c', 'Color'), { label: t('color') }));
    b.sep();
  }
  if (first.type === 'group' && !many) {
    b.add(h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm', onClick: () => e.commands.run('object.ungroup') }, icon('group', 15), h('span', null, t('ungroup'))));
    b.sep();
  }
  if (many) {
    b.add(h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm', onClick: () => e.commands.run('object.group') }, icon('group', 15), h('span', null, t('group'))));
    b.sep();
  }
  const opacity = scrubField(Math.round(first.opacity * 100), { label: t('opacityShort'), unit: '%', step: 1, min: 0, max: 100, title: t('opacity') }, (v, f) => e.updateSelected({ opacity: v / 100 }, f ? null : 'opt-op', 'Opacity'));
  b.sync(() => opacity.setValue(Math.round((live()?.opacity ?? 1) * 100)));
  b.add(opacity);
  b.sep();
  b.add(cmdIcon(e, 'object.alignLeft'), cmdIcon(e, 'object.alignCenterH'), cmdIcon(e, 'object.alignRight'), cmdIcon(e, 'object.alignTop'), cmdIcon(e, 'object.alignCenterV'), cmdIcon(e, 'object.alignBottom'));
  if (layers.length > 2) b.add(cmdIcon(e, 'object.distributeH'), cmdIcon(e, 'object.distributeV'));
  b.sep();
  b.add(cmdIcon(e, 'object.flipH'), cmdIcon(e, 'object.flipV'), cmdIcon(e, 'object.forward'), cmdIcon(e, 'object.backward'), cmdIcon(e, 'object.lock', first.locked ? 'lock' : 'unlock'), cmdIcon(e, 'edit.delete'));
  void layerBounds;
}

function textOptions(e: Editor, b: OptionsBuild, layer: TextLayer): void {
  const t = e.t;
  const fonts = Array.from(new Set(e.config.fonts.map((f) => f.family)));
  const live = (): TextLayer | undefined => e.store.layer(layer.id) as TextLayer | undefined;
  let before: string | null = null;
  const picker = fontPicker(layer.fontFamily, fonts, e.workspace.s.recentFonts, { search: t('searchFonts'), recent: t('recentFonts'), all: t('allFonts') },
    (family) => { if (before !== null) e.store.undo(); before = null; e.updateLayer(layer.id, { fontFamily: family } as Partial<Layer>, null, 'Font'); e.workspace.pushRecentFont(family); },
    (family) => {
      if (family === null) { if (before !== null) { e.store.undo(); before = null; } return; }
      if (before !== null) e.store.undo();
      before = live()?.fontFamily ?? layer.fontFamily;
      e.updateLayer(layer.id, { fontFamily: family } as Partial<Layer>, null, 'Font preview');
    });
  const weight = h('select', { class: 'dsgn-select dsgn-select--sm', 'aria-label': t('fontWeight') }) as HTMLSelectElement;
  for (const [value, name] of WEIGHTS) weight.appendChild(h('option', { value: String(value), selected: layer.fontWeight === value ? true : undefined }, name));
  weight.addEventListener('change', () => e.updateLayer(layer.id, { fontWeight: Number(weight.value) } as Partial<Layer>, null, 'Font weight'));
  const size = scrubField(layer.fontSize, { label: t('sizeShort'), unit: 'pt', step: 1, min: 1, max: 2000, precision: 1, title: t('size') }, (v, f) => e.updateLayer(layer.id, { fontSize: v } as Partial<Layer>, f ? null : 'opt-fs', 'Font size'));
  const color = colorChip(e, layer.fill ?? '#000000', (hex, final) => e.updateLayer(layer.id, { fill: hex, gradient: undefined }, final ? null : 'opt-tc', 'Text colour'), { label: t('color') });
  const tracking = scrubField(layer.letterSpacing, { label: 'VA', step: 0.5, min: -50, max: 200, precision: 1, title: t('spacing') }, (v, f) => e.updateLayer(layer.id, { letterSpacing: v } as Partial<Layer>, f ? null : 'opt-ls', 'Tracking'));
  const leading = scrubField(layer.lineHeight, { label: t('leadingShort'), step: 0.05, min: 0.5, max: 5, precision: 2, title: t('lineHeight') }, (v, f) => e.updateLayer(layer.id, { lineHeight: v } as Partial<Layer>, f ? null : 'opt-lh', 'Leading'));
  b.sync(() => { const l = live(); if (!l) return; picker.setValue(l.fontFamily); size.setValue(l.fontSize); color.setValue(l.fill ?? '#000000'); tracking.setValue(l.letterSpacing); leading.setValue(l.lineHeight); weight.value = String(l.fontWeight); });
  b.add(picker, weight, size, color);
  b.add(cmdIcon(e, 'type.bold'), cmdIcon(e, 'type.italic'), cmdIcon(e, 'type.underline'));
  b.add(segmented([{ value: 'left', icon: 'alignLeft', label: t('textLeft') }, { value: 'center', icon: 'alignCenter', label: t('textCenter') }, { value: 'right', icon: 'alignRight', label: t('textRight') }], layer.align === 'justify' ? null : layer.align, (v) => e.studio.alignText(v)));
  b.add(tracking, leading);
  b.sep();
}
