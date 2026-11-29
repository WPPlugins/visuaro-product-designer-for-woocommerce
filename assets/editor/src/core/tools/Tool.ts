import type { DocumentStore } from '../state/DocumentStore';
import type { Viewport } from '../render/Viewport';
import type { Renderer } from '../render/Renderer';
import type { Workspace, ToolId } from '../state/Workspace';
import type { PrintAreaDto } from '../../types/config';
import type { Layer } from '../../types/document';

/** What a tool may touch. Implemented by the editor. */
export interface ToolHost {
  store: DocumentStore;
  viewport: Viewport;
  renderer: Renderer;
  workspace: Workspace;
  canvas: HTMLCanvasElement;
  t(key: string): string;
  areaFor(viewId: string): PrintAreaDto | undefined;
  activeArea(): PrintAreaDto | undefined;
  editText(id: string): void;
  addLayer(layer: Layer, select?: boolean): void;
  duplicateSelected(offset?: number): void;
  sampleColor(x: number, y: number): string | null;
  applyColor(hex: string): void;
  defaultFont(): string;
  setTool(id: ToolId): void;
  viewportChanged(): void;
  /** Pixel size of an uploaded or library image. */
  assetSize(assetId: string): { width: number; height: number } | undefined;
  /** The customer may put a photo in this photo frame and move it inside. */
  canFillFrame(layer: Layer): boolean;
  /** Opens the file picker for a photo frame. */
  pickFramePhoto(id: string): void;
  announce(text: string): void;
}

export interface ToolPointer {
  /** Canvas pixels. */
  sx: number;
  sy: number;
  /** Document points. */
  x: number;
  y: number;
  shift: boolean;
  alt: boolean;
  mod: boolean;
  button: number;
  touch: boolean;
}

export interface Tool {
  readonly id: ToolId;
  /** Status bar hint key. */
  readonly hintKey: string;
  down(p: ToolPointer): void;
  move(p: ToolPointer, dragging: boolean): void;
  up(p: ToolPointer): void;
  cursor(p: ToolPointer | null): string;
  /** Screen space drawing on top of the canvas (previews, marquee, anchors). */
  overlay?(ctx: CanvasRenderingContext2D): void;
  /** Return true when the key was consumed. */
  key?(e: KeyboardEvent): boolean;
  cancel?(): void;
  dblclick?(p: ToolPointer): boolean;
}

export const MM_TO_PT = 72 / 25.4;

export function rgbaHex(hex: string, alpha: number): string {
  const v = parseInt(hex.replace('#', '').slice(0, 6), 16);
  return `rgba(${(v >> 16) & 255},${(v >> 8) & 255},${v & 255},${alpha})`;
}

/** Small rounded label drawn in screen space (dimensions, angles, hints). */
export function drawBadge(ctx: CanvasRenderingContext2D, text: string, x: number, y: number, accent: string): void {
  ctx.save();
  ctx.font = '600 11px Inter, system-ui, sans-serif';
  const w = ctx.measureText(text).width + 12;
  ctx.fillStyle = accent;
  ctx.beginPath();
  ctx.roundRect(x - w / 2, y, w, 20, 5);
  ctx.fill();
  ctx.fillStyle = '#fff';
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText(text, x, y + 10.5);
  ctx.restore();
}
