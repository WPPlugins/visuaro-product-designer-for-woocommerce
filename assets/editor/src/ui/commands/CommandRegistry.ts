export type MenuGroup = 'file' | 'edit' | 'object' | 'type' | 'select' | 'view' | 'window' | 'help';

export interface EditorCommand {
  id: string;
  label: string;
  group: MenuGroup;
  /** Shortcut in the form "Mod+Shift+Z", "V", "Delete", "Mod+]" or "F7". Several alternatives separated by "|". */
  keys?: string;
  icon?: string;
  run: () => void;
  enabled?: () => boolean;
  checked?: () => boolean;
  /** Keep the shortcut active while typing in a field (Mod+S, Mod+Enter). */
  global?: boolean;
  /** Hide from menus and the palette (for example arrow nudges). */
  hidden?: boolean;
}

export const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);

interface Chord {
  mod: boolean;
  shift: boolean;
  alt: boolean;
  key: string;
}

const KEY_ALIASES: Record<string, string> = { plus: '+', minus: '-', space: ' ', esc: 'escape', del: 'delete', return: 'enter' };

function parseChord(spec: string): Chord {
  const parts = spec.split('+').filter((p, i, all) => p !== '' || (i === all.length - 1 && spec.endsWith('++')));
  const chord: Chord = { mod: false, shift: false, alt: false, key: '' };
  for (const raw of parts) {
    const part = raw.toLowerCase();
    if (part === 'mod') chord.mod = true;
    else if (part === 'shift') chord.shift = true;
    else if (part === 'alt') chord.alt = true;
    else chord.key = KEY_ALIASES[part] ?? part;
  }
  if (spec.endsWith('++')) chord.key = '+';
  return chord;
}

/** Normalised key for an event: uses the physical code for letters and digits so Shift and Alt do not change it. */
function eventKey(e: KeyboardEvent): string {
  if (/^Key[A-Z]$/.test(e.code)) return e.code.slice(3).toLowerCase();
  if (/^Digit[0-9]$/.test(e.code)) return e.code.slice(5);
  if (e.code === 'BracketLeft') return '[';
  if (e.code === 'BracketRight') return ']';
  if (e.code === 'Semicolon') return ';';
  if (e.code === 'Quote') return "'";
  if (e.code === 'Comma') return ',';
  if (e.code === 'Period') return '.';
  if (e.code === 'Slash') return '/';
  if (e.code === 'Equal') return e.shiftKey ? '+' : '=';
  if (e.code === 'Minus') return '-';
  if (e.code === 'NumpadAdd') return '+';
  if (e.code === 'NumpadSubtract') return '-';
  return e.key.toLowerCase();
}

export function matches(spec: string, e: KeyboardEvent): boolean {
  const key = eventKey(e);
  const mod = isMac ? e.metaKey : e.ctrlKey;
  return spec.split('|').some((alt) => {
    const c = parseChord(alt.trim());
    const keyOk = c.key === key || (c.key === '=' && key === '+') || (c.key === '+' && key === '=');
    return keyOk && c.mod === mod && c.alt === e.altKey && (c.shift === e.shiftKey || (c.key === '+' && !c.shift));
  });
}

/** Human readable shortcut, platform aware (first alternative only). */
export function formatKeys(spec?: string): string {
  if (!spec) return '';
  const first = spec.split('|')[0]!.trim();
  const c = parseChord(first);
  const out: string[] = [];
  if (c.mod) out.push(isMac ? '⌘' : 'Ctrl');
  if (c.alt) out.push(isMac ? '⌥' : 'Alt');
  if (c.shift) out.push(isMac ? '⇧' : 'Shift');
  const names: Record<string, string> = { delete: 'Del', backspace: 'Backspace', escape: 'Esc', enter: 'Enter', arrowleft: '←', arrowright: '→', arrowup: '↑', arrowdown: '↓', ' ': 'Space', tab: 'Tab' };
  out.push(names[c.key] ?? (c.key.length === 1 ? c.key.toUpperCase() : c.key.toUpperCase()));
  return isMac ? out.join('') : out.join('+');
}

/**
 * One list of commands drives the menu bar, context menus, the command
 * palette, the shortcuts sheet and keyboard handling, so every action has
 * a single definition, label, shortcut and enabled state.
 */
export class CommandRegistry {
  private commands = new Map<string, EditorCommand>();

  register(...commands: EditorCommand[]): void {
    for (const command of commands) this.commands.set(command.id, command);
  }

  get(id: string): EditorCommand | undefined {
    return this.commands.get(id);
  }

  all(): EditorCommand[] {
    return Array.from(this.commands.values());
  }

  isEnabled(id: string): boolean {
    const c = this.commands.get(id);
    return !!c && (c.enabled ? c.enabled() : true);
  }

  run(id: string): boolean {
    const c = this.commands.get(id);
    if (!c || (c.enabled && !c.enabled())) return false;
    c.run();
    return true;
  }

  /** Returns true when a command handled the event. */
  handleKey(e: KeyboardEvent, typing: boolean): boolean {
    for (const c of this.commands.values()) {
      if (!c.keys || (typing && !c.global)) continue;
      if (matches(c.keys, e)) {
        if (c.enabled && !c.enabled()) return false;
        e.preventDefault();
        c.run();
        return true;
      }
    }
    return false;
  }
}
