import type { Editor } from './Editor';
import { CONTEXT_CANVAS, CONTEXT_SELECTION } from './commands/menus';

/** Right click and long press menu, built from the shared command registry. */
export class ContextMenu {
  constructor(private e: Editor) {}

  show(x: number, y: number, layerId: string | null): void {
    this.e.menus.openAt(x, y, layerId || this.e.store.selection.length ? CONTEXT_SELECTION : CONTEXT_CANVAS);
  }

  hide(): void {
    this.e.menus.close();
  }
}
