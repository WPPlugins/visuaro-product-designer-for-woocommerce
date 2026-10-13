import type { Command } from './Command';

interface Entry {
  undo: Command;
  redo: Command;
  label: string;
  key: string | null;
  at: number;
}

/**
 * Inverse command stack. Consecutive edits of the same layer property within
 * a short window are merged so a slider drag produces one undo step.
 */
export class HistoryStack {
  private undoStack: Entry[] = [];
  private redoStack: Entry[] = [];

  constructor(private limit = 200) {}

  push(undo: Command, redo: Command, label: string, mergeKey: string | null): void {
    const last = this.undoStack[this.undoStack.length - 1];
    if (mergeKey && last && last.key === mergeKey && Date.now() - last.at < 800) {
      last.redo = redo;
      last.at = Date.now();
      this.redoStack = [];
      return;
    }
    this.undoStack.push({ undo, redo, label, key: mergeKey, at: Date.now() });
    if (this.undoStack.length > this.limit) this.undoStack.shift();
    this.redoStack = [];
  }

  /** Marks the current entry as finished so the next edit starts a new undo step. */
  seal(): void {
    const last = this.undoStack[this.undoStack.length - 1];
    if (last) last.at = 0;
  }

  popUndo(): Entry | undefined {
    const entry = this.undoStack.pop();
    if (entry) this.redoStack.push(entry);
    return entry;
  }

  popRedo(): Entry | undefined {
    const entry = this.redoStack.pop();
    if (entry) this.undoStack.push(entry);
    return entry;
  }

  canUndo(): boolean {
    return this.undoStack.length > 0;
  }

  canRedo(): boolean {
    return this.redoStack.length > 0;
  }

  labels(): string[] {
    return this.undoStack.map((e) => e.label);
  }

  /** Labels that can be redone, next redo first. */
  redoLabels(): string[] {
    return this.redoStack.map((e) => e.label).reverse();
  }

  clear(): void {
    this.undoStack = [];
    this.redoStack = [];
  }
}
