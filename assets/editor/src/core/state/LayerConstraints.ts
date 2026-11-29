import type { DesignDocument, Layer } from '../../types/document';

/**
 * Store set constraints on layers (not editable, not removable, fixed
 * position and size, fixed text style, maximum length) and the product's
 * colour palette and font list. The document store asks checkChange() before
 * applying any customer edit, so every path (canvas, panels, shortcuts,
 * clipboard, auto fixes) is covered in one place. The server repeats the
 * checks against the original design (Domain\Preflight\ProductRules).
 */

export type ConstraintIssue = 'required' | 'moved' | 'style' | 'content' | 'tooLong' | 'flags' | 'color' | 'font';

let authoring = false;

/** Store staff authoring a ready-made design edit freely; customers are held to the constraints. */
export function setAuthoring(on: boolean): void {
  authoring = on;
}

export function isAuthoring(): boolean {
  return authoring;
}

export function isConstrained(l: Layer): boolean {
  return l.editable === false || l.removable === false || !!l.lockTransform || !!l.styleLocked || (l.type === 'text' && l.maxChars > 0);
}

/** The layer cannot be selected or changed by the customer at all. */
export function isFrozen(l: Layer): boolean {
  return l.editable === false && !authoring;
}

/** Position, size, rotation and flips are fixed (customer lock, store lock or frozen). */
export function isTransformFixed(l: Layer): boolean {
  return l.locked || ((!!l.lockTransform || l.editable === false) && !authoring);
}

/** A text whose wording may change but not its style. */
export function isStyleFixed(l: Layer): boolean {
  return (!!l.styleLocked || l.editable === false) && !authoring;
}

export function isRemovable(l: Layer): boolean {
  return authoring || (l.removable !== false && l.editable !== false);
}

