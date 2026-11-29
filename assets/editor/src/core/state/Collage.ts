import type { ImageLayer } from '../../types/document';
import { newId } from './LayerFactory';

export interface CollageOptions {
  /** Print area size in points. */
  width: number;
  height: number;
  cols: number;
  rows: number;
  /** Space between photos and around the edge, in points. */
  gap: number;
  margin: number;
  /** Cells the large centre photo spans in each direction (0 for none). */
  centre: number;
  cornerRadius: number;
}

export interface CollageCell {
  x: number;
  y: number;
  w: number;
  h: number;
  main: boolean;
}

const whole = (v: number, lo: number, hi: number): number => Math.min(hi, Math.max(lo, Math.round(Number.isFinite(v) ? v : lo)));

/**
 * A photo collage grid: columns by rows of equal cells inside a margin, with
 * an optional large photo in the middle spanning several cells. Cells are
 * listed in reading order with the large photo where its top row starts.
 */
export function collageCells(o: CollageOptions): CollageCell[] {
  const cols = whole(o.cols, 1, 30);
  const rows = whole(o.rows, 1, 30);
  const centre = whole(o.centre, 0, Math.min(cols, rows));
  const gap = Math.max(0, o.gap);
  const margin = Math.max(0, o.margin);
  const cw = (o.width - 2 * margin - (cols - 1) * gap) / cols;
  const ch = (o.height - 2 * margin - (rows - 1) * gap) / rows;
  if (!(cw > 0.5 && ch > 0.5)) return [];
  const c0 = Math.floor((cols - centre) / 2);
  const r0 = Math.floor((rows - centre) / 2);
  const inCentre = (c: number, r: number): boolean => centre > 1 && c >= c0 && c < c0 + centre && r >= r0 && r < r0 + centre;
  const cells: CollageCell[] = [];
  for (let r = 0; r < rows; r++) {
    for (let c = 0; c < cols; c++) {
      if (inCentre(c, r)) {
        if (c === c0 && r === r0) cells.push({ x: margin + c * (cw + gap), y: margin + r * (ch + gap), w: centre * cw + (centre - 1) * gap, h: centre * ch + (centre - 1) * gap, main: true });
        continue;
      }
      cells.push({ x: margin + c * (cw + gap), y: margin + r * (ch + gap), w: cw, h: ch, main: false });
    }
  }
  return cells;
}

/** Empty photo frames for the cells, locked in place and required, named in reading order. */
export function collageFrames(cells: CollageCell[], o: Pick<CollageOptions, 'cornerRadius'>, names: { main: string; photo: string }): ImageLayer[] {
  let n = 0;
  return cells.map((cell) => ({
    id: newId('f'), type: 'image', name: cell.main ? names.main : `${names.photo} ${++n}`,
    x: cell.x, y: cell.y, width: cell.w, height: cell.h, rotation: 0, scaleX: 1, scaleY: 1, opacity: 1, blendMode: 'normal',
    visible: true, locked: false, editable: true, removable: false, lockTransform: true, flipX: false, flipY: false, strokeWidth: 0,
    assetId: '', source: 'upload', format: 'raster', fit: 'cover', label: cell.main ? names.main : '', allowDistortion: false, frame: true,
    mask: 'none', cornerRadius: Math.max(0, Math.min(o.cornerRadius, Math.min(cell.w, cell.h) / 2)),
  }));
}
