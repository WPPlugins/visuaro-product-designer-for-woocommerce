import { h, button, field, slider, colorInput, SWATCHES, icon } from '../../dom';
import type { EditorContext } from '../../EditorContext';
import type { Layer, Gradient } from '../../../types/document';

/** Colour effects shared by every layer type: gradient fill, shadow and glow, blend and opacity. */
export function effectsSection(ctx: EditorContext, layer: Layer, body: HTMLElement): void {
  const t = ctx.t;
  const canGradient = layer.type === 'text' || layer.type === 'shape' || layer.type === 'path';
  if (canGradient) body.appendChild(gradientControls(ctx, layer));
  body.appendChild(shadowControls(ctx, layer));
  body.appendChild(field(t('opacity'), slider(Math.round(layer.opacity * 100), 0, 100, 1, (v, final) => ctx.updateSelected({ opacity: v / 100 }, final ? null : `op:${layer.id}`, 'Opacity'))));
  const blend = h('select', { class: 'dsgn-select' }) as HTMLSelectElement;
  for (const mode of ['normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'difference', 'hue', 'color', 'luminosity']) blend.appendChild(h('option', { value: mode, selected: mode === layer.blendMode ? true : undefined }, mode));
  blend.addEventListener('change', () => ctx.updateSelected({ blendMode: blend.value as Layer['blendMode'] }, null, 'Blend'));
  body.appendChild(field(t('blend'), blend));
}

function gradientControls(ctx: EditorContext, layer: Layer): HTMLElement {
  const t = ctx.t;
  const g = layer.gradient;
  const wrap = h('div', { class: 'dsgn-effect' });
  const head = h('div', { class: 'dsgn-effect__head' },
    h('label', { class: 'dsgn-check' }, h('input', { type: 'checkbox', checked: g ? true : undefined, onChange: (e: Event) => ctx.updateSelected({ gradient: (e.target as HTMLInputElement).checked ? { type: 'linear', angle: 90, stops: [{ offset: 0, color: layer.fill ?? '#2563eb' }, { offset: 1, color: '#ec4899' }] } : undefined } as Partial<Layer>, null, 'Gradient') }), icon('check', 14), h('span', null, t('gradient'))),
  );
  wrap.appendChild(head);
  if (!g) return wrap;
  const set = (patch: Partial<Gradient>, key: string | null, label: string): void => ctx.updateSelected({ gradient: { ...(ctx.store.layer(layer.id)?.gradient ?? g), ...patch } } as Partial<Layer>, key, label);
  const type = h('div', { class: 'dsgn-actions' },
    button(t('linear'), { class: 'dsgn-btn--xs', pressed: g.type === 'linear', onClick: () => set({ type: 'linear' }, null, 'Gradient') }),
    button(t('radial'), { class: 'dsgn-btn--xs', pressed: g.type === 'radial', onClick: () => set({ type: 'radial' }, null, 'Gradient') }),
  );
  wrap.appendChild(type);
  if (g.type === 'linear') wrap.appendChild(field(t('angle'), slider(g.angle, 0, 360, 1, (v, final) => set({ angle: v }, final ? null : `ga:${layer.id}`, 'Angle'))));
  const stops = h('div', { class: 'dsgn-stops' });
  g.stops.forEach((stop, i) => {
    stops.appendChild(h('div', { class: 'dsgn-stop' },
      colorInput(stop.color, (hex, final) => set({ stops: g.stops.map((s, k) => (k === i ? { ...s, color: hex } : s)) }, final ? null : `gs:${layer.id}:${i}`, 'Gradient')),
      h('input', { type: 'range', min: 0, max: 100, value: Math.round(stop.offset * 100), class: 'dsgn-range dsgn-range--sm', onInput: (e: Event) => set({ stops: g.stops.map((s, k) => (k === i ? { ...s, offset: Number((e.target as HTMLInputElement).value) / 100 } : s)) }, `go:${layer.id}:${i}`, 'Gradient') }),
      g.stops.length > 2 ? button(t('remove'), { icon: 'close', iconOnly: true, class: 'dsgn-btn--ghost', onClick: () => set({ stops: g.stops.filter((_, k) => k !== i) }, null, 'Gradient') }) : null,
    ));
  });
  if (g.stops.length < 6) stops.appendChild(button(t('addStop'), { icon: 'plus', class: 'dsgn-btn--xs', onClick: () => set({ stops: [...g.stops, { offset: 0.5, color: '#ffffff' }].sort((a, b) => a.offset - b.offset) }, null, 'Gradient') }));
  wrap.appendChild(stops);
  const presets = h('div', { class: 'dsgn-swatches' });
  for (const [a, b2] of [['#f97316', '#ec4899'], ['#2563eb', '#06b6d4'], ['#16a34a', '#a3e635'], ['#7c3aed', '#db2777'], ['#0f172a', '#64748b'], ['#facc15', '#f97316']]) {
    presets.appendChild(h('button', { type: 'button', class: 'dsgn-swatch', style: { background: `linear-gradient(90deg, ${a}, ${b2})` }, title: `${a} ${b2}`, onClick: () => set({ stops: [{ offset: 0, color: a! }, { offset: 1, color: b2! }] }, null, 'Gradient') }));
  }
  wrap.appendChild(presets);
  return wrap;
}

function shadowControls(ctx: EditorContext, layer: Layer): HTMLElement {
  const t = ctx.t;
  const sh = layer.shadow;
  const wrap = h('div', { class: 'dsgn-effect' });
  wrap.appendChild(h('div', { class: 'dsgn-effect__head' },
    h('label', { class: 'dsgn-check' }, h('input', { type: 'checkbox', checked: sh ? true : undefined, onChange: (e: Event) => ctx.updateSelected({ shadow: (e.target as HTMLInputElement).checked ? { color: '#00000080', blur: 8, x: 3, y: 3 } : undefined } as Partial<Layer>, null, 'Shadow') }), icon('check', 14), h('span', null, t('shadow'))),
    sh ? h('span', { class: 'dsgn-actions' },
      button(t('glow'), { class: 'dsgn-btn--xs', onClick: () => ctx.updateSelected({ shadow: { color: layer.fill && layer.fill !== '#ffffff' ? layer.fill : '#38bdf8', blur: 18, x: 0, y: 0 } } as Partial<Layer>, null, 'Glow') }),
      button(t('lift'), { class: 'dsgn-btn--xs', onClick: () => ctx.updateSelected({ shadow: { color: '#00000066', blur: 14, x: 0, y: 8 } } as Partial<Layer>, null, 'Shadow') }),
    ) : null,
  ));
  if (!sh) return wrap;
  const set = (patch: Partial<typeof sh>, key: string | null): void => ctx.updateSelected({ shadow: { ...(ctx.store.layer(layer.id)?.shadow ?? sh), ...patch } } as Partial<Layer>, key, 'Shadow');
  const alpha = Math.round((parseInt(sh.color.slice(7, 9) || '80', 16) / 255) * 100);
  wrap.appendChild(field(t('color'), colorInput(sh.color.slice(0, 7), (hex, final) => set({ color: hex + sh.color.slice(7) }, final ? null : `shc:${layer.id}`), SWATCHES)));
  wrap.appendChild(field(t('opacity'), slider(alpha, 0, 100, 1, (v, final) => set({ color: sh.color.slice(0, 7) + Math.round((v / 100) * 255).toString(16).padStart(2, '0') }, final ? null : `sha:${layer.id}`))));
  wrap.appendChild(field(t('blur'), slider(sh.blur, 0, 60, 1, (v, final) => set({ blur: v }, final ? null : `shb:${layer.id}`))));
  wrap.appendChild(field(t('offset'), h('div', { class: 'dsgn-inline' }, slider(sh.x, -40, 40, 1, (v, final) => set({ x: v }, final ? null : `shx:${layer.id}`)), slider(sh.y, -40, 40, 1, (v, final) => set({ y: v }, final ? null : `shy:${layer.id}`)))));
  return wrap;
}
