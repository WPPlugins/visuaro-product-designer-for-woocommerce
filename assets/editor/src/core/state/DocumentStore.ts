import type { DesignDocument, Layer, View } from '../../types/document';
import { HistoryStack } from '../history/HistoryStack';
import { findLayer, type Command } from '../history/Command';

export type StoreChange = { type: 'document'; label: string } | { type: 'selection' } | { type: 'view' };
type Listener = (change: StoreChange) => void;

/**
 * Holds the immutable document, the selection and the active view. All
 * mutations go through execute() so history and change notifications stay
 * consistent. Rendering subscribes here and never touches state directly.
 */
export type CommandSource = 'local' | 'remote';
export type CommandListener = (command: Command, source: CommandSource) => void;

export class DocumentStore {
  private document: DesignDocument;
  private listeners = new Set<Listener>();
  private history = new HistoryStack();
  private selected: string[] = [];
  private activeView: string;
  public dirty = false;

  constructor(doc: DesignDocument) {
    this.document = doc;
    this.activeView = doc.views[0]?.id ?? 'front';
  }

  get doc(): DesignDocument {
    return this.document;
  }

  get selection(): string[] {
    return this.selected;
  }

  get activeViewId(): string {
    return this.activeView;
  }

  private commandListeners = new Set<CommandListener>();

  /** Checked before a local edit is applied; returns why it is refused, or null. Undo, redo, remote and trusted commands skip it. */
  guard: ((before: DesignDocument, after: DesignDocument) => string | null) | null = null;

  /** Told when the guard refuses an edit. */
  onRefused: ((reason: string) => void) | null = null;

  /** Observe applied commands (local edits, undo, redo and remote ops) for collaboration or analytics. */
  onCommand(listener: CommandListener): () => void {
    this.commandListeners.add(listener);
    return () => this.commandListeners.delete(listener);
  }

  private emitCommand(command: Command, source: CommandSource): void {
    this.commandListeners.forEach((l) => l(command, source));
  }

  /** Apply a command from another collaborator without touching the undo history. */
  applyExternal(command: Command): void {
    const after = command.apply(this.document);
    if (after === this.document) return;
    this.document = after;
    this.dirty = true;
    this.pruneSelection();
    this.emitCommand(command, 'remote');
    this.notify({ type: 'document', label: command.label });
  }

  subscribe(listener: Listener): () => void {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  }

  private notify(change: StoreChange): void {
    this.listeners.forEach((listener) => listener(change));
  }

  /**
   * Apply a command and record it. mergeKey groups rapid repeats (drags) into one undo step.
   */
  execute(command: Command, mergeKey: string | null = null): void {
    const before = this.document;
    const after = command.apply(before);
    if (after === before) return;
    if (this.guard && !command.trusted) {
      const reason = this.guard(before, after);
      if (reason) {
        this.onRefused?.(reason);
        return;
      }
    }
    this.history.push(command.invert(before), command, command.label, mergeKey);
    this.document = after;
    this.dirty = true;
    this.pruneSelection();
    this.emitCommand(command, 'local');
    this.notify({ type: 'document', label: command.label });
  }

  /** End a merge window (for example on pointer up). */
  seal(): void {
    this.history.seal();
  }

  undo(): void {
    const entry = this.history.popUndo();
    if (!entry) return;
    this.document = entry.undo.apply(this.document);
    this.dirty = true;
    this.pruneSelection();
    this.emitCommand(entry.undo, 'local');
    this.notify({ type: 'document', label: 'Undo' });
  }

  redo(): void {
    const entry = this.history.popRedo();
    if (!entry) return;
    this.document = entry.redo.apply(this.document);
    this.dirty = true;
    this.pruneSelection();
    this.emitCommand(entry.redo, 'local');
    this.notify({ type: 'document', label: 'Redo' });
  }

  canUndo(): boolean {
    return this.history.canUndo();
  }

  canRedo(): boolean {
    return this.history.canRedo();
  }

  historyLabels(): string[] {
    return this.history.labels();
  }

  /** Done steps (oldest first) and undone steps (next redo first) for the history panel. */
  historyState(): { done: string[]; undone: string[] } {
    return { done: this.history.labels(), undone: this.history.redoLabels() };
  }

  /** Step backwards or forwards until exactly `done` steps are applied. */
  goToHistory(done: number): void {
    let guard = 500;
    while (this.history.labels().length > done && this.history.canUndo() && guard-- > 0) this.undo();
    while (this.history.labels().length < done && this.history.canRedo() && guard-- > 0) this.redo();
  }

  replaceDocument(doc: DesignDocument, keepHistory = false): void {
    this.document = doc;
    if (!keepHistory) this.history.clear();
    this.activeView = doc.views.find((v) => v.id === this.activeView)?.id ?? doc.views[0]?.id ?? 'front';
    this.selected = [];
    this.dirty = false;
    this.notify({ type: 'document', label: 'Load' });
    this.notify({ type: 'selection' });
  }

  select(ids: string[]): void {
    const next = ids.filter((id) => !!this.layer(id));
    if (next.length === this.selected.length && next.every((id, i) => id === this.selected[i])) return;
    this.selected = next;
    this.notify({ type: 'selection' });
  }

  setActiveView(id: string): void {
    if (!this.document.views.some((v) => v.id === id) || id === this.activeView) return;
    this.activeView = id;
    this.selected = [];
    this.notify({ type: 'view' });
    this.notify({ type: 'selection' });
  }

  view(id: string = this.activeView): View | undefined {
    return this.document.views.find((v) => v.id === id);
  }

  layer(id: string): Layer | undefined {
    return findLayer(this.document, id)?.layer;
  }

  viewIdOf(layerId: string): string | null {
    return findLayer(this.document, layerId)?.view.id ?? null;
  }

  selectedLayers(): Layer[] {
    return this.selected.map((id) => this.layer(id)).filter((l): l is Layer => !!l);
  }

  private pruneSelection(): void {
    const remaining = this.selected.filter((id) => !!this.layer(id));
    if (remaining.length !== this.selected.length) {
      this.selected = remaining;
      this.notify({ type: 'selection' });
    }
  }
}
