import { h } from '../dom';

let current: { el: HTMLElement; close: () => void } | null = null;

export interface PopoverOptions {
  placement?: 'bottom-start' | 'bottom-end' | 'right-start' | 'top-start';
  className?: string;
  onClose?: () => void;
  /** Label for screen readers. */
  label?: string;
}

/**
 * Floating panel anchored to an element. One popover at a time; closes on
 * outside press, Escape and scroll of the page. On narrow screens it docks
 * to the bottom of the viewport like a sheet.
 */
export function openPopover(anchor: HTMLElement, content: HTMLElement, opts: PopoverOptions = {}): () => void {
  current?.close();
  const host = anchor.closest<HTMLElement>('.dsgn-editor') ?? document.body;
  const el = h('div', { class: `dsgn-popover ${opts.className ?? ''}`, role: 'dialog', 'aria-label': opts.label ?? '' }, content);
  host.appendChild(el);
  const narrow = window.matchMedia('(max-width: 600px)').matches;
  const place = (): void => {
    if (narrow) {
      el.classList.add('is-sheet');
      return;
    }
    const a = anchor.getBoundingClientRect();
    const r = el.getBoundingClientRect();
    const placement = opts.placement ?? 'bottom-start';
    let left = placement === 'bottom-end' ? a.right - r.width : placement === 'right-start' ? a.right + 8 : a.left;
    let top = placement === 'right-start' ? a.top : placement === 'top-start' ? a.top - r.height - 8 : a.bottom + 6;
    left = Math.max(8, Math.min(left, window.innerWidth - r.width - 8));
    if (top + r.height > window.innerHeight - 8) top = Math.max(8, a.top - r.height - 6);
    el.style.left = `${left}px`;
    el.style.top = `${top}px`;
  };
  place();
  requestAnimationFrame(place);
  const onDown = (e: PointerEvent): void => {
    const target = e.target as Node;
    if (!el.contains(target) && !anchor.contains(target) && !(target instanceof Element && target.closest('.dsgn-popover'))) close();
  };
  const onKey = (e: KeyboardEvent): void => {
    if (e.key === 'Escape') {
      e.stopPropagation();
      close();
      anchor.focus();
    }
  };
  const close = (): void => {
    if (!el.isConnected) return;
    el.remove();
    document.removeEventListener('pointerdown', onDown, true);
    window.removeEventListener('keydown', onKey, true);
    window.removeEventListener('resize', close);
    if (current?.el === el) current = null;
    opts.onClose?.();
  };
  setTimeout(() => {
    document.addEventListener('pointerdown', onDown, true);
    window.addEventListener('keydown', onKey, true);
    window.addEventListener('resize', close);
  }, 0);
  current = { el, close };
  return close;
}

export function closePopover(): void {
  current?.close();
}
