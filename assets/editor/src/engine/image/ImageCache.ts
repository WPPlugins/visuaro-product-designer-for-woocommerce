/**
 * Decodes images off the main thread where possible and caches the result
 * by URL. The renderer asks for a bitmap and gets null until it is ready,
 * then a change notification triggers a repaint.
 */
export class ImageCache {
  private cache = new Map<string, ImageBitmap | HTMLImageElement>();
  private pending = new Map<string, Promise<void>>();
  private listeners = new Set<() => void>();

  onChange(listener: () => void): () => void {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  }

  get(url: string): ImageBitmap | HTMLImageElement | null {
    const hit = this.cache.get(url);
    if (hit) return hit;
    if (!this.pending.has(url)) void this.load(url);
    return null;
  }

  async load(url: string): Promise<void> {
    if (this.cache.has(url)) return;
    const existing = this.pending.get(url);
    if (existing) return existing;
    const task = (async () => {
      try {
        const isSvg = /\.svg(\?|$)/i.test(url) || url.startsWith('data:image/svg');
        if (!isSvg && typeof createImageBitmap === 'function') {
          const response = await fetch(url, { credentials: 'same-origin' });
          if (!response.ok) throw new Error(`HTTP ${response.status}`);
          const blob = await response.blob();
          if (blob.type.includes('svg')) {
            // Signed file links hide the extension; SVG cannot become an ImageBitmap, so decode it as an element.
            const objectUrl = URL.createObjectURL(blob);
            try {
              this.cache.set(url, await this.loadElement(objectUrl));
            } finally {
              URL.revokeObjectURL(objectUrl);
            }
          } else {
            this.cache.set(url, await createImageBitmap(blob));
          }
        } else {
          this.cache.set(url, await this.loadElement(url));
        }
      } catch (error) {
        console.warn('[visuaro] image failed', url, error);
      } finally {
        this.pending.delete(url);
        this.listeners.forEach((l) => l());
      }
    })();
    this.pending.set(url, task);
    return task;
  }

  private loadElement(url: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
      const img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = () => resolve(img);
      img.onerror = () => reject(new Error('image failed'));
      img.src = url;
    });
  }

  size(url: string): { width: number; height: number } | null {
    const image = this.cache.get(url);
    if (!image) return null;
    return { width: image.width, height: image.height };
  }
}
