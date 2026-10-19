import type { DesignDocument, Layer, View } from '../../types/document';

/**
 * Commands are pure functions over the immutable document. Each command can
 * produce its inverse given the pre-apply document, which is what the history
 * stack stores, so undo never diffs or clones the whole world.
 */
export interface Command {
  label: string;
  /** Skips the store's constraint check (for example applying a ready-made design chosen by the customer). */
  trusted?: boolean;
  apply(doc: DesignDocument): DesignDocument;
  invert(before: DesignDocument): Command;
}

export interface LayerLocation {
  viewIndex: number;
  view: View;
  parent: Layer[];
  index: number;
  layer: Layer;
  parentId: string | null;
}

export function findLayer(doc: DesignDocument, id: string): LayerLocation | null {
  for (let viewIndex = 0; viewIndex < doc.views.length; viewIndex++) {
    const view = doc.views[viewIndex]!;
    const found = searchList(view.layers, id, null);
    if (found) return { viewIndex, view, ...found };
  }
  return null;
}

function searchList(list: Layer[], id: string, parentId: string | null): { parent: Layer[]; index: number; layer: Layer; parentId: string | null } | null {
  for (let index = 0; index < list.length; index++) {
    const layer = list[index]!;
    if (layer.id === id) return { parent: list, index, layer, parentId };
    if (layer.type === 'group') {
      const inner = searchList(layer.children, id, layer.id);
      if (inner) return inner;
    }
  }
  return null;
}

/** Replace a view's layer list immutably, sharing every untouched view. */
export function withViewLayers(doc: DesignDocument, viewId: string, layers: Layer[]): DesignDocument {
  return { ...doc, views: doc.views.map((view) => (view.id === viewId ? { ...view, layers } : view)) };
}

function mapLayers(list: Layer[], id: string, fn: (layer: Layer) => Layer | null): Layer[] {
  const out: Layer[] = [];
  for (const layer of list) {
    if (layer.id === id) {
      const next = fn(layer);
      if (next) out.push(next);
      continue;
    }
    if (layer.type === 'group') {
      const children = mapLayers(layer.children, id, fn);
      out.push(children === layer.children ? layer : { ...layer, children });
    } else {
      out.push(layer);
    }
  }
  return out;
}

export class UpdateLayerCommand implements Command {
  constructor(public viewId: string, public layerId: string, public patch: Partial<Layer>, public label = 'Edit') {}

  apply(doc: DesignDocument): DesignDocument {
    const view = doc.views.find((v) => v.id === this.viewId);
    if (!view) return doc;
    return withViewLayers(doc, this.viewId, mapLayers(view.layers, this.layerId, (layer) => ({ ...layer, ...this.patch } as Layer)));
  }

  invert(before: DesignDocument): Command {
    const found = findLayer(before, this.layerId);
    const previous: Partial<Layer> = {};
    if (found) {
      for (const key of Object.keys(this.patch) as (keyof Layer)[]) {
        (previous as Record<string, unknown>)[key] = (found.layer as unknown as Record<string, unknown>)[key];
      }
    }
    return new UpdateLayerCommand(this.viewId, this.layerId, previous, this.label);
  }
}

export class AddLayerCommand implements Command {
  constructor(public viewId: string, public layer: Layer, public index: number | null = null, public label = 'Add') {}

  apply(doc: DesignDocument): DesignDocument {
    const view = doc.views.find((v) => v.id === this.viewId);
    if (!view) return doc;
    const layers = view.layers.slice();
    layers.splice(this.index === null ? layers.length : this.index, 0, this.layer);
    return withViewLayers(doc, this.viewId, layers);
  }

  invert(): Command {
    return new RemoveLayerCommand(this.viewId, this.layer.id, this.label);
  }
}

export class RemoveLayerCommand implements Command {
  constructor(public viewId: string, public layerId: string, public label = 'Delete') {}

  apply(doc: DesignDocument): DesignDocument {
    const view = doc.views.find((v) => v.id === this.viewId);
    if (!view) return doc;
    return withViewLayers(doc, this.viewId, mapLayers(view.layers, this.layerId, () => null));
  }

  invert(before: DesignDocument): Command {
    const found = findLayer(before, this.layerId);
    if (!found) return new NoopCommand();
    return new AddLayerCommand(this.viewId, found.layer, found.parentId ? null : found.index, this.label);
  }
}

export class ReorderLayerCommand implements Command {
  constructor(public viewId: string, public layerId: string, public toIndex: number, public label = 'Reorder') {}

  apply(doc: DesignDocument): DesignDocument {
    const view = doc.views.find((v) => v.id === this.viewId);
    if (!view) return doc;
    const from = view.layers.findIndex((l) => l.id === this.layerId);
    if (from < 0) return doc;
    const layers = view.layers.slice();
    const [layer] = layers.splice(from, 1);
    layers.splice(Math.max(0, Math.min(layers.length, this.toIndex)), 0, layer!);
    return withViewLayers(doc, this.viewId, layers);
  }

  invert(before: DesignDocument): Command {
    const view = before.views.find((v) => v.id === this.viewId);
    const from = view ? view.layers.findIndex((l) => l.id === this.layerId) : 0;
    return new ReorderLayerCommand(this.viewId, this.layerId, from, this.label);
  }
}

export class UpdateDocumentCommand implements Command {
  constructor(public patch: Partial<DesignDocument>, public label = 'Document') {}

  apply(doc: DesignDocument): DesignDocument {
    return { ...doc, ...this.patch };
  }

  invert(before: DesignDocument): Command {
    const previous: Partial<DesignDocument> = {};
    for (const key of Object.keys(this.patch) as (keyof DesignDocument)[]) {
      (previous as Record<string, unknown>)[key] = before[key];
    }
    return new UpdateDocumentCommand(previous, this.label);
  }
}

export class BatchCommand implements Command {
  constructor(public commands: Command[], public label = 'Batch', public trusted = false) {}

  apply(doc: DesignDocument): DesignDocument {
    return this.commands.reduce((current, command) => command.apply(current), doc);
  }

  invert(before: DesignDocument): Command {
    const inverses: Command[] = [];
    let current = before;
    for (const command of this.commands) {
      inverses.unshift(command.invert(current));
      current = command.apply(current);
    }
    return new BatchCommand(inverses, this.label);
  }
}

/** Replaces a whole view's layer list (group, ungroup, arrange, clear). */
export class SetViewLayersCommand implements Command {
  constructor(public viewId: string, public layers: Layer[], public label = 'Arrange') {}

  apply(doc: DesignDocument): DesignDocument {
    return withViewLayers(doc, this.viewId, this.layers);
  }

  invert(before: DesignDocument): Command {
    const view = before.views.find((v) => v.id === this.viewId);
    return new SetViewLayersCommand(this.viewId, view ? view.layers : [], this.label);
  }
}

export class NoopCommand implements Command {
  label = 'Noop';
  apply(doc: DesignDocument): DesignDocument {
    return doc;
  }
  invert(): Command {
    return this;
  }
}
