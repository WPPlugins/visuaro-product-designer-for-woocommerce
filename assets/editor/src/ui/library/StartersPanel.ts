import { h } from '../dom';
import type { EditorContext } from '../EditorContext';
import { STARTERS, starterGroup } from './Starters';
import { paintLayer } from '../../core/render/LayerPainter';
import { extensions } from '../extensions';
import type { Editor } from '../Editor';

/** Grid of design starters with live previews rendered from their layers. */
export function startersPanel(ctx: EditorContext, body: HTMLElement): void {
  const t = ctx.t;
  const font = ctx.config.fonts[0]?.family ?? 'Arial';
  // Store authored designs (Visuaro Pro) come before the built-in layouts.
  for (const x of extensions()) x.starters?.(ctx as unknown as Editor, body);
  body.appendChild(h('p', { class: 'dsgn-hint dsgn-hint--small' }, t('startersHint')));
  const grid = h('div', { class: 'dsgn-grid dsgn-grid--starters' });
  for (const starter of STARTERS) {
    const preview = document.createElement('canvas');
    preview.width = 240;
    preview.height = 240;
    const c = preview.getContext('2d');
    if (c) {
      c.fillStyle = '#f4f5f7';
      c.fillRect(0, 0, 240, 240);
      for (const layer of starter.build(240, 240, font, '#111827')) paintLayer(c, layer, { images: ctx.images, assetUrl: (id) => ctx.assetUrl(id), proxy: false });
    }
    grid.appendChild(h('button', { type: 'button', class: 'dsgn-tile dsgn-tile--starter', 'aria-label': t(starter.labelKey), onClick: () => {
      const area = ctx.activeArea();
      const w = area?.widthPt ?? 300;
      const hgt = area?.heightPt ?? 300;
      const ink = (ctx as unknown as { workspace: { s: { foreground: string } } }).workspace.s.foreground;
      const group = starterGroup(starter, t(starter.labelKey), w, hgt, font, ink);
      ctx.addLayer(group, true);
    } }, preview, h('span', { class: 'dsgn-tile__caption' }, t(starter.labelKey))));
  }
  body.appendChild(grid);
}
