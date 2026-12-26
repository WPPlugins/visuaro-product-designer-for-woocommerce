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

/** The product form that belongs to a designer mount: around it (product page) or inside it (full page designer). */
function productForm(mount: HTMLElement | null): HTMLFormElement | null {
  return mount?.closest<HTMLFormElement>('form.cart') ?? mount?.closest<HTMLFormElement>('form') ?? mount?.querySelector<HTMLFormElement>('form') ?? null;
}

/** Variation and attributes the product form currently has selected. */
function selectedVariation(form: HTMLFormElement | null): { id: number; attributes: Record<string, string> } {
  const attributes: Record<string, string> = {};
  form?.querySelectorAll<HTMLInputElement | HTMLSelectElement>('[name^="attribute_"]').forEach((el) => { if (el.value) attributes[el.name] = el.value; });
  return { id: Number(form?.querySelector<HTMLInputElement>('input[name="variation_id"]')?.value ?? 0), attributes };
}

/**
 * Block themes: the product form adds to the cart with the Store API, which
 * never sees the design fields. Add the item through the Store API with the
 * design attached, then show the cart.
 */
async function storeApiAdd(boot: Bootstrap, design: SavedDesign, form: HTMLFormElement | null): Promise<boolean> {
  if (!boot.storeApiUrl || !boot.storeApiNonce) return false;
  const v = selectedVariation(form);
  const quantity = Math.max(1, Number(form?.querySelector<HTMLInputElement>('input[name="quantity"]')?.value ?? 1) || 1);
  const replace = form?.querySelector<HTMLInputElement>('.dsgn-field-replace')?.value ?? boot.cartKey ?? '';
  const body = {
    id: v.id || boot.productId,
    quantity,
    variation: Object.entries(v.attributes).map(([attribute, value]) => ({ attribute, value })),
    visuaro_design: design.id,
    visuaro_hash: design.hash,
    visuaro_replace: replace,
  };
  try {
    const response = await fetch(boot.storeApiUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Nonce: boot.storeApiNonce }, body: JSON.stringify(body) });
    if (!response.ok) {
      const err = (await response.json().catch(() => ({}))) as { message?: string };
      window.alert(err.message ? err.message.replace(/<[^>]*>/g, '') : boot.i18n.error ?? '');
      return true;
    }
    window.location.href = boot.cartUrl;
    return true;
  } catch {
    return false;
  }
}

/** Forms driven by the WooCommerce Interactivity API submit through the Store API, not with a page load. */
function isBlockForm(form: HTMLFormElement): boolean {
  return Boolean(form.closest('[data-wp-interactive*="woocommerce"]') || form.hasAttribute('data-wp-on--submit') || form.querySelector('[data-wp-on--click]'));
}

