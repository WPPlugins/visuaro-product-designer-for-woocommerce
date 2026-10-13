/**
 * Browser side image conversion before upload. Servers differ: many PHP
 * builds cannot read WebP, AVIF, TIFF or HEIC, and browsers cannot show TIFF
 * or HEIC. When the destination cannot use a file's format, the browser
 * decodes it (where it can) and uploads a PNG instead, so the image still
 * previews, prints and embeds. Files it cannot decode go up unchanged and the
 * server explains what to do.
 */

const EXTENSIONS: Record<string, string> = {
  jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp', avif: 'image/avif',
  svg: 'image/svg+xml', tif: 'image/tiff', tiff: 'image/tiff', heic: 'image/heic', heif: 'image/heic',
};

/** Formats every browser displays; admin mockups only need these. */
export const WEB_DISPLAY = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif', 'image/svg+xml'];

/** Accept attribute for file pickers that take any image. */
export const IMAGE_ACCEPT = 'image/*,.svg,.webp,.avif,.gif,.tif,.tiff,.heic,.heif';

export function imageType(file: File): string {
  const ext = /\.([a-z0-9]+)$/i.exec(file.name)?.[1]?.toLowerCase() ?? '';
  return EXTENSIONS[ext] ?? file.type;
}

/**
 * The file itself when the destination reads its format, otherwise a PNG (or,
 * for very large photos, a high quality JPEG) decoded by the browser.
 *
 * @param readable Mime types the destination can use; undefined means anything.
 */
export async function readableImage(file: File, readable: string[] | undefined, maxBytes = 20 * 1024 * 1024): Promise<File> {
  const type = imageType(file);
  if (!readable || type === 'image/svg+xml' || readable.includes(type) || !type.startsWith('image/')) return file;
  let bitmap: ImageBitmap;
  try {
    bitmap = await createImageBitmap(file);
  } catch {
    return file;
  }
  const canvas = document.createElement('canvas');
  canvas.width = bitmap.width;
  canvas.height = bitmap.height;
  canvas.getContext('2d')?.drawImage(bitmap, 0, 0);
  bitmap.close();
  const base = file.name.replace(/\.[^.]+$/, '') || 'image';
  const png = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'));
  if (png && (png.size <= maxBytes || !readable.includes('image/jpeg'))) return new File([png], `${base}.png`, { type: 'image/png' });
  const jpeg = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.95));
  return jpeg ? new File([jpeg], `${base}.jpg`, { type: 'image/jpeg' }) : file;
}
