import type { ProductConfigDto, SavedDesign } from '../types/config';
import type { Layer } from '../types/document';
import type { Editor } from './Editor';
import type { EditorCommand, MenuGroup } from './commands/CommandRegistry';
import type { MenuItem } from './commands/menus';
import { MENUS } from './commands/menus';

/** A panel shown in the right hand dock. */
export interface ExtensionPanel {
  el: HTMLElement;
  update(): void;
}

/** A dock tab contributed by an extension. */
export interface ExtensionDockTab {
  name: string;
  group: 'inspect' | 'stack' | 'paint';
  icon: string;
}

/** Menu entries contributed by an extension, inserted before an existing item or at the end. */
export interface ExtensionMenuItems {
  menu: MenuGroup;
  before?: string;
  items: MenuItem[];
}

/** A tile on the start card. */
export interface StartAction {
  label: string;
  hint: string;
  icon: string;
  run(): void;
}

/** A status bar toggle backed by a registered command. */
export interface ExtensionToggle {
  command: string;
  icon: string;
  on: boolean;
}

/**
 * Editor extension. Every hook is optional; the editor calls them at fixed
 * points so add-ons can extend the studio without the core knowing about them.
 */
export interface EditorExtension {
  id: string;
  /** Extra request headers for every REST call (read once at boot). */
  headers?(e: Editor): Record<string, string>;
  /** Load the starting design instead of the default saved design lookup. Return null to fall through. */
  loadDesign?(e: Editor): Promise<SavedDesign> | null;
  /** Runs after the config and document load, before the shell is built. */
  setup?(e: Editor): void | Promise<void>;
  /** Adjusts the product configuration loaded after the shopper chose another variation, before the design is fitted to it. */
  nextConfig?(e: Editor, config: ProductConfigDto): ProductConfigDto;
  /** Commands registered with the command registry. */
  commands?(e: Editor): EditorCommand[];
  menuItems?: ExtensionMenuItems[];
  dockTabs?: ExtensionDockTab[];
  /** Dock panels keyed by dock tab name. */
  panels?(e: Editor): Record<string, ExtensionPanel>;
  /** Whether a contributed dock tab is available right now. */
  panelAvailable?(e: Editor, name: string): boolean;
  /** Runs once the renderer is mounted (canvas listeners, pixel filters). */
  mount?(e: Editor): void;
  /** Paints on top of the canvas overlay layer in screen space. */
  overlay?(e: Editor, ctx: CanvasRenderingContext2D): void;
  /** Elements added to the app bar before the preflight pill. */
  appBarStart?(e: Editor): HTMLElement[];
  /** Elements added to the app bar before the primary button. */
  appBarEnd?(e: Editor): HTMLElement[];
  /** Return false to hide the price in the app bar. */
  showPrice?(e: Editor): boolean;
  /** Icon for the primary button. Return null to keep the cart. */
  primaryIcon?(e: Editor): string | null;
  /** Label for the primary (add to cart) button. Return null to keep the default. */
  primaryLabel?(e: Editor): string | null;
  /** Replaces add to cart. Return null to keep the default. */
  primaryAction?(e: Editor): Promise<void> | null;
  /** Return false to switch autosave off. */
  autosave?(e: Editor): boolean;
  /** Buttons in the contextual options bar for a single selected image. */
  imageButtons?(e: Editor): HTMLElement[];
  /** Extra detail under a colour field (for example a print colour readout). */
  colorDetails?(e: Editor, hex: string, apply: (hex: string) => void): HTMLElement | null;
  /** Extra controls in the Product section of the properties panel. */
  productControls?(e: Editor): HTMLElement[];
  /** Extra sections at the end of the properties panel for one selected layer. */
  layerSections?(e: Editor, layer: Layer): HTMLElement[];
  /** Extra ways to begin on the start card of a blank design. */
  startActions?(e: Editor): StartAction[];
  /** Adds content at the top of the ready-made designs (starters) library panel. */
  starters?(e: Editor, body: HTMLElement): void;
  statusToggles?(e: Editor): ExtensionToggle[];
  /** Command ids added to the shortcut sheet, by group label key. */
  shortcuts?: Record<string, string[]>;
  /** Runs after each document change. */
  documentChanged?(e: Editor): void;
  destroy?(e: Editor): void;
}

const registry: EditorExtension[] = [];
let menusApplied = false;

/** Registers an extension. Must run before the editor boots. */
export function registerExtension(extension: EditorExtension): void {
  if (!registry.some((x) => x.id === extension.id)) registry.push(extension);
}

export function extensions(): readonly EditorExtension[] {
  return registry;
}

/** Collects one hook's results across all extensions. */
export function collect<T>(pick: (x: EditorExtension) => T[] | undefined | null): T[] {
  return registry.flatMap((x) => pick(x) ?? []);
}

/** First non-null result of a hook. */
export function first<T>(pick: (x: EditorExtension) => T | null | undefined): T | null {
  for (const x of registry) {
    const value = pick(x);
    if (value !== null && value !== undefined) return value;
  }
  return null;
}

/** Inserts extension menu items into the menu bar once. */
export function applyMenuItems(): void {
  if (menusApplied) return;
  menusApplied = true;
  for (const add of collect((x) => x.menuItems)) {
    const menu = MENUS.find((m) => m.id === add.menu);
    if (!menu) continue;
    const at = add.before ? menu.items.indexOf(add.before) : -1;
    if (at >= 0) menu.items.splice(at, 0, ...add.items);
    else menu.items.push(...add.items);
  }
}
