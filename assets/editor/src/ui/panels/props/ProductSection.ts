import { h, icon, colorInput } from '../../dom';
import { collect } from '../../extensions';
import { startersAvailable } from '../../library/StartersPanel';
import type { EditorContext } from '../../EditorContext';
import type { Editor } from '../../Editor';
import { UpdateDocumentCommand } from '../../../core/history/Command';
import { fmtMm, fmtSizeMm, unitLabel } from '../../../core/units';

/** Shown in Properties when nothing is selected: print area facts, product colour, view background and proofing. */
export function productSection(ctx: EditorContext, body: HTMLElement): void {
  const e = ctx as unknown as Editor;
  const t = ctx.t;
  const area = ctx.activeArea();
  const view = ctx.store.view();
  if (area) {
    const profile = ctx.config.config.profile;
    body.appendChild(h('div', { class: 'dsgn-prop-card' },
      h('div', { class: 'dsgn-prop-card__title' }, icon('target', 16), h('strong', null, area.name)),
      h('dl', { class: 'dsgn-facts' },
        h('dt', null, t('size')), h('dd', null, fmtSizeMm(area.widthMm, area.heightMm)),
        h('dt', null, t('resolution')), h('dd', null, `${area.targetDpi} dpi`),
        h('dt', null, t('printMethod')), h('dd', null, profile.label),
        area.bleedMm ? [h('dt', null, t('bleed')), h('dd', null, `${fmtMm(area.bleedMm)} ${unitLabel()}`)] : null,
        area.safeMm ? [h('dt', null, t('safeZone')), h('dd', null, `${fmtMm(area.safeMm)} ${unitLabel()}`)] : null,
      ),
    ));
  }
  const colorways = ctx.config.config.template?.colorways ?? [];
  if (colorways.length) {
    body.appendChild(h('div', { class: 'dsgn-field' }, h('label', null, t('colorway')), h('div', { class: 'dsgn-colorways dsgn-colorways--wrap' }, ...colorways.map((c) => h('button', { type: 'button', role: 'radio', class: 'dsgn-colorways__swatch', 'aria-checked': String(ctx.colorway === c.hex), 'aria-label': c.name, 'data-tip': c.name, style: { background: c.hex }, onClick: () => ctx.setColorway(c.hex) })))));
  }
  if (view) {
    const setBackground = (value: string | undefined): void => {
      const doc = ctx.store.doc;
      ctx.store.execute(new UpdateDocumentCommand({ views: doc.views.map((v) => (v.id === view.id ? { ...v, background: value } : v)) }, 'Background'));
    };
    body.appendChild(h('div', { class: 'dsgn-field' }, h('label', null, t('artboardBackground')), h('div', { class: 'dsgn-inline' },
      colorInput(view.background && view.background !== 'transparent' ? view.background : '#ffffff', (hex) => setBackground(hex)),
      h('button', { type: 'button', class: 'dsgn-btn dsgn-btn--xs', 'aria-pressed': String(!view.background || view.background === 'transparent'), onClick: () => setBackground(undefined) }, t('none')),
    )));
  }
  body.append(...collect((x) => x.productControls?.(e)));
  const quick = h('div', { class: 'dsgn-quick' },
    h('button', { type: 'button', class: 'dsgn-quick__btn', onClick: () => e.setTool('text') }, icon('text', 18), h('span', null, t('addText'))),
    h('button', { type: 'button', class: 'dsgn-quick__btn', onClick: () => e.commands.run('file.place') }, icon('upload', 18), h('span', null, t('placeImage'))),
    startersAvailable(ctx) ? h('button', { type: 'button', class: 'dsgn-quick__btn', onClick: () => ctx.openPanel('starters') }, icon('wand', 18), h('span', null, t('starters'))) : null,
    h('button', { type: 'button', class: 'dsgn-quick__btn', onClick: () => ctx.openPanel('shapes') }, icon('shapes', 18), h('span', null, t('elements'))),
  );
  body.append(h('h4', null, t('quickStart')), quick, h('button', { type: 'button', class: 'dsgn-linkbtn', onClick: () => e.dialogs.shortcuts() }, icon('keyboard', 15), h('span', null, t('shortcuts'))));
}
