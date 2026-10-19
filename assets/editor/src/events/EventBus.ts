/**
 * Typed event bus. Every event is also dispatched on window as a CustomEvent
 * named "visuaro:{domain}:{event}" so themes and other scripts can listen
 * without importing the SDK.
 */
export interface EditorEvents {
  /** total is the price shown when the editor opens, currency an ISO 4217 code ('' when the page does not provide one). */
  'editor:ready': { productId: number; total: number; currency: string };
  'editor:close': Record<string, never>;
  'design:changed': { label: string };
  'design:saved': { id: string; hash: string; total: number; currency: string };
  'design:loaded': { id: string };
  'layer:added': { id: string; type: string };
  'layer:removed': { id: string };
  'selection:changed': { ids: string[] };
  'view:changed': { viewId: string };
  'price:updated': { total: number; unitPrice: number };
  'preflight:updated': { passed: boolean; blockers: number };
  /** total is the latest server price quote for the design (one unit), currency an ISO 4217 code. */
  'cart:add': { designId: string; hash: string; total: number; currency: string };
  'export:complete': { format: string };
  'error': { message: string };
}

type Handler<T> = (payload: T) => void;

export class EventBus {
  private handlers = new Map<string, Set<Handler<unknown>>>();

  on<K extends keyof EditorEvents>(name: K, handler: Handler<EditorEvents[K]>): () => void {
    const set = this.handlers.get(name) ?? new Set();
    set.add(handler as Handler<unknown>);
    this.handlers.set(name, set);
    return () => set.delete(handler as Handler<unknown>);
  }

  emit<K extends keyof EditorEvents>(name: K, payload: EditorEvents[K]): void {
    this.handlers.get(name)?.forEach((handler) => {
      try {
        handler(payload);
      } catch (error) {
        console.error('[visuaro] listener failed', name, error);
      }
    });
    if (typeof window !== 'undefined') {
      window.dispatchEvent(new CustomEvent(`visuaro:${name}`, { detail: payload }));
    }
  }
}
