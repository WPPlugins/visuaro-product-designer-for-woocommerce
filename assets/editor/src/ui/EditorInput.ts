import type { Editor } from './Editor';

const isTyping = (t: EventTarget | null): t is HTMLElement => t instanceof HTMLInputElement || t instanceof HTMLTextAreaElement || t instanceof HTMLSelectElement || (t instanceof HTMLElement && t.isContentEditable);

/**
 * Keyboard and clipboard routing for the studio. Order: fields keep their
 * keys (except global shortcuts), then the active tool (pen Enter, brush
 * brackets), then arrow nudges, then the command registry. Paste uses the
 * native event so images copied from other apps upload straight away.
 */
export function bindStudioKeys(e: Editor): () => void {
  const onKey = (ev: KeyboardEvent): void => {
    const root = e.rootEl;
    if (!root.isConnected || ev.defaultPrevented) return;
    const target = ev.target as HTMLElement | null;
    if (target && target !== document.body && !root.contains(target)) return;
    if (root.querySelector('.dsgn-dialog') || e.menus.isOpen || !root.querySelector('.dsgn-palette[hidden]')) return;
    if (isTyping(target)) {
      if (ev.key === 'Escape') target.blur();
      e.commands.handleKey(ev, true);
      return;
    }
    if (ev.key === 'Tab' && target && target !== document.body && target !== e.canvas) return;
    if (e.tool().key?.(ev)) {
      ev.preventDefault();
      return;
    }
    const arrows: Record<string, [number, number]> = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
    const arrow = arrows[ev.key];
    if (arrow && !ev.metaKey && !ev.ctrlKey && !ev.altKey && e.store.selection.length) {
      ev.preventDefault();
      const step = ev.shiftKey ? 10 : 1;
      e.actions.nudge(arrow[0] * step, arrow[1] * step);
      return;
    }
    e.commands.handleKey(ev, false);
  };
  const onPaste = (ev: ClipboardEvent): void => {
    if (!e.rootEl.isConnected || isTyping(ev.target)) return;
    const files = Array.from(ev.clipboardData?.files ?? []).filter((f) => /^image\//.test(f.type));
    ev.preventDefault();
    if (files.length) void e.studio.uploadAndPlace(files);
    else e.studio.paste(false);
  };
  const onCopy = (ev: ClipboardEvent): void => {
    if (!e.rootEl.isConnected || isTyping(ev.target) || !e.store.selection.length) return;
    ev.preventDefault();
    if (e.studio.copy()) ev.clipboardData?.setData('text/plain', e.store.selectedLayers().map((l) => (l.type === 'text' ? l.text : l.name)).join('\n'));
  };
  const onCut = (ev: ClipboardEvent): void => {
    if (!e.rootEl.isConnected || isTyping(ev.target) || !e.store.selection.length) return;
    ev.preventDefault();
    e.studio.cut();
  };
  window.addEventListener('keydown', onKey);
  document.addEventListener('paste', onPaste);
  document.addEventListener('copy', onCopy);
  document.addEventListener('cut', onCut);
  return () => {
    window.removeEventListener('keydown', onKey);
    document.removeEventListener('paste', onPaste);
    document.removeEventListener('copy', onCopy);
    document.removeEventListener('cut', onCut);
  };
}
