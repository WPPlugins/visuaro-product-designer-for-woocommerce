import './admin.css';
import { mountTemplateEditor } from './template/index';
import { mountTemplateWizard } from './template/wizard';
import { mountClipartUpload, initConfirmClicks } from './clipart';
import { globals, post, str, generateRow, selectedRows, ready } from './api';

function initTemplateCards(): void {
  const g = globals();
  if (!g) return;
  document.querySelectorAll<HTMLButtonElement>('[data-dsgn-template-duplicate]').forEach((btn) => btn.addEventListener('click', async () => {
    btn.disabled = true;
    const res = await post(`templates/${btn.dataset.dsgnTemplateDuplicate}/duplicate`, {});
    if (res.ok) window.location.reload(); else { btn.disabled = false; window.alert(g.i18n.error); }
  }));
  document.querySelectorAll<HTMLButtonElement>('[data-dsgn-template-delete]').forEach((btn) => btn.addEventListener('click', async () => {
    if (!window.confirm(g.i18n.confirm)) return;
    const res = await fetch(`${g.restUrl}templates/${btn.dataset.dsgnTemplateDelete}`, { method: 'DELETE', headers: { 'X-WP-Nonce': g.restNonce }, credentials: 'same-origin' });
    if (res.ok) btn.closest('.dsgn-tcard')?.remove(); else window.alert(g.i18n.error);
  }));
}

function initTabs(): void {
  const nav = document.querySelector<HTMLElement>('[data-dsgn-tabs]');
  if (!nav) return;
  const links = Array.from(nav.querySelectorAll<HTMLAnchorElement>('a'));
  const activate = (hash: string): void => {
    links.forEach((a) => a.classList.toggle('nav-tab-active', a.getAttribute('href') === hash));
    document.querySelectorAll<HTMLElement>('.dsgn-tab').forEach((s) => s.classList.toggle('is-active', `#${s.id}` === hash));
    try { localStorage.setItem('dsgn-settings-tab', hash); } catch { /* ignore */ }
  };
  links.forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); activate(a.getAttribute('href') ?? ''); }));
  let initial = links[0]?.getAttribute('href') ?? '';
  const fromUrl = window.location.hash;
  try { initial = localStorage.getItem('dsgn-settings-tab') || initial; } catch { /* ignore */ }
  if (/^#[\w-]+$/.test(fromUrl) && links.some((a) => a.getAttribute('href') === fromUrl)) initial = fromUrl;
  if (!/^#[\w-]+$/.test(initial) || !document.querySelector(initial)) initial = links[0]?.getAttribute('href') ?? '';
  activate(initial);
}

function initProduction(): void {
  document.querySelectorAll<HTMLButtonElement>('[data-dsgn-regenerate]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const label = btn.textContent;
      btn.disabled = true;
      btn.textContent = str('generating', 'Generating...');
      const restore = (): void => { btn.disabled = false; btn.textContent = label; };
      const { job, error } = await generateRow(btn.dataset.dsgnRegenerate ?? '');
      if (error !== null) { restore(); window.alert(error); return; }
      if (job?.status === 'completed') { window.location.reload(); return; }
      restore();
      window.alert(job ? `${str('genFailed', 'Print files could not be generated.')}\n${job.error ?? ''}` : str('genSlow', 'Still generating.'));
      if (job) window.location.reload();
    });
  });
  document.querySelectorAll<HTMLSelectElement>('[data-dsgn-status]').forEach((select) => {
    select.addEventListener('change', async () => {
      const res = await post(`production/${select.dataset.dsgnStatus}/status`, { status: select.value }).catch(() => null);
      if (!res || !res.ok) window.alert(str('error', 'Error'));
    });
  });
  document.querySelector<HTMLInputElement>('[data-dsgn-select-all]')?.addEventListener('change', (e) => {
    document.querySelectorAll<HTMLInputElement>('.dsgn-select-row').forEach((cb) => { cb.checked = (e.target as HTMLInputElement).checked; });
  });
}

/** Generates print files for every selected row, two at a time, and reports progress. */
function initBulkGenerate(): void {
  const button = document.querySelector<HTMLButtonElement>('[data-dsgn-generate-selected]');
  const status = document.getElementById('dsgn-bulk-status');
  if (!button || !status) return;
  button.addEventListener('click', async () => {
    const ids = selectedRows();
    if (!ids.length) { status.textContent = str('selectRows', 'Select at least one row.'); return; }
    button.disabled = true;
    let done = 0;
    let failed = 0;
    const report = (): void => {
      status.textContent = str('bulkStatus', 'Generated %1$d of %2$d.').replace('%1$d', String(done)).replace('%2$d', String(ids.length));
      if (failed) status.textContent += ` ${str('bulkFailed', '%d could not be generated.').replace('%d', String(failed))}`;
    };
    report();
    const queue = [...ids];
    const worker = async (): Promise<void> => {
      for (let id = queue.shift(); id !== undefined; id = queue.shift()) {
        const { job } = await generateRow(String(id));
        if (job?.status === 'completed') done++; else failed++;
        report();
      }
    };
    await Promise.all([worker(), worker()]);
    button.disabled = false;
    if (!failed) window.location.reload();
  });
}

/** Filters the documentation topics as the merchant types. */
function initDocsSearch(): void {
  const input = document.querySelector<HTMLInputElement>('[data-dsgn-docs-search]');
  if (!input) return;
  const topics = Array.from(document.querySelectorAll<HTMLElement>('[data-dsgn-doc]'));
  const empty = document.createElement('p');
  empty.className = 'description';
  empty.hidden = true;
  empty.textContent = str('noResults', 'No matching topics.');
  input.insertAdjacentElement('afterend', empty);
  input.addEventListener('input', () => {
    const q = input.value.trim().toLowerCase();
    let shown = 0;
    for (const topic of topics) {
      topic.hidden = q !== '' && !(topic.textContent ?? '').toLowerCase().includes(q);
      if (!topic.hidden) shown++;
    }
    empty.hidden = shown > 0;
  });
}

/** Confirmation before destructive form posts, and dialog close buttons (no inline handlers). */
function initConfirmations(): void {
  document.querySelectorAll<HTMLFormElement>('form[data-dsgn-confirm]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (!window.confirm(form.dataset.dsgnConfirm ?? '')) e.preventDefault();
    });
  });
  document.querySelectorAll<HTMLButtonElement>('[data-dsgn-dialog-close]').forEach((btn) => {
    btn.addEventListener('click', () => btn.closest('dialog')?.close());
  });
}

ready(() => {
  initConfirmations();
  initTabs();
  initProduction();
  initBulkGenerate();
  initDocsSearch();
  const editor = document.getElementById('dsgn-template-editor');
  if (editor) mountTemplateEditor(editor);
  const wizard = document.querySelector<HTMLElement>('[data-dsgn-template-wizard]');
  if (wizard) mountTemplateWizard(wizard);
  initTemplateCards();
  initConfirmClicks();
  const clipart = document.querySelector<HTMLFormElement>('form[data-dsgn-clipart-upload]');
  if (clipart) mountClipartUpload(clipart);
});
