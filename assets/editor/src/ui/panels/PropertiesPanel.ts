import { h, button, clear, field, slider, colorInput, SWATCHES, icon } from '../dom';
import { first } from '../extensions';
import type { EditorContext } from '../EditorContext';
import type { Editor } from '../Editor';
import type { Layer, TextLayer, ShapeLayer, ImageLayer, QrLayer } from '../../types/document';
import { imageSection } from './props/ImageSection';
import { productSection } from './props/ProductSection';
import { effectsSection } from './props/EffectsSection';
import { arrangeSection } from './props/ArrangeSection';

/**
 * Contextual properties for the current selection. Changes go through
 * updateSelected with a merge key so slider drags collapse into one undo step.
 */
export class PropertiesPanel {
  el: HTMLElement;
  private body: HTMLElement;

  constructor(private ctx: EditorContext) {
    this.body = h('div', { class: 'dsgn-panel__body' });
    this.el = h('aside', { class: 'dsgn-panel dsgn-panel--props', 'aria-label': ctx.t('properties') },
      h('div', { class: 'dsgn-panel__head' }, h('h3', null, ctx.t('properties')), button(ctx.t('close'), { icon: 'close', iconOnly: true, class: 'dsgn-btn--ghost dsgn-mobile-only', onClick: () => ctx.openPanel(null) })),
      this.body,
    );
  }

  private signature = '';

  update(): void {
    if (!this.ctx.isPanelVisible('properties')) return;
    const layers = this.ctx.store.selectedLayers();
    const layer = layers[0];
    const sig = layers.map((l) => l.id).join(',');
    if (sig === this.signature && this.body.contains(document.activeElement) && document.activeElement !== this.body) return;
    this.signature = sig;
    clear(this.body);
    if (!layer) {
      this.el.classList.add('is-empty');
      productSection(this.ctx, this.body);
      return;
    }
    this.el.classList.remove('is-empty');
    this.actions(layer);
    if (layer.type === 'text') this.textControls(layer);
    if (layer.type === 'shape' || layer.type === 'path') this.shapeControls(layer as ShapeLayer);
    if (layer.type === 'image' || layer.type === 'placeholder') imageSection(this.ctx, layer as ImageLayer, this.body);
    if (layer.type === 'qrcode') this.qrControls(layer);
    if (layer.type === 'barcode') this.barcodeControls(layer);
    effectsSection(this.ctx, layer, this.body);
    arrangeSection(this.ctx, layer, this.body);
  }

  private actions(layer: Layer): void {
    const t = this.ctx.t;
    const row = h('div', { class: 'dsgn-actions' },
      button(t('duplicate'), { icon: 'copy', iconOnly: true, onClick: () => this.ctx.duplicateSelected() }),
      button(t('bringForward'), { icon: 'up', iconOnly: true, onClick: () => this.ctx.reorderSelected(1) }),
      button(t('sendBackward'), { icon: 'down', iconOnly: true, onClick: () => this.ctx.reorderSelected(-1) }),
      button(t('flipH'), { icon: 'flipH', iconOnly: true, onClick: () => this.ctx.updateSelected({ flipX: !layer.flipX }, null, 'Flip') }),
      button(t('flipV'), { icon: 'flipV', iconOnly: true, onClick: () => this.ctx.updateSelected({ flipY: !layer.flipY }, null, 'Flip') }),
      button(t('centerH'), { icon: 'centerH', iconOnly: true, onClick: () => this.ctx.alignSelected('centerH') }),
      button(t('centerV'), { icon: 'centerV', iconOnly: true, onClick: () => this.ctx.alignSelected('centerV') }),
      button(layer.locked ? t('unlock') : t('lock'), { icon: layer.locked ? 'lock' : 'unlock', iconOnly: true, onClick: () => this.ctx.updateSelected({ locked: !layer.locked }, null, 'Lock') }),
      button(t('delete'), { icon: 'trash', iconOnly: true, class: 'dsgn-btn--danger', disabled: !layer.removable, onClick: () => this.ctx.removeSelected() }),
    );
    this.body.appendChild(row);
  }

