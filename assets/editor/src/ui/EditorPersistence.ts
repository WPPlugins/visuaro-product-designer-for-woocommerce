import type { PrintAreaDto } from '../types/config';
import type { SavedDesign } from '../types/config';
import { runPreflight } from '../engine/preflight/PreflightRunner';
import type { Editor } from './Editor';
import { extensions } from './extensions';

/** Saving, autosave, quotes, local preflight and the add to cart flow. */
export class EditorPersistence {
  designUuid = '';
  designHash = '';
  private autosaveTimer = 0;
  private quoteTimer = 0;
  private inflightSave: Promise<boolean> | null = null;

  constructor(private e: Editor, private onAddToCart?: (design: SavedDesign) => void) {}

  dispose(): void {
    window.clearTimeout(this.autosaveTimer);
    window.clearTimeout(this.quoteTimer);
  }

  runPreflightLocal(): void {
    const areas: Record<string, PrintAreaDto> = {};
    this.e.areas.forEach((a, k) => { areas[k] = a; });
    const sizes = new Map<string, { width: number; height: number; format: 'raster' | 'svg' }>();
    this.e.assets.forEach((a, id) => sizes.set(id, { width: a.width, height: a.height, format: a.format }));
    this.e.preflight = runPreflight(this.e.store.doc, areas, sizes, this.e.config.config.profile, this.e.t);
    this.e.bus.emit('preflight:updated', { passed: this.e.preflight.passed, blockers: this.e.preflight.blockers });
  }

  scheduleQuote(delay: number): void {
    window.clearTimeout(this.quoteTimer);
    this.quoteTimer = window.setTimeout(() => {
      void this.e.api.quote(this.e.bootstrap.productId, this.e.variationId, 1, this.e.store.doc).then((quote) => {
        this.e.price = quote;
        this.e.bus.emit('price:updated', { total: quote.total, unitPrice: quote.unit_price });
        this.e.refreshTop();
      }).catch(() => undefined);
    }, delay);
  }

  scheduleAutosave(): void {
    const seconds = this.e.config.settings.autosave_seconds;
    if (!seconds || !this.e.config.user.can_save || extensions().some((x) => x.autosave?.(this.e) === false)) return;
    window.clearTimeout(this.autosaveTimer);
    this.autosaveTimer = window.setTimeout(() => void this.save('draft'), seconds * 1000);
  }

  async save(status: 'draft' | 'saved' = 'draft'): Promise<boolean> {
    if (!this.e.config.user.can_save) {
      this.e.announce(this.e.t('loginToSave'));
      return false;
    }
    if (this.inflightSave) {
      await this.inflightSave;
      if (!this.e.store.dirty && status !== 'saved') return true;
    }
    this.inflightSave = this.performSave(status);
    try {
      return await this.inflightSave;
    } finally {
      this.inflightSave = null;
    }
  }

  async performSave(status: 'draft' | 'saved'): Promise<boolean> {
    this.e.saveState = 'saving';
    this.e.refreshTop();
    try {
      const firstView = this.e.store.doc.views.find((v) => v.layers.length > 0)?.id ?? this.e.store.activeViewId;
      const thumbnail = await this.e.renderer.snapshot(firstView, 480, true);
      const saved = await this.e.api.saveDesign({ uuid: this.designUuid || undefined, product_id: this.e.bootstrap.productId, variation_id: this.e.variationId, document: this.e.store.doc, thumbnail, status });
      this.designUuid = saved.id;
      this.designHash = saved.hash;
      this.e.store.dirty = false;
      this.e.saveState = 'saved';
      this.e.bus.emit('design:saved', { id: saved.id, hash: saved.hash, ...this.value() });
      this.e.announce(this.e.t('saved'));
      this.e.refreshTop();
      return true;
    } catch (error) {
      this.e.saveState = 'error';
      this.e.announce((error as Error).message);
      this.e.refreshTop();
      return false;
    }
  }

  async addToCart(): Promise<void> {
    // The size chosen on the product page may have changed since the designer opened.
    await this.e.followVariation();
    this.runPreflightLocal();
    if (this.e.config.settings.require_preflight_pass && this.e.preflight && !this.e.preflight.passed) {
      this.e.openPanel('preflight');
      this.e.announce(this.e.t('blockedCart'));
      return;
    }
    const ok = await this.save('saved');
    if (!ok) return;
    try {
      const server = await this.e.api.preflight(this.e.bootstrap.productId, this.e.variationId, this.e.store.doc);
      this.e.preflight = server;
      if (this.e.config.settings.require_preflight_pass && !server.passed) {
        this.e.openPanel('preflight');
        this.e.announce(this.e.t('blockedCart'));
        return;
      }
    } catch {
      /* server unreachable: rely on the cart validation */
    }
    this.e.bus.emit('cart:add', { designId: this.designUuid, hash: this.designHash, ...this.value() });
    this.e.api.event('add_to_cart', this.e.bootstrap.productId);
    this.onAddToCart?.({ id: this.designUuid, hash: this.designHash, name: '', status: 'saved', product_id: this.e.bootstrap.productId, variation_id: this.e.variationId, version_id: 0, thumbnail: null, updated_at: '', document: null });
  }

  /** Price of the design for analytics: the latest quote, else the product price, with the store currency code. */
  private value(): { total: number; currency: string } {
    return { total: this.e.price?.total ?? this.e.config.product.price, currency: this.e.bootstrap.currency ?? '' };
  }

  currentDesign(): { id: string; hash: string } {
    return { id: this.designUuid, hash: this.designHash };
  }
}
