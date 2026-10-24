import { h, icon } from '../../dom';
import type { Editor } from '../../Editor';
import type { OptionsBuild } from './common';
import { cmdIcon, labelChip } from './common';
import { scrubField, segmented } from '../../controls/Fields';
import { colorChip } from '../../controls/ColorField';
import { SHAPE_KINDS, shapeIcon } from '../ToolPalette';
import { startersAvailable } from '../../library/StartersPanel';

/** Options for tools that are not editing a selection. */
export function toolOptions(e: Editor, b: OptionsBuild): boolean {
  const t = e.t;
  const ws = e.workspace;
  const tool = ws.s.tool;
  if (tool === 'hand' || tool === 'zoom') {
    b.add(labelChip(t(tool === 'hand' ? 'toolHand' : 'toolZoom'), tool === 'hand' ? 'hand' : 'zoomIn'));
    b.sep();
    const zoom = scrubField(Math.round(e.viewport.zoom * 100), { unit: '%', step: 5, min: 2, max: 4000, label: t('zoom') }, (v) => { e.viewport.zoomAt(v / 100 / e.viewport.zoom, e.viewport.width / 2, e.viewport.height / 2); e.viewportChanged(); });
    b.sync(() => zoom.setValue(Math.round(e.viewport.zoom * 100)));
    b.add(cmdIcon(e, 'view.zoomOut'), zoom, cmdIcon(e, 'view.zoomIn'));
    b.sep();
    b.add(h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm', onClick: () => e.commands.run('view.fit') }, t('fit')), h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm', onClick: () => e.commands.run('view.actual') }, t('actualSize')), h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm', disabled: e.store.selection.length ? undefined : true, onClick: () => e.commands.run('view.selection') }, t('zoomSelection')));
    return true;
  }
  if (tool === 'brush') {
    b.add(labelChip(t('toolBrush'), 'brush'));
    b.sep();
    const chip = colorChip(e, ws.s.foreground, (hex, final) => { ws.set({ foreground: hex }); if (final) ws.pushRecentColor(hex); });
    const size = scrubField(ws.s.brushSize, { label: t('size'), unit: 'pt', step: 1, min: 1, max: 200 }, (v) => ws.set({ brushSize: v }));
    const smooth = scrubField(Math.round(ws.s.brushSmoothing * 100), { label: t('smoothing'), unit: '%', step: 5, min: 0, max: 100 }, (v) => ws.set({ brushSmoothing: v / 100 }));
    b.sync(() => { chip.setValue(ws.s.foreground); size.setValue(ws.s.brushSize); });
    b.add(chip, size, smooth, h('span', { class: 'dsgn-opt__hint' }, t('brushHint')));
    return true;
  }
  if (tool === 'pen') {
    b.add(labelChip(t('toolPen'), 'pen'));
    b.sep();
    const chip = colorChip(e, ws.s.foreground, (hex, final) => { ws.set({ foreground: hex }); if (final) ws.pushRecentColor(hex); });
    const width = scrubField(ws.s.penStroke, { label: t('strokeWidth'), unit: 'pt', step: 0.5, min: 0.5, max: 100 }, (v) => ws.set({ penStroke: v }));
    b.sync(() => chip.setValue(ws.s.foreground));
    b.add(chip, width, h('label', { class: 'dsgn-opt__check' }, h('input', { type: 'checkbox', checked: ws.s.penFill ? true : undefined, onChange: () => ws.toggle('penFill') }), h('span', null, t('fillClosedPaths'))), h('span', { class: 'dsgn-opt__hint' }, t('penHint')));
    return true;
  }
  if (tool === 'shape') {
    b.add(labelChip(t('toolShape'), 'shapes'));
    b.sep();
    const seg = h('div', { class: 'dsgn-seg', role: 'group' }, ...SHAPE_KINDS.map((kind) => h('button', { type: 'button', class: 'dsgn-seg__btn', 'aria-pressed': String(ws.s.shapeKind === kind), 'aria-label': t(`shape_${kind}`), 'data-tip': t(`shape_${kind}`), onClick: () => ws.set({ shapeKind: kind }) }, shapeIcon(kind, 16))));
    const chip = colorChip(e, ws.s.foreground, (hex, final) => { ws.set({ foreground: hex }); if (final) ws.pushRecentColor(hex); });
    b.sync(() => chip.setValue(ws.s.foreground));
    b.add(seg, chip, h('span', { class: 'dsgn-opt__hint' }, t('shapeHint')));
    return true;
  }
  if (tool === 'eyedropper') {
    b.add(labelChip(t('toolEyedropper'), 'eyedropper'));
    b.sep();
    b.add(h('span', { class: 'dsgn-opt__hint' }, t('applyTo')), segmented([{ value: 'fill', icon: 'fillIcon', label: t('fill') }, { value: 'stroke', icon: 'stroke', label: t('stroke') }], ws.s.colorTarget, (v) => ws.set({ colorTarget: v })), h('span', { class: 'dsgn-opt__hint' }, t('hintEyedropper')));
    return true;
  }
  if (tool === 'text' && !e.store.selectedLayers().some((l) => l.type === 'text')) {
    b.add(labelChip(t('toolText'), 'text'));
    b.sep();
    const chip = colorChip(e, ws.s.foreground, (hex, final) => { ws.set({ foreground: hex }); if (final) ws.pushRecentColor(hex); });
    b.add(chip, h('span', { class: 'dsgn-opt__hint' }, t('hintText')), h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm', onClick: () => e.openPanel('text') }, icon('sparkle', 15), h('span', null, t('textStyles'))));
    return true;
  }
  if (tool === 'select' && !e.store.selection.length) {
    b.add(labelChip(t('toolSelect'), 'cursor'));
    b.sep();
    const quick = (label: string, iconName: string, run: () => void): HTMLElement => h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--sm', onClick: run }, icon(iconName, 15), h('span', null, label));
    b.add(quick(t('addText'), 'text', () => e.setTool('text')), quick(t('placeImage'), 'upload', () => e.commands.run('file.place')), quick(t('shapes'), 'shapes', () => e.openPanel('shapes')));
    if (startersAvailable(e)) b.add(quick(t('starters'), 'wand', () => e.openPanel('starters')));
    b.sep();
    b.add(h('span', { class: 'dsgn-opt__hint' }, t('hintSelect')));
    return true;
  }
  return false;
}
