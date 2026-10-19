import { el } from './panel';
import { IMAGE_ACCEPT, WEB_DISPLAY, readableImage } from '../../../editor/src/engine/image/ServerFormat';
import { str } from '../api';

interface Preset { name: string; category: string; views: { id: string; name: string }[]; colorways: { name: string; hex: string }[] }
interface Globals { restUrl: string; restNonce: string }

/** "New template" wizard on the library page: preset, name, one photo per view, optional mask, colours. */
export function mountTemplateWizard(root: HTMLElement): void {
  const g = (window as unknown as { VisuaroAdmin?: Globals }).VisuaroAdmin;
  if (!g) return;
  const presets = JSON.parse(root.dataset.presets ?? '{}') as Record<string, Preset>;
  const open = root.querySelector<HTMLButtonElement>('[data-dsgn-wizard-open]');
  const dialog = root.querySelector<HTMLDialogElement>('dialog');
  const form = root.querySelector<HTMLFormElement>('dialog form');
  if (!open || !dialog || !form) return;
  const presetSelect = form.querySelector<HTMLSelectElement>('[name=preset]')!;
  const nameInput = form.querySelector<HTMLInputElement>('[name=name]')!;
  const categoryInput = form.querySelector<HTMLInputElement>('[name=category]')!;
  const viewsWrap = form.querySelector<HTMLElement>('[data-views]')!;
  const colorsWrap = form.querySelector<HTMLElement>('[data-colors]')!;
  const status = form.querySelector<HTMLElement>('[data-status]')!;
  let views: { id: string; name: string }[] = [];
  let colors: { name: string; hex: string }[] = [];

  function renderViews(): void {
    viewsWrap.replaceChildren();
    for (const v of views) {
      const card = el('div', 'dsgn-wiz-view');
      const head = el('div', 'dsgn-wiz-view__head');
      const label = el('input'); label.type = 'text'; label.value = v.name; label.setAttribute('aria-label', str('teViewName', 'View name'));
      label.addEventListener('change', () => { v.name = label.value; });
      const remove = el('button', 'button-link-delete', str('remove', 'Remove')); remove.type = 'button';
      remove.addEventListener('click', () => { views = views.filter((x) => x !== v); renderViews(); });
      head.append(label, remove);
      const photo = el('label', 'dsgn-wiz-file');
      const input = el('input'); input.type = 'file'; input.name = `image_${v.id}`; input.accept = IMAGE_ACCEPT;
      const preview = el('div', 'dsgn-wiz-file__preview', str('teWizPhoto', 'Product photo (any image: JPG, PNG, WebP, AVIF, GIF, SVG and more)'));
      input.addEventListener('change', () => { const f = input.files?.[0]; if (!f) return; preview.replaceChildren(); const img = new Image(); img.src = URL.createObjectURL(f); img.alt = ''; preview.appendChild(img); });
      photo.append(preview, input);
      const mask = el('label', 'dsgn-wiz-mask');
      const maskInput = el('input'); maskInput.type = 'file'; maskInput.name = `mask_${v.id}`; maskInput.accept = IMAGE_ACCEPT;
      mask.append(document.createTextNode(`${str('teWizMask', 'Optional colour mask (white silhouette image or SVG)')} `), maskInput);
      card.append(head, photo, mask);
      viewsWrap.appendChild(card);
    }
    const add = el('button', 'button', str('teWizAddView', '+ Add another view')); add.type = 'button';
    add.addEventListener('click', () => { const name = window.prompt(str('teWizViewPrompt', 'View name (Back, Sleeve, Lid...)')); if (!name) return; const id = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); if (!id || views.some((x) => x.id === id)) return; views.push({ id, name }); renderViews(); });
    viewsWrap.appendChild(add);
  }
  function renderColors(): void {
    colorsWrap.replaceChildren();
    colors.forEach((c, i) => {
      const chip = el('span', 'dsgn-te-chip');
      const sw = el('input'); sw.type = 'color'; sw.value = c.hex; sw.addEventListener('change', () => { c.hex = sw.value; });
      const nm = el('input'); nm.type = 'text'; nm.value = c.name; nm.size = 8; nm.addEventListener('change', () => { c.name = nm.value; });
      const x = el('button', 'dsgn-te-chip__x', 'x'); x.type = 'button'; x.addEventListener('click', () => { colors.splice(i, 1); renderColors(); });
      chip.append(sw, nm, x);
      colorsWrap.appendChild(chip);
    });
    const add = el('button', 'button button-small', str('teAddColour', '+ Colour')); add.type = 'button';
    add.addEventListener('click', () => { colors.push({ name: str('teColour', 'Colour'), hex: '#2563eb' }); renderColors(); });
    colorsWrap.appendChild(add);
  }
  function applyPreset(): void {
    const p = presets[presetSelect.value];
    if (!p) return;
    views = p.views.map((v) => ({ ...v }));
    colors = p.colorways.map((c) => ({ ...c }));
    categoryInput.value = p.category;
    if (!nameInput.value) nameInput.placeholder = p.name;
    renderViews();
    renderColors();
  }
  presetSelect.addEventListener('change', applyPreset);
  applyPreset();
  open.addEventListener('click', () => dialog.showModal());
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(form);
    fd.set('views', JSON.stringify(views));
    fd.set('colorways', JSON.stringify(colors));
    // Leave out file boxes with nothing chosen (optional masks, views without a photo yet); convert formats browsers cannot show.
    for (const [key, value] of Array.from(fd.entries())) {
      if (!(value instanceof File)) continue;
      if (value.size === 0 && value.name === '') { fd.delete(key); continue; }
      const ready = await readableImage(value, WEB_DISPLAY);
      if (ready !== value) fd.set(key, ready, ready.name);
    }
    if (!nameInput.value.trim()) nameInput.value = presets[presetSelect.value]?.name ?? str('teTemplate', 'Template');
    fd.set('name', nameInput.value.trim());
    status.textContent = str('teWizCreating', 'Creating template and uploading photos...');
    const submit = form.querySelector<HTMLButtonElement>('button[type=submit]')!;
    submit.disabled = true;
    try {
      const res = await fetch(`${g.restUrl}templates`, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': g.restNonce }, body: fd });
      const body = await res.json().catch(() => ({})) as { url?: string; message?: string };
      if (!res.ok || !body.url) throw new Error(body.message ?? `HTTP ${res.status}`);
      status.textContent = str('teWizCreated', 'Created. Opening the area editor...');
      window.location.href = body.url;
    } catch (error) {
      status.textContent = (error as Error).message;
      submit.disabled = false;
    }
  });
}
