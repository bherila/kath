import { csrfToken } from './csrfToken';

/** What a block keeps about a photo. Laravel fills this in from its own records. */
export interface Photo {
  key: string;
  width: number;
  height: number;
  widths: number[];
}

export interface Attachment {
  key: string;
  name: string;
  size: number;
}

/** One way of showing a track, with lengths in meters. */
export interface TrackVersion {
  key: string;
  distance: number;
  gain: number | null;
  high: number | null;
}

export interface Track {
  key: string;
  name: string;
  /** Without its start and end. Null if that leaves nothing. */
  hidden: TrackVersion | null;
  whole: TrackVersion;
}

export interface UploadSettings {
  libraryUrl: string;
  photosUrl: string;
  filesUrl: string;
  tracksUrl: string;
  maxBytes: number;
  maxPhotoSide: number;
  fileTypes: string;
}

let settings: UploadSettings | undefined;

export function configureUploads(value: UploadSettings): void {
  settings = value;
}

export function uploadSettings(): UploadSettings {
  if (!settings) {
    throw new Error('Uploads are not configured.');
  }
  return settings;
}

/** An error whose message is meant for the editor to read. */
class UploadError extends Error {}

export function explain(error: unknown): string {
  return error instanceof UploadError ? error.message : 'The upload failed. Try again.';
}

type PhotoSettings = Pick<UploadSettings, 'photosUrl' | 'maxBytes' | 'maxPhotoSide'>;

export async function uploadPhoto(file: File, options: PhotoSettings = uploadSettings()): Promise<Photo> {
  return send<Photo>(options.photosUrl, 'photo', await shrink(file, options), file.name.replace(/\.[^.]+$/, '') + '.jpg');
}

export async function uploadAttachment(file: File): Promise<Attachment> {
  checkSize(file);
  return send<Attachment>(uploadSettings().filesUrl, 'file', file, file.name);
}

export async function uploadTrack(file: File, options: Pick<UploadSettings, 'tracksUrl' | 'maxBytes'> = uploadSettings()): Promise<Track> {
  checkSize(file, options.maxBytes);
  return send<Track>(options.tracksUrl, 'track', file, file.name);
}

function checkSize(file: File, maxBytes = uploadSettings().maxBytes): void {
  if (file.size > maxBytes) {
    throw new UploadError(`That file is over ${formatSize(maxBytes)}.`);
  }
}

async function send<T>(url: string, field: string, body: Blob, name: string): Promise<T> {
  if (!navigator.onLine) throw new UploadError('Reconnect to upload files.');
  const form = new FormData();
  form.append(field, body, name);

  let response: Response;
  try {
    response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrfToken() }, body: form });
  } catch {
    throw new UploadError('No connection. Try again.');
  }
  if (response.ok) {
    return (await response.json()) as T;
  }
  if (response.status === 401 || response.status === 403 || response.status === 419) {
    throw new UploadError('You’re signed out. Sign in again in another tab, then try again.');
  }
  if (response.status === 413) {
    throw new UploadError('That file is larger than the server accepts.');
  }
  if (response.status === 422) {
    throw new UploadError(((await response.json()) as { message: string }).message);
  }
  throw new UploadError('The site had a problem. Try again.');
}

/**
 * Draws the photo again at a size worth sending. That turns it the right way up, and
 * leaves the place it was taken behind before anything is sent.
 */
async function shrink(file: File, { maxPhotoSide, maxBytes }: PhotoSettings): Promise<Blob> {
  let photo: ImageBitmap;
  try {
    photo = await createImageBitmap(file, { imageOrientation: 'from-image' });
  } catch {
    throw new UploadError(`This browser can’t open ${file.name}. Save it as a JPEG and try again.`);
  }

  const { width, height } = fitWithin(photo, maxPhotoSide);
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const context = canvas.getContext('2d');
  if (!context) {
    throw new UploadError('This browser can’t prepare photos.');
  }
  // JPEG has no transparency, and would show it as black.
  context.fillStyle = '#fff';
  context.fillRect(0, 0, width, height);
  context.imageSmoothingQuality = 'high';
  context.drawImage(photo, 0, 0, width, height);
  photo.close();

  for (const quality of [0.9, 0.8, 0.7, 0.5]) {
    const blob = await new Promise<Blob | null>((resolve) => {
      canvas.toBlob(resolve, 'image/jpeg', quality);
    });
    if (blob && blob.size <= maxBytes) {
      return blob;
    }
  }
  throw new UploadError('That photo is larger than the server accepts.');
}

export function fitWithin({ width, height }: { width: number; height: number }, side: number): { width: number; height: number } {
  const scale = Math.min(1, side / Math.max(width, height));
  return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
}

export function formatSize(bytes: number): string {
  return bytes >= 1024 * 1024 ? `${Number((bytes / (1024 * 1024)).toFixed(1))} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