  private textControls(layer: TextLayer): void {
    const t = this.ctx.t;
    const text = h('textarea', { class: 'dsgn-textarea', rows: 3, value: layer.text, maxlength: layer.maxChars > 0 ? layer.maxChars : undefined }) as HTMLTextAreaElement;
    text.value = layer.text;
    text.addEventListener('input', () => this.ctx.updateSelected({ text: text.value } as Partial<Layer>, `text:${layer.id}`, 'Text'));
    this.body.appendChild(field(t('addText'), text));
    const fonts = this.ctx.config.fonts;
    const select = h('select', { class: 'dsgn-select' }) as HTMLSelectElement;
    for (const f of fonts) select.appendChild(h('option', { value: f.family, selected: f.family === layer.fontFamily ? true : undefined, style: { fontFamily: f.family } }, f.family));
    if (!fonts.some((f) => f.family === layer.fontFamily)) select.appendChild(h('option', { value: layer.fontFamily, selected: true }, layer.fontFamily));
    select.addEventListener('change', () => this.ctx.updateSelected({ fontFamily: select.value } as Partial<Layer>, null, 'Font'));
    this.body.appendChild(field(t('font'), select));
    this.body.appendChild(field(t('size'), slider(layer.fontSize, 4, 400, 1, (v, final) => this.ctx.updateSelected({ fontSize: v, height: Math.max(layer.height, v * layer.lineHeight) } as Partial<Layer>, final ? null : `size:${layer.id}`, 'Font size'))));
    const style = h('div', { class: 'dsgn-actions' },
      button(t('bold'), { icon: 'bold', iconOnly: true, pressed: layer.fontWeight >= 600, onClick: () => this.ctx.updateSelected({ fontWeight: layer.fontWeight >= 600 ? 400 : 700 } as Partial<Layer>, null, 'Bold') }),
      button(t('italic'), { icon: 'italic', iconOnly: true, pressed: layer.fontStyle === 'italic', onClick: () => this.ctx.updateSelected({ fontStyle: layer.fontStyle === 'italic' ? 'normal' : 'italic' } as Partial<Layer>, null, 'Italic') }),
      button(t('underline'), { icon: 'underline', iconOnly: true, pressed: layer.underline, onClick: () => this.ctx.updateSelected({ underline: !layer.underline } as Partial<Layer>, null, 'Underline') }),
      button('AA', { pressed: layer.uppercase, class: 'dsgn-btn--text', onClick: () => this.ctx.updateSelected({ uppercase: !layer.uppercase } as Partial<Layer>, null, 'Uppercase') }),
      button(t('align'), { icon: 'alignLeft', iconOnly: true, pressed: layer.align === 'left', onClick: () => this.ctx.updateSelected({ align: 'left' } as Partial<Layer>, null, 'Align') }),
      button(t('align'), { icon: 'alignCenter', iconOnly: true, pressed: layer.align === 'center', onClick: () => this.ctx.updateSelected({ align: 'center' } as Partial<Layer>, null, 'Align') }),
      button(t('align'), { icon: 'alignRight', iconOnly: true, pressed: layer.align === 'right', onClick: () => this.ctx.updateSelected({ align: 'right' } as Partial<Layer>, null, 'Align') }),
    );
    this.body.appendChild(style);
    this.body.appendChild(field(t('color'), colorInput(layer.fill ?? '#000000', (hex, final) => this.ctx.updateSelected({ fill: hex }, final ? null : `fill:${layer.id}`, 'Color'), SWATCHES)));
    const ink = this.inkInfo(layer.fill, 'fill');
    if (ink) this.body.appendChild(ink);
    this.body.appendChild(field(t('stroke'), h('div', { class: 'dsgn-inline' }, colorInput(layer.stroke ?? '#ffffff', (hex, final) => this.ctx.updateSelected({ stroke: hex, strokeWidth: layer.strokeWidth || 1 }, final ? null : `stroke:${layer.id}`, 'Outline')), slider(layer.strokeWidth, 0, 20, 0.5, (v, final) => this.ctx.updateSelected({ strokeWidth: v }, final ? null : `sw:${layer.id}`, 'Outline')))));
    this.body.appendChild(field(t('curve'), slider(layer.curve, -180, 180, 1, (v, final) => this.ctx.updateSelected({ curve: v } as Partial<Layer>, final ? null : `curve:${layer.id}`, 'Curve'))));
    this.body.appendChild(field(t('spacing'), slider(layer.letterSpacing, -5, 40, 0.5, (v, final) => this.ctx.updateSelected({ letterSpacing: v } as Partial<Layer>, final ? null : `ls:${layer.id}`, 'Spacing'))));
    this.body.appendChild(field(t('lineHeight'), slider(layer.lineHeight, 0.6, 3, 0.05, (v, final) => this.ctx.updateSelected({ lineHeight: v } as Partial<Layer>, final ? null : `lh:${layer.id}`, 'Line height'))));
  }

