import { Stage } from './stage';
import { Panel, el } from './panel';
import { syncShape, toPayload, type Area, type Colorway, type TemplateData, type View } from './model';
import { detectGarment } from '../../../editor/src/engine/mockup/GarmentMask';
import { IMAGE_ACCEPT, WEB_DISPLAY, readableImage } from '../../../editor/src/engine/image/ServerFormat';
import { str, fmt } from '../api';

interface Globals { restUrl: string; restNonce: string; i18n: Record<string, string> }

const roleLabels = (): Record<string, string> => ({ base: str('teRoleBase', 'Product photo'), colorable: str('teRoleColorable', 'Colour mask (optional; marks the garment to recolour)'), shadow: str('teRoleShadow', 'Shading overlay (optional)'), occlusion: str('teRoleOcclusion', 'Overlay in front (optional)') });

/** Mounts the template editor: header (name, category, colorways), view tabs with images, stage and panel. */
export function mountTemplateEditor(root: HTMLElement): void {
  const g = (window as unknown as { VisuaroAdmin?: Globals }).VisuaroAdmin;
  if (!g) return;
  const data = JSON.parse(root.dataset.template ?? '{}') as TemplateData;
  data.areas.forEach((a) => { a.params = a.params && (a.params as { kind?: string }).kind ? a.params : { kind: a.shape === 'ellipse' ? 'ellipse' : a.shape === 'path' && a.path ? 'svg' : 'rect', d: a.path ?? undefined }; });
  let viewId = data.views[0]?.id ?? 'front';
  let active = data.areas.findIndex((a) => a.viewId === viewId);
  let dirty = false;

  const api = async (path: string, init: RequestInit): Promise<unknown> => {
    const res = await fetch(`${g.restUrl}${path}`, { ...init, credentials: 'same-origin', headers: { 'X-WP-Nonce': g.restNonce, ...(init.headers ?? {}) } });
    const body = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error((body as { message?: string }).message ?? `HTTP ${res.status}`);
    return body;
  };

  const stage = new Stage({
    onSelect: (i) => { active = i; refresh(); },
    onChange: () => { dirty = true; syncAll(); panel.render(viewId, active, stage.pen); },
    imageFor: (id) => data.layers.find((l) => l.role === 'base' && (l.view === id || l.view === '*'))?.url ?? null,
    onImage: () => panel.render(viewId, active, stage.pen),
  });
  const panel = new Panel(data, {
    select: (i) => { active = i; refresh(); },
    changed: () => { dirty = true; syncAll(); refresh(); },
    save: async () => { await api(`templates/${data.id}/print-areas`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ areas: toPayload(data.areas) }) }); dirty = false; },
    togglePen: (on) => { stage.pen = on; refresh(); },
    imageSize: () => stage.imageSize(),
  });

  function syncAll(): void { data.areas.forEach(syncShape); }
  function refresh(): void {
    stage.show(viewId, data.areas, active);
    panel.render(viewId, active, stage.pen);
    renderViews();
  }

  const header = el('div', 'dsgn-te-header');
  const title = el('input', 'dsgn-te-title');
  title.type = 'text';
  title.value = data.name;
  title.setAttribute('aria-label', str('teTemplateName', 'Template name'));
  const category = el('input', 'dsgn-te-category');
  category.type = 'text';
  category.value = data.category;
  category.placeholder = str('teCategory', 'Category (apparel/t-shirts)');
  const saveMeta = async (patch: Record<string, unknown>): Promise<void> => {
    try {
      await api(`templates/${data.id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(patch) });
      flash(str('teDetailsSaved', 'Template details saved.'));
    } catch (error) { flash((error as Error).message, true); }
  };
  title.addEventListener('change', () => void saveMeta({ name: title.value }));
  category.addEventListener('change', () => void saveMeta({ category: category.value }));
  const note = el('div', 'dsgn-te-flash');
  const flash = (text: string, error = false): void => { note.textContent = text; note.className = `dsgn-te-flash ${error ? 'is-error' : 'is-ok'}`; window.setTimeout(() => { note.textContent = ''; }, 4000); };
  const colorwaysWrap = el('div', 'dsgn-te-colorways');
  function renderColorways(): void {
    colorwaysWrap.replaceChildren(el('span', 'dsgn-te-colorways__label', str('teColorways', 'Colours customers can choose')));
    data.colorways.forEach((c, i) => {
      const chip = el('span', 'dsgn-te-chip');
      const swatch = el('input'); swatch.type = 'color'; swatch.value = c.hex;
      swatch.addEventListener('change', () => { c.hex = swatch.value; void saveMeta({ colorways: data.colorways }); });
      const name = el('input'); name.type = 'text'; name.value = c.name; name.size = Math.max(4, c.name.length);
      name.addEventListener('change', () => { c.name = name.value; void saveMeta({ colorways: data.colorways }); });
      const x = el('button', 'dsgn-te-chip__x', 'x'); x.type = 'button'; x.title = str('teRemoveColour', 'Remove colour');
      x.addEventListener('click', () => { data.colorways.splice(i, 1); renderColorways(); void saveMeta({ colorways: data.colorways }); });
      chip.append(swatch, name, x);
      colorwaysWrap.appendChild(chip);
    });
    const add = el('button', 'button button-small', str('teAddColour', '+ Colour')); add.type = 'button';
    add.addEventListener('click', () => { const c: Colorway = { name: str('teNewColour', 'New colour'), hex: '#2563eb' }; data.colorways.push(c); renderColorways(); void saveMeta({ colorways: data.colorways }); });
    colorwaysWrap.appendChild(add);
  }
  renderColorways();
  header.append(title, category, note);

  const viewsBar = el('div', 'dsgn-te-views');
  const images = el('div', 'dsgn-te-images');
  function renderViews(): void {
    viewsBar.replaceChildren();
    for (const v of data.views) {
      const b = el('button', `dsgn-te-tab ${v.id === viewId ? 'is-active' : ''}`);
      b.type = 'button';
      b.textContent = `${v.name} (${data.areas.filter((a) => a.viewId === v.id).length})`;
      b.addEventListener('click', () => { viewId = v.id; active = data.areas.findIndex((a) => a.viewId === viewId); stage.pen = false; refresh(); });
      viewsBar.appendChild(b);
    }
    const add = el('button', 'dsgn-te-tab dsgn-te-tab--add', str('teAddView', '+ Add view')); add.type = 'button';
    add.addEventListener('click', () => {
      const name = window.prompt(str('teViewPrompt', 'Name of the new view (for example Back, Left sleeve, Lid)'));
      if (!name) return;
      const id = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || `view-${data.views.length + 1}`;
      if (data.views.some((x) => x.id === id)) return flash(str('teViewExists', 'A view with that name exists.'), true);
      const view: View = { id, name };
      data.views.push(view);
      void saveMeta({ views: data.views });
      viewId = id; active = -1; refresh();
    });
    viewsBar.appendChild(add);
    if (data.views.length > 1) {
      const remove = el('button', 'dsgn-te-tab dsgn-te-tab--remove', str('teRemoveView', 'Remove this view')); remove.type = 'button';
      remove.addEventListener('click', () => {
        if (!window.confirm(fmt('teRemoveViewConfirm', 'Remove the "%s" view, its photo and its print areas?', viewId))) return;
        data.views = data.views.filter((v) => v.id !== viewId);
        data.areas = data.areas.filter((a) => a.viewId !== viewId);
        data.layers = data.layers.filter((l) => l.view !== viewId);
        void saveMeta({ views: data.views });
        viewId = data.views[0]!.id; active = data.areas.findIndex((a) => a.viewId === viewId); refresh();
      });
      viewsBar.appendChild(remove);
    }
    images.replaceChildren();
    for (const role of ['base', 'colorable', 'shadow', 'occlusion']) {
      const layer = data.layers.find((l) => l.role === role && (l.view === viewId || (role !== 'base' && l.view === '*')));
      const card = el('div', `dsgn-te-image ${layer ? 'has-image' : ''}`);
      const thumb = el('div', 'dsgn-te-image__thumb');
      if (layer) { const img = new Image(); img.src = layer.url; img.alt = ''; thumb.appendChild(img); }
      const label = el('div', 'dsgn-te-image__label', roleLabels()[role] ?? role);
      const input = el('input'); input.type = 'file'; input.accept = IMAGE_ACCEPT; input.hidden = true;
      const pick = el('button', 'button button-small', layer ? str('teReplace', 'Replace') : str('teUpload', 'Upload')); pick.type = 'button';
      pick.addEventListener('click', () => input.click());
      input.addEventListener('change', async () => {
        const picked = input.files?.[0];
        if (!picked) return;
        pick.disabled = true;
        const file = await readableImage(picked, WEB_DISPLAY);
        const form = new FormData();
        form.append('file', file, file.name);
        form.append('role', role);
        try {
          const res = await api(`templates/${data.id}/views/${viewId}/image`, { method: 'POST', body: form }) as { url: string };
          data.layers = data.layers.filter((l) => !(l.role === role && l.view === viewId));
          data.layers.push({ role, view: viewId, url: `${res.url}${res.url.includes('?') ? '&' : '?'}v=${Date.now()}`, src: '' });
          flash(str('teImageSaved', 'Image saved.'));
          refresh();
        } catch (error) { flash((error as Error).message, true); pick.disabled = false; }
      });
      const actions = el('div', 'dsgn-te-image__actions');
      actions.append(pick, input);
      if (role === 'colorable') {
        const detect = el('button', 'button button-small', str('teDetect', 'Detect garment')); detect.type = 'button';
        detect.title = str('teDetectHint', 'Builds the mask from the product photo, starting from the print area on the garment.');
        detect.addEventListener('click', async () => {
          detect.disabled = true;
          detect.textContent = str('teDetecting', 'Detecting...');
          try {
            const blob = await garmentMaskPng(viewId);
            const form = new FormData();
            form.append('file', new File([blob], `garment-${viewId}.png`, { type: 'image/png' }));
            form.append('role', 'colorable');
            const res = await api(`templates/${data.id}/views/${viewId}/image`, { method: 'POST', body: form }) as { url: string };
            data.layers = data.layers.filter((l) => !(l.role === 'colorable' && l.view === viewId));
            data.layers.push({ role: 'colorable', view: viewId, url: `${res.url}${res.url.includes('?') ? '&' : '?'}v=${Date.now()}`, src: '' });
            flash(str('teMaskSaved', 'Garment mask saved. Check it on the product page with each colour.'));
            refresh();
          } catch (error) { flash((error as Error).message, true); detect.disabled = false; detect.textContent = str('teDetect', 'Detect garment'); }
        });
        actions.appendChild(detect);
      }
      if (layer && layer.view === viewId) {
        const del = el('button', 'button-link-delete', str('remove', 'Remove')); del.type = 'button';
        del.addEventListener('click', async () => { await api(`templates/${data.id}/views/${viewId}/image?role=${role}`, { method: 'DELETE' }); data.layers = data.layers.filter((l) => l !== layer); refresh(); });
        actions.appendChild(del);
      }
      card.append(thumb, label, actions);
      images.appendChild(card);
    }
  }

  /** Runs the shared garment detection on the view photo and returns a white silhouette PNG. */
  async function garmentMaskPng(forView: string): Promise<Blob> {
    const url = data.layers.find((l) => l.role === 'base' && (l.view === forView || l.view === '*'))?.url;
    const area = data.areas.find((a) => a.viewId === forView);
    if (!url) throw new Error(str('teNeedPhoto', 'Upload the product photo for this view first.'));
    if (!area) throw new Error(str('teNeedArea', 'Add a print area on the garment first; detection starts from it.'));
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.src = url;
    await img.decode();
    const scale = Math.min(1, 2000 / Math.max(img.naturalWidth, img.naturalHeight));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
    const ctx = canvas.getContext('2d', { willReadFrequently: true })!;
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const found = detectGarment(pixels.data, canvas.width, canvas.height, { x: area.mockup.x, y: area.mockup.y, w: area.mockup.w, h: area.mockup.h });
    if (!found) throw new Error(str('teNoGarment', 'No garment found around the print area. Move the area onto the garment or upload a mask.'));
    for (let i = 0, p = 0; i < found.mask.length; i++, p += 4) {
      pixels.data[p] = 255; pixels.data[p + 1] = 255; pixels.data[p + 2] = 255; pixels.data[p + 3] = found.mask[i]!;
    }
    ctx.putImageData(pixels, 0, 0);
    return new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error(str('teEncodeFailed', 'Could not encode the mask.')))), 'image/png'));
  }

  const zoombar = el('div', 'dsgn-te-zoom');
  const zoomLabel = el('span', '', '100%');
  const zoomBtn = (label: string, f: number): HTMLButtonElement => { const b = el('button', 'button button-small', label); b.type = 'button'; b.addEventListener('click', () => { stage.setZoom(f ? stage.getZoom() * f : 1); zoomLabel.textContent = `${Math.round(stage.getZoom() * 100)}%`; }); return b; };
  zoombar.append(zoomBtn('-', 1 / 1.25), zoomLabel, zoomBtn('+', 1.25), zoomBtn(str('teFit', 'Fit'), 0), el('span', 'dsgn-te-hint', str('teStageHint', 'Drag the box to place the area. Corners resize at the real aspect ratio, hold Shift to change the size in mm. The handle above rotates.')));

  const body = el('div', 'dsgn-te-body');
  const main = el('div', 'dsgn-te-main');
  main.append(viewsBar, images, zoombar, stage.el);
  body.append(main, panel.el);
  root.replaceChildren(header, colorwaysWrap, body);
  refresh();
  window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); } });
  window.addEventListener('keydown', (e) => {
    if (active < 0 || (e.target as HTMLElement).tagName === 'INPUT' || (e.target as HTMLElement).tagName === 'TEXTAREA') return;
    const a: Area | undefined = data.areas[active];
    if (!a) return;
    const step = (e.shiftKey ? 10 : 1) / 1000;
    if (e.key === 'ArrowLeft') a.mockup.x -= step; else if (e.key === 'ArrowRight') a.mockup.x += step; else if (e.key === 'ArrowUp') a.mockup.y -= step; else if (e.key === 'ArrowDown') a.mockup.y += step; else if (e.key === 'Delete' || e.key === 'Backspace') { data.areas.splice(active, 1); active = -1; } else return;
    e.preventDefault();
    dirty = true;
    refresh();
  });
}
