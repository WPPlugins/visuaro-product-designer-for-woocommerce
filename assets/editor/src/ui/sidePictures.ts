import type { Editor } from './Editor';

export interface SidePictures {
  thumbnail: string | null;
  thumbnail_view: string;
  previews: { view: string; image: string }[];
}

const SIZE = 480;
const MAX_SIDES = 12;

/** A picture of every side that has something on it. The first one is the thumbnail of the design. */
export async function sidePictures(e: Editor): Promise<SidePictures> {
  const used = e.store.doc.views.filter((v) => v.layers.length > 0).map((v) => v.id).slice(0, MAX_SIDES);
  const first = used[0] ?? e.store.activeViewId;
  const thumbnail = await e.renderer.snapshot(first, SIZE, true);
  const previews: SidePictures['previews'] = [];
  for (const view of used.slice(1)) {
    const image = await e.renderer.snapshot(view, SIZE, true).catch(() => null);
    if (image) previews.push({ view, image });
  }
  return { thumbnail, thumbnail_view: first, previews };
}
