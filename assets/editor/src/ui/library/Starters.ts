import type { GroupLayer, Layer, TextLayer } from '../../types/document';
import { createShape, createText, newId } from '../../core/state/LayerFactory';
import { fitOneLine } from '../../engine/text/TextEngine';

export interface Starter {
  id: string;
  labelKey: string;
  build(w: number, h: number, font: string, ink: string): Layer[];
}

function text(value: string, font: string, size: number, w: number, patch: Partial<TextLayer> = {}): TextLayer {
  const layer = createText(value, font, w);
  layer.fontSize = size;
  layer.width = w;
  layer.height = size * 1.25;
  layer.align = 'center';
  Object.assign(layer, patch);
  fitOneLine(layer);
  return layer;
}

/** Ready made compositions built from editable layers and sized to the print area. */
export const STARTERS: Starter[] = [
  { id: 'statement', labelKey: 'starterStatement', build: (w, hgt, font, ink) => {
    const a = text('GOOD VIBES', font, w / 6.5, w * 0.9, { fontWeight: 800, fill: ink, letterSpacing: 2 });
    const b = text('only', font, w / 14, w * 0.9, { fontStyle: 'italic', fill: ink });
    a.x = w * 0.05; a.y = hgt * 0.36; b.x = w * 0.05; b.y = a.y + a.height;
    return [a, b];
  } },
  { id: 'badge', labelKey: 'starterBadge', build: (w, hgt, font, ink) => {
    const size = Math.min(w, hgt) * 0.7;
    const ring = createShape('ellipse', size);
    ring.fill = 'transparent'; ring.stroke = ink; ring.strokeWidth = size / 40; ring.x = (w - size) / 2; ring.y = (hgt - size) / 2;
    const arc = text('ADVENTURE CLUB', font, size / 11, size * 0.9, { curve: 160, fontWeight: 700, fill: ink, letterSpacing: 3 });
    arc.x = (w - arc.width) / 2; arc.y = ring.y + size * 0.12;
    const mid = text('EST. 2026', font, size / 7, size * 0.8, { fontWeight: 800, fill: ink });
    mid.x = (w - mid.width) / 2; mid.y = hgt / 2 - mid.height / 2 + size * 0.09;
    return [ring, arc, mid];
  } },
  { id: 'sunset', labelKey: 'starterSunset', build: (w, hgt, font, ink) => {
    const size = Math.min(w, hgt) * 0.6;
    const sun = createShape('ellipse', size);
    sun.gradient = { type: 'linear', angle: 90, stops: [{ offset: 0, color: '#facc15' }, { offset: 1, color: '#ec4899' }] };
    sun.x = (w - size) / 2; sun.y = hgt * 0.14;
    const stripes: Layer[] = [0, 1, 2].map((i) => { const r = createShape('rect', size); r.height = size / 18; r.fill = '#ffffff'; r.x = sun.x; r.y = sun.y + size * (0.58 + i * 0.13); return r; });
    const word = text('SUNSET', font, w / 7, w * 0.9, { fontWeight: 900, fill: ink, letterSpacing: 6 });
    word.x = w * 0.05; word.y = sun.y + size + hgt * 0.03;
    return [sun, ...stripes, word];
  } },
  { id: 'team', labelKey: 'starterTeam', build: (w, hgt, font, ink) => {
    const name = text('WILLIAMS', font, w / 8, w * 0.9, { fontWeight: 800, fill: ink, letterSpacing: 4 });
    const num = text('23', font, w / 2.2, w * 0.9, { fontWeight: 900, fill: ink });
    name.x = w * 0.05; name.y = hgt * 0.12; num.x = w * 0.05; num.y = name.y + name.height;
    return [name, num];
  } },
  { id: 'love', labelKey: 'starterLove', build: (w, hgt, font, ink) => {
    const size = Math.min(w, hgt) * 0.36;
    const heart = createShape('heart', size);
    heart.fill = '#ef4444'; heart.x = (w - size) / 2; heart.y = hgt * 0.2;
    const line = text('made with love', font, w / 11, w * 0.9, { fontStyle: 'italic', fill: ink });
    line.x = w * 0.05; line.y = heart.y + size + hgt * 0.04;
    return [heart, line];
  } },
  { id: 'stack', labelKey: 'starterStack', build: (w, hgt, font, ink) => {
    return ['EAT', 'SLEEP', 'CREATE', 'REPEAT'].map((word, i) => {
      const l = text(word, font, w / 7.5, w * 0.9, { fontWeight: i === 2 ? 900 : 600, fill: i === 2 ? '#2563eb' : ink, letterSpacing: 3 });
      l.x = w * 0.05; l.y = hgt * 0.18 + i * l.height;
      return l;
    });
  } },
];

/** Wraps a starter's layers in a group so it moves as one; double click edits the text inside. */
export function starterGroup(starter: Starter, name: string, w: number, h: number, font: string, ink: string): GroupLayer {
  const children = starter.build(w, h, font, ink);
  return { id: newId('g'), type: 'group', name, x: 0, y: 0, width: w, height: h, rotation: 0, scaleX: 1, scaleY: 1, opacity: 1, blendMode: 'normal', visible: true, locked: false, editable: true, removable: true, flipX: false, flipY: false, strokeWidth: 0, children };
}
