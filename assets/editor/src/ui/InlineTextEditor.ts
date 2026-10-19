import type { Layer, TextLayer } from '../types/document';
import { h } from './dom';
import type { Editor } from './Editor';
import { fontString } from '../engine/text/TextEngine';
import { RemoveLayerCommand } from '../core/history/Command';
import { isAuthoring, isFrozen, isRemovable } from '../core/state/LayerConstraints';

/**
 * In place text editing. The textarea sits exactly over the layer's box and
 * copies its typography (font, weight, style, size at the current zoom,
 * colour, letter spacing, line height, alignment, case and rotation), wraps
 * inside the layer width and grows as lines are added. The canvas copy is
 * hidden while editing so only one version of the text is on screen.
 * Curved text is edited as plain text on a light card.
 */
export function openInlineTextEditor(e: Editor, id: string): HTMLTextAreaElement | null {
  const layer = e.store.layer(id);
  if (!layer || (layer.type !== 'text' && layer.type !== 'field') || layer.locked || isFrozen(layer)) return null;
  const z = e.viewport.zoom;
  const stage = e.canvas.parentElement!;
  const tl = e.viewport.docToScreen(layer.x, layer.y);
  const text: TextLayer | null = layer.type === 'text' ? layer : null;
  const size = layer.fontSize * z;
  const curved = !!text && text.curve !== 0;
  const width = Math.max(40, layer.width * Math.abs(layer.scaleX) * z);
  const minHeight = Math.max(size * (text?.lineHeight ?? 1.2), layer.height * Math.abs(layer.scaleY) * z);
  const fill = layer.fill && layer.fill !== 'transparent' ? layer.fill : '#111827';
  const ta = h('textarea', { class: `dsgn-inline-text ${curved ? 'is-plain' : ''}`, 'aria-label': e.t('addText'), spellcheck: 'true', autocapitalize: 'off' }) as HTMLTextAreaElement;
  Object.assign(ta.style, {
    left: `${tl.x}px`,
    top: `${tl.y}px`,
    width: `${width}px`,
    height: `${minHeight}px`,
    font: fontString(text ?? { fontStyle: 'normal', fontWeight: 400, fontFamily: layer.fontFamily }, Math.max(4, size)),
    lineHeight: String(text?.lineHeight ?? 1.2),
    letterSpacing: `${(text?.letterSpacing ?? 0) * z}px`,
    textAlign: text?.align ?? 'left',
    textTransform: text?.uppercase ? 'uppercase' : 'none',
    textDecoration: text?.underline ? 'underline' : 'none',
    color: curved ? '#111827' : fill,
    transform: layer.rotation ? `rotate(${layer.rotation}deg)` : 'none',
  });
  ta.value = text ? text.text : layer.type === 'field' ? layer.value : '';
  // The store's maximum length (a longer text that was already there is kept but cannot grow).
  if (text && text.maxChars > 0 && !isAuthoring()) ta.maxLength = Math.max(text.maxChars, Array.from(text.text).length);
  if (text?.label) ta.setAttribute('aria-label', text.label);
  const key = text ? 'text' : 'value';
  const grow = (): void => {
    ta.style.height = 'auto';
    ta.style.height = `${Math.max(minHeight, ta.scrollHeight)}px`;
  };
  ta.addEventListener('input', () => {
    e.updateLayer(id, { [key]: ta.value } as Partial<Layer>, `edit:${id}`, 'Text');
    grow();
  });
  let done = false;
  const finish = (): void => {
    if (done) return;
    done = true;
    try {
      ta.remove();
    } catch {
      /* already being detached by the removal that fired this blur */
    }
    if (e.textEditor === ta) e.textEditor = null;
    if (e.renderer.editingId === id) e.renderer.editingId = null;
    const viewId = e.store.viewIdOf(id);
    const current = e.store.layer(id);
    if (text && viewId && ta.value.trim() === '' && current && isRemovable(current)) e.store.execute(new RemoveLayerCommand(viewId, id, 'Delete'));
    e.store.seal();
    e.renderer.invalidate();
    e.canvas.focus({ preventScroll: true });
  };
  ta.addEventListener('blur', finish);
  ta.addEventListener('keydown', (ev) => {
    ev.stopPropagation();
    if (ev.key === 'Escape' || (ev.key === 'Enter' && (ev.metaKey || ev.ctrlKey))) {
      ev.preventDefault();
      ta.blur();
    }
  });
  ta.addEventListener('pointerdown', (ev) => ev.stopPropagation());
  stage.appendChild(ta);
  grow();
  ta.focus({ preventScroll: true });
  ta.select();
  return ta;
}
