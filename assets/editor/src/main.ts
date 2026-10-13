import './styles/editor.css';
import { Editor } from './ui/Editor';
import type { Bootstrap, SavedDesign } from './types/config';
import { h } from './ui/dom';
import { runBenchmark, type BenchResult } from './bench/benchmark';

declare global {
  interface Window {
    VisuaroBootstrap?: Bootstrap;
    Visuaro?: VisuaroSdk;
  }
}

interface OpenOptions {
  productId?: number;
  variationId?: number;
  designUuid?: string;
  container?: HTMLElement;
  onAddToCart?: (design: SavedDesign) => void;
}

interface VisuaroSdk {
  version: string;
  open: (options?: OpenOptions) => Promise<Editor>;
  close: () => void;
  current: () => Editor | null;
  benchmark: (layers?: number) => Promise<BenchResult>;
}

let current: Editor | null = null;

function bootstrapData(): Bootstrap | null {
  return window.VisuaroBootstrap ?? null;
}

/** Applies the saved design to the product form and submits it, so WooCommerce handles variations and quantity. */
function submitToCart(mount: HTMLElement, design: SavedDesign, boot: Bootstrap): void {
  const form = mount.closest('form.cart') ?? mount.closest('form') ?? mount.querySelector('form');
  const uuid = mount.querySelector<HTMLInputElement>('.dsgn-field-design') ?? form?.querySelector<HTMLInputElement>('.dsgn-field-design');
  const hash = mount.querySelector<HTMLInputElement>('.dsgn-field-hash') ?? form?.querySelector<HTMLInputElement>('.dsgn-field-hash');
  if (uuid) uuid.value = design.id;
  if (hash) hash.value = design.hash;
  const preview = mount.querySelector<HTMLElement>('[data-dsgn-preview]');
  const img = preview?.querySelector('img');
  if (preview && img && current) {
    void current.renderer.snapshot(current.store.activeViewId, 400, true).then((url) => { if (url) { img.src = url; preview.hidden = false; } });
  }
  if (form instanceof HTMLFormElement) {
    const button = form.querySelector<HTMLButtonElement>('button[type="submit"], .single_add_to_cart_button:not(.dsgn-open-button)');
    const productId = boot.productId;
    if (!form.querySelector('input[name="add-to-cart"]') && !button?.name) form.appendChild(h('input', { type: 'hidden', name: 'add-to-cart', value: String(productId) }));
    close();
    if (button && button.name === 'add-to-cart') button.click();
    else form.requestSubmit ? form.requestSubmit() : form.submit();
  } else {
    window.location.href = `${boot.cartUrl}${boot.cartUrl.includes('?') ? '&' : '?'}add-to-cart=${boot.productId}&visuaro_design=${encodeURIComponent(design.id)}&visuaro_hash=${encodeURIComponent(design.hash)}`;
  }
}

function modalRoot(): HTMLElement {
  let root = document.getElementById('dsgn-modal-root');
  if (!root) {
    root = h('div', { id: 'dsgn-modal-root', class: 'dsgn-modal-root' });
    document.body.appendChild(root);
  }
  root.hidden = false;
  document.body.classList.add('dsgn-modal-open');
  return root;
}

function close(): void {
  current?.destroy();
  current = null;
  const root = document.getElementById('dsgn-modal-root');
  if (root) root.hidden = true;
  document.body.classList.remove('dsgn-modal-open');
}

async function open(options: OpenOptions = {}): Promise<Editor> {
  const boot = bootstrapData();
  if (!boot) throw new Error('Visuaro bootstrap data missing');
  const mount = document.querySelector<HTMLElement>(`.dsgn-mount[data-dsgn-product="${options.productId ?? boot.productId}"]`) ?? document.querySelector<HTMLElement>('.dsgn-mount');
  const mode = mount?.dataset.dsgnMode ?? boot.mode;
  const inlineRoot = mount?.querySelector<HTMLElement>('[data-dsgn-inline-root]');
  const container = options.container ?? (mode === 'inline' || mode === 'fullpage' ? inlineRoot : null) ?? modalRoot();
  const variationId = options.variationId ?? Number((mount?.closest('form')?.querySelector<HTMLInputElement>('input[name="variation_id"]')?.value) ?? 0);
  if (current) current.destroy();
  const editor = new Editor({
    root: container,
    bootstrap: { ...boot, productId: options.productId ?? boot.productId, designUuid: options.designUuid ?? mount?.dataset.dsgnDesign ?? boot.designUuid, cartKey: mount?.dataset.dsgnCart ?? boot.cartKey, mode: mode as Bootstrap['mode'] },
    variationId,
    onAddToCart: (design) => (options.onAddToCart ? options.onAddToCart(design) : mount ? submitToCart(mount, design, boot) : undefined),
    onClose: () => close(),
  });
  current = editor;
  await editor.boot();
  return editor;
}

function init(): void {
  const boot = bootstrapData();
  if (!boot) return;
  document.querySelectorAll<HTMLElement>('.dsgn-mount').forEach((mount) => {
    // Full page mode on a product page: the designer lives on its own page.
    const page = mount.dataset.dsgnPage;
    mount.querySelectorAll<HTMLButtonElement>('[data-dsgn-open]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        if (page) window.location.href = page;
        else void open({ productId: Number(mount.dataset.dsgnProduct) });
      });
    });
    if (page) {
      if (mount.dataset.dsgnDesign) window.location.replace(page);
      return;
    }
    const mode = mount.dataset.dsgnMode;
    if (mode === 'inline' || mode === 'fullpage' || mount.dataset.dsgnDesign) {
      void open({ productId: Number(mount.dataset.dsgnProduct) });
    }
  });
  // Escape belongs to the studio (finish text editing, cancel a tool, deselect, close menus); the editor closes only from its close button or File, Close.
}

window.Visuaro = { version: '1.0.0', open, close, current: () => current,
  benchmark: (layers = 2000) => { if (!current) throw new Error('Open the editor first'); return runBenchmark(current, layers); } };
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
