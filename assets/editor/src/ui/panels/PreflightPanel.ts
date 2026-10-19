import { h, button, clear, icon } from '../dom';
import type { EditorContext } from '../EditorContext';

/** Print check results with jump-to-object and one click fixes. */
export class PreflightPanel {
  el: HTMLElement;
  private body: HTMLElement;

  constructor(private ctx: EditorContext) {
    this.body = h('div', { class: 'dsgn-panel__body' });
    this.el = h('aside', { class: 'dsgn-panel dsgn-panel--preflight', 'aria-live': 'polite' },
      h('div', { class: 'dsgn-panel__head' }, h('h3', null, ctx.t('preflight')), button(ctx.t('close'), { icon: 'close', iconOnly: true, class: 'dsgn-btn--ghost', onClick: () => ctx.openPanel(null) })),
      this.body,
    );
  }

  update(): void {
    if (!this.ctx.isPanelVisible('preflight')) return;
    clear(this.body);
    const report = this.ctx.preflight;
    if (!report) {
      this.body.appendChild(h('p', { class: 'dsgn-hint' }, '...'));
      return;
    }
    this.body.appendChild(h('div', { class: `dsgn-pf-summary ${report.passed ? 'is-ok' : 'is-bad'}` }, icon(report.passed ? 'check' : 'warning', 20), h('span', null, report.passed ? this.ctx.t('preflightOk') : this.ctx.t('preflightIssues'))));
    for (const finding of report.findings) {
      const item = h('div', { class: `dsgn-pf-item dsgn-pf-item--${finding.severity}` },
        h('span', { class: 'dsgn-pf-item__dot', 'aria-label': finding.severity }),
        h('div', { class: 'dsgn-pf-item__text' }, finding.message),
        h('div', { class: 'dsgn-pf-item__actions' },
          finding.layerIds.length ? button(this.ctx.t('show'), { class: 'dsgn-btn--xs', onClick: () => { if (finding.viewId) this.ctx.store.setActiveView(finding.viewId); this.ctx.store.select(finding.layerIds); } }) : null,
          finding.autoFix ? button(this.ctx.t('fix'), { class: 'dsgn-btn--xs dsgn-btn--primary', onClick: () => this.ctx.applyAutoFix(finding) }) : null,
        ),
      );
      this.body.appendChild(item);
    }
  }
}