  private shapeControls(layer: ShapeLayer): void {
    const t = this.ctx.t;
    this.body.appendChild(field(t('fill'), colorInput(layer.fill ?? '#2563eb', (hex, final) => this.ctx.updateSelected({ fill: hex }, final ? null : `fill:${layer.id}`, 'Fill'), SWATCHES)));
    const ink = this.inkInfo(layer.fill, 'fill');
    if (ink) this.body.appendChild(ink);
    if (layer.type === 'shape' && layer.shape === 'line') return;
    this.body.appendChild(field(t('stroke'), h('div', { class: 'dsgn-inline' }, colorInput(layer.stroke ?? '#111827', (hex, final) => this.ctx.updateSelected({ stroke: hex, strokeWidth: layer.strokeWidth || 2 }, final ? null : `stroke:${layer.id}`, 'Outline')), slider(layer.strokeWidth, 0, 40, 0.5, (v, final) => this.ctx.updateSelected({ strokeWidth: v }, final ? null : `sw:${layer.id}`, 'Outline')))));
    if (layer.type === 'shape' && layer.shape === 'rect') this.body.appendChild(field('Corner radius', slider(layer.cornerRadius, 0, Math.min(layer.width, layer.height) / 2, 1, (v, final) => this.ctx.updateSelected({ cornerRadius: v } as Partial<Layer>, final ? null : `cr:${layer.id}`, 'Radius'))));
    if (layer.type === 'shape' && (layer.shape === 'polygon' || layer.shape === 'star')) this.body.appendChild(field('Sides', slider(layer.sides, 3, 24, 1, (v, final) => this.ctx.updateSelected({ sides: v } as Partial<Layer>, final ? null : `sides:${layer.id}`, 'Sides'))));
    if (layer.type === 'shape' && layer.shape === 'star') this.body.appendChild(field('Inner radius', slider(layer.innerRadius, 0.1, 0.9, 0.05, (v, final) => this.ctx.updateSelected({ innerRadius: v } as Partial<Layer>, final ? null : `ir:${layer.id}`, 'Inner radius'))));
  }

  private qrControls(layer: QrLayer): void {
    const input = h('input', { type: 'text', class: 'dsgn-input', value: layer.data }) as HTMLInputElement;
    input.addEventListener('input', () => this.ctx.updateSelected({ data: input.value } as Partial<Layer>, `qr:${layer.id}`, 'QR data'));
    this.body.appendChild(field(this.ctx.t('qrData'), input));
    this.body.appendChild(field(this.ctx.t('color'), colorInput(layer.color, (hex, final) => this.ctx.updateSelected({ color: hex } as Partial<Layer>, final ? null : `qrc:${layer.id}`, 'Color'), SWATCHES)));
    const ec = h('select', { class: 'dsgn-select' }) as HTMLSelectElement;
    for (const level of ['L', 'M', 'Q', 'H']) ec.appendChild(h('option', { value: level, selected: level === layer.ecLevel ? true : undefined }, `Error correction ${level}`));
    ec.addEventListener('change', () => this.ctx.updateSelected({ ecLevel: ec.value } as Partial<Layer>, null, 'EC level'));
    this.body.appendChild(field('Error correction', ec));
  }

  private barcodeControls(layer: Layer & { type: 'barcode' }): void {
    const input = h('input', { type: 'text', class: 'dsgn-input', value: layer.data, maxlength: 80 }) as HTMLInputElement;
    input.addEventListener('input', () => this.ctx.updateSelected({ data: input.value } as Partial<Layer>, `bc:${layer.id}`, 'Barcode'));
    this.body.appendChild(field('Barcode data', input));
    this.body.appendChild(field(this.ctx.t('color'), colorInput(layer.color, (hex, final) => this.ctx.updateSelected({ color: hex } as Partial<Layer>, final ? null : `bcc:${layer.id}`, 'Color'), SWATCHES)));
  }

  /** Extension detail under a colour field (for example a print colour readout). */
  private inkInfo(hex: string | undefined, key: 'fill' | 'stroke' | 'color'): HTMLElement | null {
    if (!hex) return null;
    return first((x) => x.colorDetails?.(this.ctx as unknown as Editor, hex, (c) => this.ctx.updateSelected({ [key]: c } as Partial<Layer>, null, 'Color')));
  }
}