const TRANSFORM_KEYS = ['x', 'y', 'width', 'height', 'rotation', 'scaleX', 'scaleY', 'flipX', 'flipY'];
const STYLE_KEYS = ['fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'align', 'lineHeight', 'letterSpacing', 'underline', 'uppercase', 'curve', 'fill', 'stroke', 'strokeWidth', 'gradient', 'shadow', 'opacity', 'blendMode', 'color', 'background', 'tint', 'shape', 'mask', 'filters'];
const CONTENT_KEYS = ['text', 'value', 'data', 'assetId', 'd', 'symbology', 'visible', 'crop'];
const FLAG_KEYS = ['editable', 'removable', 'lockTransform', 'styleLocked', 'maxChars', 'label', 'frame'];

function index(doc: DesignDocument): Map<string, Layer> {
  const out = new Map<string, Layer>();
  const walk = (layers: Layer[]): void => {
    for (const l of layers) {
      out.set(l.id, l);
      if (l.type === 'group') walk(l.children);
    }
  };
  for (const view of doc.views) walk(view.layers);
  return out;
}

const constrainedDocs = new WeakMap<DesignDocument, boolean>();

function hasConstraints(doc: DesignDocument): boolean {
  let known = constrainedDocs.get(doc);
  if (known === undefined) {
    known = false;
    for (const l of index(doc).values()) if (isConstrained(l)) { known = true; break; }
    constrainedDocs.set(doc, known);
  }
  return known;
}

function same(a: unknown, b: unknown): boolean {
  if (a === b) return true;
  if (typeof a === 'object' || typeof b === 'object') return JSON.stringify(a ?? null) === JSON.stringify(b ?? null);
  return (a ?? null) === (b ?? null);
}

function changed(a: Layer, b: Layer, keys: string[]): boolean {
  const x = a as unknown as Record<string, unknown>;
  const y = b as unknown as Record<string, unknown>;
  return keys.some((k) => !same(x[k], y[k]));
}

function length(text: string): number {
  return Array.from(text).length;
}

/** Every colour a layer sets in the designer, by property path. */
export function layerColors(l: Layer): Record<string, string> {
  const out: Record<string, string> = {};
  const p = l as unknown as Record<string, unknown>;
  if (l.type === 'group') return out;
  if (l.type !== 'image' && l.type !== 'placeholder' && typeof l.fill === 'string') out.fill = l.fill;
  if (typeof l.stroke === 'string' && l.strokeWidth > 0) out.stroke = l.stroke;
  for (const key of ['color', 'background', 'tint']) if (typeof p[key] === 'string') out[key] = p[key] as string;
  if (l.shadow) out['shadow.color'] = l.shadow.color;
  l.gradient?.stops.forEach((s, i) => { out[`gradient.${i}`] = s.color; });
  return out;
}

function colorAllowed(hex: string, palette: string[]): boolean {
  const c = hex.toLowerCase();
  return c === 'transparent' || palette.includes(c.slice(0, 7));
}

export interface ChangeOptions {
  palette: string[] | null;
  fonts: string[] | null;
}

/**
 * The first rule a document change breaks, or null when it is allowed.
 * Undo, redo, remote co-editing operations and trusted commands (applying a
 * ready-made design) are not checked.
 */
export function checkChange(before: DesignDocument, after: DesignDocument, opts: ChangeOptions): ConstraintIssue | null {
  if (authoring) return null;
  const palette = opts.palette && opts.palette.length ? opts.palette.map((c) => c.toLowerCase()) : null;
  const fonts = opts.fonts && opts.fonts.length ? opts.fonts.map((f) => f.toLowerCase()) : null;
  const constrained = hasConstraints(before);
  if (!constrained && !palette && !fonts) return null;
  const a = index(before);
  const b = index(after);
  if (constrained) {
    for (const [id, old] of a) {
      if (!isConstrained(old)) continue;
      const next = b.get(id);
      if (next === old) continue;
      if (!next || next.type !== old.type) {
        if (old.editable === false || old.removable === false) return 'required';
        continue;
      }
      if (changed(old, next, FLAG_KEYS)) return 'flags';
      const fixed = old.editable === false;
      const keys = old.type === 'text' || old.type === 'field' ? TRANSFORM_KEYS.filter((k) => k !== 'height') : TRANSFORM_KEYS;
      if ((fixed || old.lockTransform) && changed(old, next, keys)) return 'moved';
      if ((fixed || old.styleLocked) && changed(old, next, STYLE_KEYS)) return 'style';
      if (fixed && changed(old, next, CONTENT_KEYS)) return 'content';
      if (old.type === 'text' && next.type === 'text' && old.maxChars > 0 && length(next.text) > old.maxChars && length(next.text) > length(old.text)) return 'tooLong';
    }
  }
  for (const [id, next] of b) {
    const old = a.get(id);
    if (old === next) continue;
    if (palette) {
      const before = old ? layerColors(old) : {};
      for (const [key, hex] of Object.entries(layerColors(next))) if (!colorAllowed(hex, palette) && before[key] !== hex) return 'color';
    }
    if (fonts && (next.type === 'text' || next.type === 'field') && !fonts.includes(next.fontFamily.toLowerCase()) && (!old || (old as { fontFamily?: string }).fontFamily !== next.fontFamily)) return 'font';
  }
  if (palette) {
    for (const view of after.views) {
      const prev = before.views.find((v) => v.id === view.id);
      if (view.background && !colorAllowed(view.background, palette) && prev?.background !== view.background) return 'color';
    }
  }
  return null;
}

/** The palette colour closest to a colour (plain RGB distance). */
export function nearestColor(hex: string, palette: string[]): string {
  if (!palette.length || colorAllowed(hex, palette.map((c) => c.toLowerCase()))) return hex;
  const rgb = (c: string): number[] => {
    const v = parseInt(c.replace('#', '').slice(0, 6).padEnd(6, '0'), 16) || 0;
    return [(v >> 16) & 255, (v >> 8) & 255, v & 255];
  };
  const [r = 0, g = 0, bl = 0] = rgb(hex);
  let best = palette[0]!;
  let dist = Infinity;
  for (const c of palette) {
    const [r2, g2, b2] = rgb(c);
    const d = (r - r2!) ** 2 + (g - g2!) ** 2 + (bl - b2!) ** 2;
    if (d < dist) { dist = d; best = c; }
  }
  return best.toLowerCase();
}

/**
 * A new layer adjusted to the product: colours moved to the nearest palette
 * colour and fonts outside the font list replaced with the first one.
 */
export function adaptLayer(layer: Layer, palette: string[] | null, fonts: string[] | null): Layer {
  const copy = { ...layer } as Layer & Record<string, unknown>;
  if (palette && palette.length) {
    if (copy.type !== 'image' && copy.type !== 'placeholder' && typeof copy.fill === 'string') copy.fill = nearestColor(copy.fill, palette);
    if (typeof copy.stroke === 'string') copy.stroke = nearestColor(copy.stroke, palette);
    for (const key of ['color', 'background', 'tint']) if (typeof copy[key] === 'string') copy[key] = nearestColor(copy[key] as string, palette);
    if (copy.shadow) copy.shadow = { ...copy.shadow, color: nearestColor(copy.shadow.color, palette) };
    if (copy.gradient) copy.gradient = { ...copy.gradient, stops: copy.gradient.stops.map((s) => ({ ...s, color: nearestColor(s.color, palette) })) };
  }
  if (fonts && fonts.length && (copy.type === 'text' || copy.type === 'field') && !fonts.some((f) => f.toLowerCase() === copy.fontFamily.toLowerCase())) copy.fontFamily = fonts[0]!;
  if (copy.type === 'group') copy.children = copy.children.map((c) => adaptLayer(c, palette, fonts));
  return copy;
}

/** A copy made by the customer (duplicate, paste) drops the store constraints so it can be changed and removed. */
export function withoutConstraints(layer: Layer): Layer {
  const copy = { ...layer } as Layer;
  delete copy.lockTransform;
  delete copy.styleLocked;
  copy.removable = true;
  copy.editable = true;
  if (copy.type === 'text') { copy.maxChars = 0; delete copy.label; }
  if (copy.type === 'group') copy.children = copy.children.map(withoutConstraints);
  return copy;
}

export interface Placement {
  scale: number;
  x: number;
  y: number;
}

/**
 * How a view of a ready-made design is placed on a product view: unchanged
 * when the print areas match within 1%, otherwise scaled to fit and centred.
 * Mirrors ProductRules::fit() on the server.
 */
export function fitView(source: { width: number; height: number }, target: { width: number; height: number }): Placement {
  const { width: sw, height: sh } = source;
  const { width: tw, height: th } = target;
  if (!(sw > 0 && sh > 0 && tw > 0 && th > 0)) return { scale: 1, x: 0, y: 0 };
  const scale = Math.min(tw / sw, th / sh);
  if (Math.abs(scale - 1) <= 0.01 && Math.abs(tw - sw) <= sw * 0.01 && Math.abs(th - sh) <= sh * 0.01) return { scale: 1, x: 0, y: 0 };
  return { scale, x: (tw - sw * scale) / 2, y: (th - sh * scale) / 2 };
}

/** A layer moved and scaled by a placement (children too). */
export function placeLayer(layer: Layer, p: Placement): Layer {
  if (p.scale === 1 && p.x === 0 && p.y === 0) return layer;
  const s = p.scale;
  const copy = { ...layer, x: p.x + layer.x * s, y: p.y + layer.y * s, width: layer.width * s, height: layer.height * s, strokeWidth: layer.strokeWidth * s } as Layer & Record<string, unknown>;
  if (copy.shadow) copy.shadow = { ...copy.shadow, blur: copy.shadow.blur * s, x: copy.shadow.x * s, y: copy.shadow.y * s };
  if (typeof copy.fontSize === 'number') copy.fontSize = (copy.fontSize as number) * s;
  if (typeof copy.cornerRadius === 'number') copy.cornerRadius = (copy.cornerRadius as number) * s;
  if (copy.type === 'group') {
    // Group children keep absolute coordinates; the group itself stays at the origin.
    copy.x = layer.x;
    copy.y = layer.y;
    copy.children = copy.children.map((c) => placeLayer(c, p));
  }
  return copy;
}