/** Applies the saved design to the product form and submits it, so WooCommerce handles variations and quantity. */
function submitToCart(mount: HTMLElement, design: SavedDesign, boot: Bootstrap): void {
  const form = productForm(mount);
  const uuid = mount.querySelector<HTMLInputElement>('.dsgn-field-design') ?? form?.querySelector<HTMLInputElement>('.dsgn-field-design');
  const hash = mount.querySelector<HTMLInputElement>('.dsgn-field-hash') ?? form?.querySelector<HTMLInputElement>('.dsgn-field-hash');
  if (uuid) uuid.value = design.id;
  if (hash) hash.value = design.hash;
  const preview = mount.querySelector<HTMLElement>('[data-dsgn-preview]');
  const img = preview?.querySelector('img');
  if (preview && img && current) {
    void current.renderer.snapshot(current.store.activeViewId, 400, true).then((url) => { if (url) { img.src = url; preview.hidden = false; } });
  }
  if (form instanceof HTMLFormElement && isBlockForm(form)) {
    close();
    void storeApiAdd(boot, design, form).then((done) => { if (!done) form.requestSubmit ? form.requestSubmit() : form.submit(); });
    return;
  }
  if (form instanceof HTMLFormElement) {
    const button = form.querySelector<HTMLButtonElement>('button[type="submit"], .single_add_to_cart_button:not(.dsgn-open-button)');
    const productId = boot.productId;
    if (!form.querySelector('input[name="add-to-cart"]') && !button?.name) form.appendChild(h('input', { type: 'hidden', name: 'add-to-cart', value: String(productId) }));
    close();
    if (button && button.name === 'add-to-cart') button.click();
    else form.requestSubmit ? form.requestSubmit() : form.submit();
  } else {
    void storeApiAdd(boot, design, null).then((done) => {
      if (!done) window.location.href = `${boot.cartUrl}${boot.cartUrl.includes('?') ? '&' : '?'}add-to-cart=${boot.productId}&visuaro_design=${encodeURIComponent(design.id)}&visuaro_hash=${encodeURIComponent(design.hash)}`;
    });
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

/** Close for the full page designer: back to the product page, same site only. */
function backToProduct(url: string | undefined): (() => void) | undefined {
  if (!url) return undefined;
  let target: URL;
  try {
    target = new URL(url, window.location.href);
  } catch {
    return undefined;
  }
  if (target.origin !== window.location.origin) return undefined;
  return () => window.location.assign(target.href);
}

async function open(options: OpenOptions = {}): Promise<Editor> {
  const boot = bootstrapData();
  if (!boot) throw new Error('Visuaro bootstrap data missing');
  const mount = document.querySelector<HTMLElement>(`.dsgn-mount[data-dsgn-product="${options.productId ?? boot.productId}"]`) ?? document.querySelector<HTMLElement>('.dsgn-mount');
  // The mount carries the store's editor_mode setting (modal, inline, fullpage); modal is the product mode.
  const declared = mount?.dataset.dsgnMode ?? boot.mode;
  const mode: Bootstrap['mode'] = declared === 'inline' || declared === 'fullpage' ? declared : 'product';
  const inlineRoot = mount?.querySelector<HTMLElement>('[data-dsgn-inline-root]');
  const container = options.container ?? (mode === 'inline' || mode === 'fullpage' ? inlineRoot : null) ?? modalRoot();
  const variationId = options.variationId ?? selectedVariation(productForm(mount)).id;
  if (current) current.destroy();
  const editor = new Editor({
    root: container,
    bootstrap: { ...boot, productId: options.productId ?? boot.productId, designUuid: options.designUuid ?? mount?.dataset.dsgnDesign ?? boot.designUuid, cartKey: mount?.dataset.dsgnCart ?? boot.cartKey, mode },
    variationId,
    onAddToCart: (design) => (options.onAddToCart ? options.onAddToCart(design) : mount ? submitToCart(mount, design, boot) : undefined),
    onClose: mode === 'product' ? () => close() : mode === 'fullpage' ? backToProduct(boot.productUrl) : undefined,
    currentVariation: () => selectedVariation(productForm(mount)).id,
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
        if (page) {
          // Carry the chosen variation to the full page designer.
          const v = selectedVariation(productForm(mount));
          const url = new URL(page, window.location.href);
          if (v.id) url.searchParams.set('variation_id', String(v.id));
          for (const [k, val] of Object.entries(v.attributes)) url.searchParams.set(k, val);
          window.location.href = url.toString();
        }
        else void open({ productId: Number(mount.dataset.dsgnProduct) });
      });
    });
    // The shop page links here with this hash (ShopButton.php). It goes at once, so a reload or the back button does not open the designer again.
    const asked = window.location.hash === '#customize';
    if (page) {
      if (mount.dataset.dsgnDesign || asked) window.location.replace(page);
      return;
    }
    if (asked) window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
    const mode = mount.dataset.dsgnMode;
    if (mode === 'inline' || mode === 'fullpage' || mount.dataset.dsgnDesign || asked) {
      void open({ productId: Number(mount.dataset.dsgnProduct) });
    }
  });
  // Escape belongs to the studio (finish text editing, cancel a tool, deselect, close menus); the editor closes only from its close button or File, Close.
}

window.Visuaro = { version: '1.0.0', open, close, current: () => current,
  benchmark: (layers = 2000) => { if (!current) throw new Error('Open the editor first'); return runBenchmark(current, layers); } };
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
