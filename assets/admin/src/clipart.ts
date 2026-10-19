import { globals } from './api';

/** Fills %1$d and %2$d placeholders in order. */
function fill(template: string, ...args: number[]): string {
  return template.replace(/%(\d+)\$d/g, (_m, n: string) => String(args[Number(n) - 1] ?? ''));
}

/**
 * Clipart screen: uploads the chosen files one at a time through POST /clipart
 * (so neither max_file_uploads nor post_max_size limits a bulk upload), shows
 * progress and the files that failed, then reloads. Without JavaScript the
 * form posts all files at once to the screen.
 */
export function mountClipartUpload(form: HTMLFormElement): void {
  const g = globals();
  const input = form.querySelector<HTMLInputElement>('input[type="file"]');
  const status = form.querySelector<HTMLElement>('[data-status]');
  const errors = form.querySelector<HTMLElement>('[data-errors]');
  if (!g || !input || !status || !errors) return;
  form.addEventListener('submit', async (event) => {
    const files = Array.from(input.files ?? []);
    if (!files.length) return;
    event.preventDefault();
    const submit = form.querySelector<HTMLButtonElement>('button');
    if (submit) submit.disabled = true;
    errors.textContent = '';
    const select = form.querySelector<HTMLSelectElement>('select[name="category"]');
    const fresh = form.querySelector<HTMLInputElement>('input[name="new_category"]');
    const category = fresh?.value.trim() || select?.value || '';
    const maxBytes = Number(form.dataset.maxBytes ?? 0);
    let added = 0;
    let failed = 0;
    const fail = (name: string, message: string): void => {
      failed++;
      const li = document.createElement('li');
      li.textContent = `${name}: ${message}`;
      errors.appendChild(li);
    };
    for (let i = 0; i < files.length; i++) {
      const file = files[i]!;
      status.textContent = fill(form.dataset.uploading ?? '%1$d / %2$d', i + 1, files.length);
      if (maxBytes > 0 && file.size > maxBytes) { fail(file.name, form.dataset.tooLarge ?? 'Too large'); continue; }
      const body = new FormData();
      body.append('file', file, file.name);
      body.append('category', category);
      try {
        const res = await fetch(`${g.restUrl}clipart`, { method: 'POST', headers: { 'X-WP-Nonce': g.restNonce }, credentials: 'same-origin', body });
        if (res.ok) { added++; continue; }
        const data = await res.json().catch(() => ({})) as { message?: string };
        fail(file.name, data.message || g.i18n.error || 'Error');
      } catch {
        fail(file.name, g.i18n.error || 'Error');
      }
    }
    status.textContent = fill(form.dataset.done ?? '%1$d / %2$d', added, failed);
    if (submit) submit.disabled = false;
    if (added > 0 && failed === 0) window.location.reload();
    else if (added > 0) input.value = '';
  });
}

/** Confirmation for submit buttons that carry data-dsgn-confirm-click (no inline handlers). */
export function initConfirmClicks(root: ParentNode = document): void {
  root.querySelectorAll<HTMLButtonElement>('button[data-dsgn-confirm-click]').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      if (!window.confirm(btn.dataset.dsgnConfirmClick ?? '')) e.preventDefault();
    });
  });
}
