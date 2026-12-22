import { h, icon } from '../dom';
import type { Editor } from '../Editor';
import { formatKeys } from '../commands/CommandRegistry';
import { extensions } from '../extensions';

/** Modal dialogs: keyboard shortcuts, tips, about and the saved designs browser. */
export class Dialogs {
  constructor(private e: Editor) {}

  /** Shows a dialog and returns the function that closes it. */
  open(title: string, body: HTMLElement, wide = false): () => void {
    const prev = document.activeElement as HTMLElement | null;
    const closeBtn = h('button', { type: 'button', class: 'dsgn-iconbtn', 'aria-label': this.e.t('close') }, icon('close', 18));
    const box = h('div', { class: `dsgn-dialog__box ${wide ? 'is-wide' : ''}`, role: 'dialog', 'aria-modal': 'true', 'aria-label': title }, h('div', { class: 'dsgn-dialog__head' }, h('h2', null, title), closeBtn), h('div', { class: 'dsgn-dialog__body' }, body));
    const overlay = h('div', { class: 'dsgn-dialog' }, box);
    const close = (): void => {
      overlay.remove();
      window.removeEventListener('keydown', onKey, true);
      prev?.focus();
    };
    const onKey = (ev: KeyboardEvent): void => {
      if (ev.key === 'Escape') { ev.stopPropagation(); ev.preventDefault(); close(); }
    };
    closeBtn.addEventListener('click', close);
    overlay.addEventListener('pointerdown', (ev) => { if (ev.target === overlay) close(); });
    window.addEventListener('keydown', onKey, true);
    this.e.rootEl.appendChild(overlay);
    closeBtn.focus();
    return close;
  }

  shortcuts(): void {
    const t = this.e.t;
    const groups: [string, string[]][] = [['menuFile', ['file.save', 'file.saveCopy', 'file.open', 'file.place', 'file.cart']], ['menuEdit', ['edit.undo', 'edit.redo', 'edit.cut', 'edit.copy', 'edit.paste', 'edit.pasteInPlace', 'edit.duplicate', 'edit.delete', 'edit.palette']], ['tools', ['tool.select', 'tool.hand', 'tool.zoom', 'tool.text', 'tool.shape', 'tool.cycleShape', 'tool.pen', 'tool.brush', 'tool.eyedropper', 'color.swap', 'color.reset']], ['menuObject', ['object.group', 'object.ungroup', 'object.front', 'object.forward', 'object.backward', 'object.back', 'object.flipH', 'object.flipV', 'object.lock', 'object.hide']], ['menuType', ['type.bold', 'type.italic', 'type.underline', 'type.uppercase', 'type.left', 'type.center', 'type.right', 'type.bigger', 'type.smaller']], ['menuView', ['view.zoomIn', 'view.zoomOut', 'view.fit', 'view.actual', 'view.selection', 'view.rulers', 'view.grid', 'view.guides', 'view.snap', 'view.mockup', 'view.panels', 'view.fullscreen']], ['menuSelect', ['select.all', 'select.none', 'select.next', 'select.prev']]];
    for (const x of extensions()) for (const [key, ids] of Object.entries(x.shortcuts ?? {})) groups.find((g) => g[0] === key)?.[1].push(...ids);
    const grid = h('div', { class: 'dsgn-keys' });
    for (const [labelKey, ids] of groups) {
      const list = h('dl', { class: 'dsgn-keys__list' });
      for (const id of ids) {
        const c = this.e.commands.get(id);
        if (!c?.keys) continue;
        list.append(h('dt', null, c.label), h('dd', null, h('kbd', null, formatKeys(c.keys))));
      }
      grid.appendChild(h('section', { class: 'dsgn-keys__group' }, h('h3', null, t(labelKey)), list));
    }
    const gestures: [string, string][] = [[t('gesturePan'), 'Space + drag'], [t('gestureZoom'), `${formatKeys('Mod+Z').replace('Z', '')} + scroll`], [t('gestureDuplicate'), 'Alt + drag'], [t('gestureConstrain'), 'Shift + drag'], [t('gestureCenter'), 'Alt + resize'], [t('gestureNudge'), '← ↑ → ↓ (Shift ×10)'], [t('gestureBrush'), '[  ]'], [t('gestureEdit'), 'Double click']];
    const gl = h('dl', { class: 'dsgn-keys__list' });
    for (const [label, keys] of gestures) gl.append(h('dt', null, label), h('dd', null, h('kbd', null, keys)));
    grid.appendChild(h('section', { class: 'dsgn-keys__group' }, h('h3', null, t('gestures')), gl));
    this.open(t('shortcuts'), grid, true);
  }

  tips(): void {
    const t = this.e.t;
    const tips: [string, string, string][] = [['cursor', t('tipSelectTitle'), t('tipSelect')], ['pen', t('tipPenTitle'), t('tipPen')], ['ruler', t('tipGuidesTitle'), t('tipGuides')], ['layers', t('tipLayersTitle'), t('tipLayers')], ['palette', t('tipColorTitle'), t('tipColor')], ['check', t('tipPrintTitle'), t('tipPrint')]];
    this.open(t('tips'), h('div', { class: 'dsgn-tips' }, ...tips.map(([ic, title, body]) => h('div', { class: 'dsgn-tip' }, h('span', { class: 'dsgn-tip__icon' }, icon(ic, 20)), h('div', null, h('strong', null, title), h('p', null, body))))), true);
  }

  about(): void {
    const t = this.e.t;
    this.open(t('about'), h('div', { class: 'dsgn-about' }, h('span', { class: 'dsgn-logo dsgn-logo--lg' }, 'V'), h('h3', null, 'Visuaro Studio'), h('p', null, t('aboutText')), this.e.bootstrap.branding ? h('a', { href: 'https://propluginslab.io/', target: '_blank', rel: 'noopener' }, 'ProPluginsLab') : null));
  }

  myDesigns(): void {
    const t = this.e.t;
    const grid = h('div', { class: 'dsgn-designs' }, h('div', { class: 'dsgn-loading' }, h('div', { class: 'dsgn-spinner' })));
    const close = this.open(t('myDesigns'), grid, true);
    if (!this.e.config.user.can_save) {
      grid.replaceChildren(h('p', { class: 'dsgn-hint' }, t('loginToSave')));
      return;
    }
    void this.e.api.listDesigns().then(({ designs }) => {
      const mine = designs.filter((d) => d.product_id === this.e.bootstrap.productId);
      if (!mine.length) return grid.replaceChildren(h('p', { class: 'dsgn-hint' }, t('noDesigns')));
      grid.replaceChildren(...mine.map((d) => h('button', { type: 'button', class: 'dsgn-design', onClick: () => { close(); void window.Visuaro?.open({ productId: d.product_id, designUuid: d.id }); } },
        h('span', { class: 'dsgn-design__thumb' }, d.thumbnail ? h('img', { src: d.thumbnail, alt: '' }) : icon('image', 28)),
        h('strong', null, d.name || t('untitled')),
        h('small', null, d.updated_at ? new Date(d.updated_at.replace(' ', 'T') + 'Z').toLocaleString() : ''),
      )));
    }).catch(() => grid.replaceChildren(h('p', { class: 'dsgn-hint' }, t('error'))));
  }
}
