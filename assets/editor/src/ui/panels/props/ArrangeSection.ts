import { h, button, field } from '../../dom';
import type { EditorContext } from '../../EditorContext';
import type { Layer } from '../../../types/document';

const PT_TO_MM = 25.4 / 72;

/** Size, position, rotation and multi selection alignment and distribution. */
export function arrangeSection(ctx: EditorContext, layer: Layer, body: HTMLElement): void {
  const t = ctx.t;
  const many = ctx.store.selection.length > 1;
  const mm = (pt: number): number => Math.round(pt * PT_TO_MM * 10) / 10;
  const num = (label: string, value: number, onChange: (v: number) => void, step = 0.1): HTMLElement => h('input', { type: 'number', class: 'dsgn-num', value, step, 'aria-label': label, onChange: (e: Event) => { const v = parseFloat((e.target as HTMLInputElement).value); if (!Number.isNaN(v)) onChange(v); } });
  const lockBtn = button(t('lockRatio'), { icon: layer.type === 'text' ? 'lock' : 'unlock', iconOnly: true, class: 'dsgn-btn--ghost', pressed: true });
  let locked = true;
  lockBtn.addEventListener('click', () => { locked = !locked; lockBtn.setAttribute('aria-pressed', String(locked)); });
  const ratio = layer.width / Math.max(1, layer.height);
  body.appendChild(field(t('size'), h('div', { class: 'dsgn-inline dsgn-size' },
    num('W', mm(layer.width * Math.abs(layer.scaleX)), (v) => { const w = (v / PT_TO_MM) / Math.abs(layer.scaleX); ctx.updateSelected(locked ? { width: w, height: w / ratio } : { width: w }, null, 'Width'); }),
    h('span', null, 'x'),
    num('H', mm(layer.height * Math.abs(layer.scaleY)), (v) => { const hh = (v / PT_TO_MM) / Math.abs(layer.scaleY); ctx.updateSelected(locked ? { height: hh, width: hh * ratio } : { height: hh }, null, 'Height'); }),
    h('span', null, 'mm'), lockBtn,
  )));
  body.appendChild(field(t('position'), h('div', { class: 'dsgn-inline dsgn-size' },
    num('X', mm(layer.x), (v) => ctx.updateSelected({ x: v / PT_TO_MM }, null, 'Position')),
    h('span', null, ','),
    num('Y', mm(layer.y), (v) => ctx.updateSelected({ y: v / PT_TO_MM }, null, 'Position')),
    h('span', null, 'mm'),
    num(t('rotation'), Math.round(layer.rotation), (v) => ctx.updateSelected({ rotation: v }, null, 'Rotate'), 1),
    h('span', null, '°'),
  )));
  const align = h('div', { class: 'dsgn-actions' },
    button(t('alignLeft'), { icon: 'alignLeft', iconOnly: true, onClick: () => ctx.alignMultiple('left') }),
    button(t('centerH'), { icon: 'centerH', iconOnly: true, onClick: () => ctx.alignMultiple('centerH') }),
    button(t('alignRight'), { icon: 'alignRight', iconOnly: true, onClick: () => ctx.alignMultiple('right') }),
    button(t('alignTop'), { icon: 'up', iconOnly: true, onClick: () => ctx.alignMultiple('top') }),
    button(t('centerV'), { icon: 'centerV', iconOnly: true, onClick: () => ctx.alignMultiple('centerV') }),
    button(t('alignBottom'), { icon: 'down', iconOnly: true, onClick: () => ctx.alignMultiple('bottom') }),
  );
  if (many) {
    align.append(
      button(t('distributeH'), { class: 'dsgn-btn--xs', onClick: () => ctx.alignMultiple('distributeH') }),
      button(t('distributeV'), { class: 'dsgn-btn--xs', onClick: () => ctx.alignMultiple('distributeV') }),
    );
  }
  body.appendChild(field(many ? t('alignSelection') : t('alignToArea'), align));
}
