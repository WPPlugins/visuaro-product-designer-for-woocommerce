/** Maps the composited artwork's pixels (for example a print colour simulation). Applied at idle by Canvas2D. */
export interface PixelFilter {
  readonly active: boolean;
  apply(data: ImageData): void;
}

export interface SnapGuide {
  axis: 'x' | 'y';
  pos: number;
}

/** Common surface for the Canvas2D, WebGL2 and WebGPU renderers. */
export interface Renderer {
  proxy: boolean;
  hoverId: string | null;
  showGuides: boolean;
  accent: string;
  pixelFilter: PixelFilter | null;
  overlayPainter: ((ctx: CanvasRenderingContext2D) => void) | null;
  /** Layer being edited in place (text); not painted so the live editor is the only copy on screen. */
  editingId: string | null;
  /** Smart guide lines in document space, shown while dragging. */
  guides: SnapGuide[];
  /** Grid spacing in millimetres, 0 hides the grid. */
  gridMm: number;
  invalidate(): void;
  setProxy(on: boolean): void;
  start(): void;
  stop(): void;
  resize(): void;
  snapshot(viewId: string, maxSize?: number, withMockup?: boolean): Promise<string | null>;
  /** Backend name for diagnostics. */
  readonly backend: 'canvas2d' | 'webgl2' | 'webgpu';
  /** Frame time statistics (ms) since the last call. */
  stats(): { frames: number; avgMs: number; maxMs: number };
}
