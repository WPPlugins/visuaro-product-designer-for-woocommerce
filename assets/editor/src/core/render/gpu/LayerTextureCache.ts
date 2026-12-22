import type { Layer } from '../../../types/document';
import { paintLayer, type PaintContext } from '../LayerPainter';

export interface LayerTile {
  canvas: HTMLCanvasElement;
  scale: number;
  key: string;
  version: number;
  /** Extra margin in layer units around the box, so overflow (curved text, shadows, strokes) is not clipped. */
  pad: number;
}

/**
 * Rasterises each layer once into its own bitmap, keyed by everything that
 * changes its pixels (content, size, fill, text) but not by position,
 * rotation, opacity or blend mode. Moving or fading a layer therefore never
 * re-rasterises it; the GPU only re-composites. Tiles are capped at 2048 px
 * and evicted least recently used under a memory budget.
 */
export class LayerTextureCache {
  private tiles = new Map<string, LayerTile>();
  private order: string[] = [];
  private version = 0;
  private bytes = 0;
  private readonly budget = 256 * 1024 * 1024;

  constructor(private paint: PaintContext) {}

  private contentKey(layer: Layer): string {
    const { x: _x, y: _y, rotation: _r, opacity: _o, blendMode: _b, visible: _v, locked: _l, ...rest } = layer as Layer & Record<string, unknown>;
    return JSON.stringify(rest);
  }

  /**
   * Bitmap while something is dragged: the sharp one when it is there already
   * (moving and rotating never change it), otherwise a quick half size one.
   */
  liveTile(layer: Layer, targetScale: number): LayerTile | null {
    return this.sharp(layer, targetScale) ?? this.tile(layer, targetScale / 2);
  }

  private sharp(layer: Layer, targetScale: number): LayerTile | null {
    const { scale, w, h } = this.measure(layer, targetScale);
    if (w > 2048 || h > 2048) return this.sharp(layer, targetScale / 2);
    return this.tiles.get(this.keyOf(layer, scale)) ?? null;
  }

  private keyOf(layer: Layer, scale: number): string {
    return `${layer.id}:${scale}:${this.contentKey(layer)}`;
  }

  private measure(layer: Layer, targetScale: number): { scale: number; pad: number; w: number; h: number } {
    const scale = Math.min(8, Math.max(0.05, this.quantize(targetScale)));
    const pad = this.padFor(layer);
    return { scale, pad, w: Math.max(1, Math.ceil((layer.width + pad * 2) * scale)), h: Math.max(1, Math.ceil((layer.height + pad * 2) * scale)) };
  }

  /** Bitmap for a layer at (roughly) the requested device scale. */
  tile(layer: Layer, targetScale: number): LayerTile | null {
    const { scale, pad, w, h } = this.measure(layer, targetScale);
    if (w > 2048 || h > 2048) return this.tile(layer, targetScale / 2);
    const key = this.keyOf(layer, scale);
    const hit = this.tiles.get(key);
    if (hit) {
      hit.version = ++this.version;
      return hit;
    }
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    if (!ctx) return null;
    // Fill the bitmap exactly: it is stretched over the layer's box, and a rounded edge would shimmer while resizing.
    ctx.scale(w / (layer.width + pad * 2), h / (layer.height + pad * 2));
    ctx.translate(pad, pad);
    const flat = { ...layer, x: 0, y: 0, rotation: 0, opacity: 1, blendMode: 'normal', scaleX: 1, scaleY: 1, flipX: false, flipY: false } as Layer;
    paintLayer(ctx, flat, this.paint);
    const tile: LayerTile = { canvas, scale, key, version: ++this.version, pad };
    this.tiles.set(key, tile);
    this.order.push(key);
    this.bytes += w * h * 4;
    this.evict();
    return tile;
  }

  private padFor(layer: Layer): number {
    let pad = 2 + (layer.strokeWidth || 0);
    if (layer.shadow) pad += layer.shadow.blur * 2 + Math.max(Math.abs(layer.shadow.x), Math.abs(layer.shadow.y));
    if (layer.type === 'text') {
      pad += layer.fontSize * 0.5;
      if (layer.curve) pad += Math.max(layer.width, layer.fontSize * Math.max(1, layer.text.length) * 0.7);
    }
    return Math.min(pad, 4096);
  }

  private quantize(scale: number): number {
    return Math.pow(2, Math.ceil(Math.log2(scale)));
  }

  private evict(): void {
    while (this.bytes > this.budget && this.order.length > 1) {
      const key = this.order.shift();
      if (!key) break;
      const tile = this.tiles.get(key);
      if (tile) {
        this.bytes -= tile.canvas.width * tile.canvas.height * 4;
        this.tiles.delete(key);
      }
    }
  }

  /** Drop tiles of layers that draw bitmaps; called when an image finishes loading. */
  invalidateImages(): void {
    for (const [key, tile] of Array.from(this.tiles.entries())) {
      if (!key.includes('"type":"image"') && !key.includes('"type":"placeholder"')) continue;
      this.bytes -= tile.canvas.width * tile.canvas.height * 4;
      this.tiles.delete(key);
      this.order = this.order.filter((k) => k !== key);
    }
  }

  clear(): void {
    this.tiles.clear();
    this.order = [];
    this.bytes = 0;
  }

  size(): number {
    return this.tiles.size;
  }
}
