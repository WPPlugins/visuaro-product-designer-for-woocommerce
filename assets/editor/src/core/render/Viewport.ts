/**
 * Maps document points to screen pixels. The document origin is the print
 * area's top left corner; zoom is screen pixels per point.
 */
export class Viewport {
  zoom = 1;
  panX = 0;
  panY = 0;
  width = 0;
  height = 0;
  dpr = 1;

  fit(areaWidth: number, areaHeight: number, padding = 48): void {
    if (this.width <= 0 || this.height <= 0) return;
    const zoom = Math.min((this.width - padding * 2) / Math.max(1, areaWidth), (this.height - padding * 2) / Math.max(1, areaHeight));
    this.zoom = Math.max(0.02, Math.min(zoom, 40));
    this.panX = (this.width - areaWidth * this.zoom) / 2;
    this.panY = (this.height - areaHeight * this.zoom) / 2;
  }

  docToScreen(x: number, y: number): { x: number; y: number } {
    return { x: x * this.zoom + this.panX, y: y * this.zoom + this.panY };
  }

  screenToDoc(x: number, y: number): { x: number; y: number } {
    return { x: (x - this.panX) / this.zoom, y: (y - this.panY) / this.zoom };
  }

  /** Zoom around a screen point so the point under the cursor stays put. */
  zoomAt(factor: number, sx: number, sy: number): void {
    const before = this.screenToDoc(sx, sy);
    this.zoom = Math.max(0.02, Math.min(40, this.zoom * factor));
    const after = this.docToScreen(before.x, before.y);
    this.panX += sx - after.x;
    this.panY += sy - after.y;
  }
}
