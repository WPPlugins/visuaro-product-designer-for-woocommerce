import { readableImage } from '../engine/image/ServerFormat';
import type { Bootstrap, ConfigResponse, SavedDesign, PriceQuote, PreflightReportDto, AssetDto } from '../types/config';
import type { DesignDocument } from '../types/document';

export class ApiError extends Error {
  constructor(public code: string, message: string, public status: number) {
    super(message);
  }
}

/**
 * Fetch wrapper for /wp-json/visuaro/v1. Sends the REST nonce (cookie auth
 * for logged in users) and the editor nonce (guest CSRF protection), retries
 * idempotent reads and refreshes nonces from the config endpoint.
 */
export class ApiClient {
  private editorNonce: string;
  private extraHeaders: Record<string, string> = {};

  constructor(private bootstrap: Bootstrap) {
    this.editorNonce = bootstrap.editorNonce;
  }

  /** Raster formats the server decodes; other uploads are converted in the browser first. */
  private imageFormats: string[] | undefined;

  setEditorNonce(nonce: string, imageFormats?: string[]): void {
    this.editorNonce = nonce;
    if (imageFormats?.length) this.imageFormats = imageFormats;
  }

  /** Extra headers for every request, set by editor extensions before the first call. */
  setHeaders(headers: Record<string, string>): void {
    this.extraHeaders = headers;
  }

  /** Low level request, also used by editor extensions for their own routes. */
  async request<T>(method: string, path: string, body?: unknown, isForm = false, retries = 1): Promise<T> {
    const headers: Record<string, string> = { 'X-WP-Nonce': this.bootstrap.restNonce, 'X-Visuaro-Nonce': this.editorNonce, Accept: 'application/json' };
    Object.assign(headers, this.extraHeaders);
    if (body !== undefined && !isForm) headers['Content-Type'] = 'application/json';
    let response: Response;
    try {
      const url = this.bootstrap.restUrl + path.replace(/^\//, '');
      response = await fetch(this.bootstrap.restUrl.includes('?') ? url.replace(/(\?[^?]*)\?/, '$1&') : url, { method, headers, credentials: 'same-origin', body: body === undefined ? undefined : isForm ? (body as FormData) : JSON.stringify(body) });
    } catch (error) {
      if (retries > 0 && method === 'GET') return this.request<T>(method, path, body, isForm, retries - 1);
      throw new ApiError('network', 'Network error. Check your connection and try again.', 0);
    }
    const text = await response.text();
    let data: unknown = null;
    try {
      data = text ? JSON.parse(text) : null;
    } catch {
      data = null;
    }
    if (!response.ok) {
      const err = (data ?? {}) as { code?: string; message?: string };
      throw new ApiError(err.code ?? 'error', err.message ?? `Request failed (${response.status})`, response.status);
    }
    return data as T;
  }

  config(productId: number, variationId: number): Promise<ConfigResponse> {
    return this.request('GET', `config/${productId}?variation_id=${variationId}&_=${Date.now()}`);
  }

  getDesign(uuid: string): Promise<SavedDesign> {
    return this.request('GET', `designs/${uuid}`);
  }

  saveDesign(payload: { uuid?: string; product_id: number; variation_id: number; document: DesignDocument; thumbnail?: string | null; thumbnail_view?: string; previews?: { view: string; image: string }[]; name?: string; status?: 'draft' | 'saved' }): Promise<SavedDesign> {
    const { uuid, ...body } = payload;
    return uuid ? this.request('PUT', `designs/${uuid}`, body) : this.request('POST', 'designs', body);
  }

  listDesigns(): Promise<{ designs: SavedDesign[] }> {
    return this.request('GET', 'designs');
  }

  quote(productId: number, variationId: number, quantity: number, document: DesignDocument): Promise<PriceQuote> {
    return this.request('POST', 'pricing/quote', { product_id: productId, variation_id: variationId, quantity, document });
  }

  preflight(productId: number, variationId: number, document: DesignDocument): Promise<PreflightReportDto> {
    return this.request('POST', 'preflight', { product_id: productId, variation_id: variationId, document });
  }

  async upload(file: File): Promise<AssetDto> {
    const ready = await readableImage(file, this.imageFormats);
    const form = new FormData();
    form.append('file', ready, ready.name);
    return this.request('POST', 'assets', form, true, 0);
  }

  assets(): Promise<{ assets: AssetDto[] }> {
    return this.request('GET', 'assets');
  }

  /** Shared asset for a bundled vector sticker. */
  sticker(id: string): Promise<AssetDto> {
    return this.request('POST', `stickers/${encodeURIComponent(id)}`);
  }

  deleteAsset(uuid: string): Promise<{ deleted: boolean }> {
    return this.request('DELETE', `assets/${uuid}`);
  }

  event(event: string, productId: number): void {
    void this.request('POST', 'events', { event, product_id: productId }, false, 0).catch(() => undefined);
  }

  /* AI */

  /* Collaboration */

}
