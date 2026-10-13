import type { ShapeKind } from '../../types/document';

export type ToolId = 'select' | 'hand' | 'zoom' | 'text' | 'shape' | 'pen' | 'brush' | 'eyedropper';
/** Core dock panels; extensions may add their own names. */
export type DockPanelName = 'properties' | 'preflight' | 'layers' | 'history' | 'color' | 'navigator' | (string & Record<never, never>);
export type ThemeChoice = 'dark' | 'light' | 'auto';

export interface UserGuide {
  axis: 'x' | 'y';
  /** Position in document points from the print area's top left corner. */
  pos: number;
}

export interface WorkspaceState {
  tool: ToolId;
  shapeKind: ShapeKind;
  foreground: string;
  background: string;
  colorTarget: 'fill' | 'stroke';
  brushSize: number;
  brushSmoothing: number;
  penFill: boolean;
  penStroke: number;
  rulers: boolean;
  snap: boolean;
  grid: boolean;
  printGuides: boolean;
  userGuides: boolean;
  guidesLocked: boolean;
  showMockup: boolean;
  panelsHidden: boolean;
  theme: ThemeChoice;
  guides: Record<string, UserGuide[]>;
  recentColors: string[];
  swatches: string[];
  recentFonts: string[];
  dockWidth: number;
  dockTabs: Record<string, DockPanelName>;
  dockCollapsed: Record<string, boolean>;
  sheet: DockPanelName | null;
}

const STORAGE_KEY = 'dsgn-studio-v1';

/** Settings that describe the customer's workspace rather than the design, persisted per browser. */
const PERSISTED: (keyof WorkspaceState)[] = ['foreground', 'background', 'colorTarget', 'brushSize', 'brushSmoothing', 'penFill', 'penStroke', 'rulers', 'snap', 'grid', 'printGuides', 'userGuides', 'guidesLocked', 'showMockup', 'theme', 'recentColors', 'swatches', 'recentFonts', 'dockWidth', 'dockTabs', 'dockCollapsed'];

export function defaultWorkspace(theme: ThemeChoice): WorkspaceState {
  return {
    tool: 'select',
    shapeKind: 'rect',
    foreground: '#111827',
    background: '#ffffff',
    colorTarget: 'fill',
    brushSize: 6,
    brushSmoothing: 0.5,
    penFill: false,
    penStroke: 3,
    rulers: true,
    snap: true,
    grid: false,
    printGuides: true,
    userGuides: true,
    guidesLocked: false,
    showMockup: true,
    panelsHidden: false,
    theme,
    guides: {},
    recentColors: [],
    swatches: [],
    recentFonts: [],
    dockWidth: 300,
    dockTabs: { inspect: 'properties', stack: 'layers', paint: 'color' },
    dockCollapsed: { inspect: false, stack: false, paint: false },
    sheet: null,
  };
}

/**
 * Observable editor UI state: active tool, colours, rulers and guides,
 * dock layout and theme. Separate from the design document so none of it
 * enters the undo history or the saved design.
 */
export class Workspace {
  private state: WorkspaceState;
  private listeners = new Set<(keys: (keyof WorkspaceState)[]) => void>();
  private persistTimer = 0;

  constructor(theme: ThemeChoice, private scope: string) {
    this.state = defaultWorkspace(theme);
    try {
      const raw = window.localStorage.getItem(STORAGE_KEY);
      const saved = raw ? (JSON.parse(raw) as Partial<WorkspaceState>) : {};
      for (const key of PERSISTED) {
        if (saved[key] !== undefined) (this.state as unknown as Record<string, unknown>)[key] = saved[key];
      }
      const guides = window.localStorage.getItem(`${STORAGE_KEY}:guides:${scope}`);
      if (guides) this.state.guides = JSON.parse(guides) as Record<string, UserGuide[]>;
    } catch {
      /* storage blocked: keep defaults */
    }
  }

  get s(): Readonly<WorkspaceState> {
    return this.state;
  }

  subscribe(listener: (keys: (keyof WorkspaceState)[]) => void): () => void {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  }

  set(patch: Partial<WorkspaceState>): void {
    const keys = Object.keys(patch) as (keyof WorkspaceState)[];
    const changed = keys.filter((k) => JSON.stringify(this.state[k]) !== JSON.stringify(patch[k]));
    if (!changed.length) return;
    this.state = { ...this.state, ...patch };
    this.listeners.forEach((l) => l(changed));
    window.clearTimeout(this.persistTimer);
    this.persistTimer = window.setTimeout(() => this.persist(), 250);
  }

  toggle(key: 'rulers' | 'snap' | 'grid' | 'printGuides' | 'userGuides' | 'guidesLocked' | 'showMockup' | 'panelsHidden' | 'penFill'): void {
    this.set({ [key]: !this.state[key] } as Partial<WorkspaceState>);
  }

  guidesFor(viewId: string): UserGuide[] {
    return this.state.guides[viewId] ?? [];
  }

  setGuides(viewId: string, guides: UserGuide[]): void {
    this.set({ guides: { ...this.state.guides, [viewId]: guides } });
  }

  /** Remember a used colour at the front of the recent list (max 16, unique). */
  pushRecentColor(hex: string): void {
    const value = hex.toLowerCase();
    if (!/^#[0-9a-f]{6}$/.test(value)) return;
    this.set({ recentColors: [value, ...this.state.recentColors.filter((c) => c !== value)].slice(0, 16) });
  }

  pushRecentFont(family: string): void {
    this.set({ recentFonts: [family, ...this.state.recentFonts.filter((f) => f !== family)].slice(0, 8) });
  }

  swapColors(): void {
    this.set({ foreground: this.state.background, background: this.state.foreground });
  }

  resetLayout(): void {
    const fresh = defaultWorkspace(this.state.theme);
    this.set({ dockWidth: fresh.dockWidth, dockTabs: fresh.dockTabs, dockCollapsed: fresh.dockCollapsed, panelsHidden: false, rulers: true });
  }

  private persist(): void {
    try {
      const out: Record<string, unknown> = {};
      for (const key of PERSISTED) out[key] = this.state[key];
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(out));
      window.localStorage.setItem(`${STORAGE_KEY}:guides:${this.scope}`, JSON.stringify(this.state.guides));
    } catch {
      /* ignore */
    }
  }
}
