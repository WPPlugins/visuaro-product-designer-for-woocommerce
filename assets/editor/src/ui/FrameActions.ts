import type { Editor } from './Editor';
import type { AssetDto } from '../types/config';
import type { ImageLayer, Layer } from '../types/document';
import { hitList } from '../core/scene/HitTester';
import { isFrozen } from '../core/state/LayerConstraints';
import { coverCrop, fillPatch, frameZoom, framesIn, isEmptyFrame, isFrame, zoomFrame } from '../core/state/PhotoFrame';

/**
 * Photo frames in the designer: which frame a new photo goes into, filling,
 * replacing, zooming and re-centring the photo. Only the asset and the crop
 * change, so a frame the store locked in place stays where it is.
 */
export class FrameActions {
  constructor(private e: Editor) {}

  /** Customers may put their own photos in frames when the product allows uploads. */
  uploadsAllowed(): boolean {
    return this.e.authoring || this.e.config.config.settings.allow_uploads !== false;
  }

  /** Label painted in empty frames, or null when nothing can be added (they then show nothing, like the print file). */
  hint(): string | null {
    return this.uploadsAllowed() ? this.e.t('frameAddPhoto') : null;
  }

  /** The customer may put a photo in this frame and move it inside. */
  canFill(l: Layer | undefined | null): l is ImageLayer {
    return isFrame(l) && !l.locked && !isFrozen(l) && (this.e.authoring || l.editable !== false) && this.uploadsAllowed();
  }

  /**
   * Where a new photo goes: the frame under a dropped point, else the selected
   * frame, else the first empty frame on this side. Null places it as a new image.
   */
  target(at?: { x: number; y: number }, skip: Set<string> = new Set()): ImageLayer | null {
    const view = this.e.store.view();
    if (!view) return null;
    if (at) {
      const hit = this.frameAt(view.layers, at.x, at.y);
      return hit && !skip.has(hit.id) ? hit : null;
    }
    const selected = this.e.store.selectedLayers();
    const first = selected.length === 1 ? selected[0] : undefined;
    // One photo replaces the selected frame's photo; later photos of the same batch go to empty frames.
    if (this.canFill(first) && !skip.has(first.id) && (skip.size === 0 || !first.assetId)) return first;
    return framesIn(view.layers).find((f) => isEmptyFrame(f) && this.canFill(f) && !skip.has(f.id)) ?? null;
  }

  private frameAt(layers: Layer[], x: number, y: number): ImageLayer | null {
    let list = layers;
    for (let depth = 0; depth < 8; depth++) {
      const hit = hitList(list, x, y);
      if (!hit) return null;
      if (hit.type !== 'group') return this.canFill(hit) ? hit : null;
      list = hit.children;
    }
    return null;
  }

  fill(id: string, asset: AssetDto): void {
    const layer = this.e.store.layer(id);
    if (!this.canFill(layer)) return;
    this.e.registerAsset(asset);
    this.e.updateLayer(id, fillPatch(layer, asset) as Partial<Layer>, null, 'Add photo');
    this.e.store.select([id]);
    this.e.announce(this.e.t('framePhotoAdded'));
  }

  /** Opens the file picker and puts the chosen photo in the frame. */
  pick(id: string): void {
    if (!this.canFill(this.e.store.layer(id))) return;
    this.e.studio.pickFiles(false, async (files) => {
      const file = files[0];
      if (!file) return;
      this.e.announce(`${this.e.t('uploading')} ${file.name}`);
      const asset = await this.e.api.upload(file).catch((error: Error) => { this.e.announce(`${this.e.t('uploadFailed')}: ${error.message}`); return null; });
      if (asset) this.fill(id, asset);
    });
  }

  /** Puts an uploaded or chosen photo in a frame when there is one to fill; returns the frame id, or null to place it as a new image. */
  place(asset: AssetDto, at?: { x: number; y: number }, skip?: Set<string>): string | null {
    const frame = this.target(at, skip);
    if (!frame) return null;
    this.fill(frame.id, asset);
    return frame.id;
  }

  photoOf(l: ImageLayer): AssetDto | undefined {
    return l.assetId ? this.e.assets.get(l.assetId) : undefined;
  }

  zoomOf(l: ImageLayer): number {
    const photo = this.photoOf(l);
    return photo ? frameZoom(l, photo) : 1;
  }

  setZoom(id: string, zoom: number, final: boolean): void {
    const layer = this.e.store.layer(id);
    if (!this.canFill(layer)) return;
    const photo = this.photoOf(layer);
    if (!photo) return;
    this.e.updateLayer(id, { crop: zoomFrame(layer, photo, zoom) } as Partial<Layer>, final ? null : `frame-zoom:${id}`, 'Zoom photo');
  }

  /** Back to the whole photo, centred. */
  fit(id: string): void {
    const layer = this.e.store.layer(id);
    if (!this.canFill(layer)) return;
    const photo = this.photoOf(layer);
    if (photo) this.e.updateLayer(id, { crop: coverCrop(photo, layer, 1) } as Partial<Layer>, null, 'Fit photo');
  }
}
