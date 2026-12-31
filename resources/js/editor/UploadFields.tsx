import { FieldLabel, useGetPuck } from '@puckeditor/core';
import type { ChangeEvent } from 'react';

import { GalleryControls } from './GalleryControls';
import { MediaPicker } from './MediaPicker';
import { TagInput } from './TagInput';
import { runUploads, useProgress } from './uploadProgress';
import { type Attachment, explain, formatSize, type Photo, type Track, uploadAttachment, uploadPhoto, uploadSettings, uploadTrack } from './uploads';

export interface GalleryItem {
  photo: Photo;
  alt: string;
  caption: string;
  focus?: string;
}

interface FieldProps<T> {
  field: { label?: string };
  name: string;
  value: T;
  onChange: (value: T) => void;
}

/**
 * Uploads files into the block being edited. Puck's own onChange writes to whichever
 * block is selected when it is called, which may be another one by the time an upload ends.
 */
function useUploadInto<T, V>(name: string, upload: (file: File) => Promise<T>, add: (value: V, uploaded: T) => V) {
  const getPuck = useGetPuck();
  const blockId = String(getPuck().selectedItem?.props.id);
  const target = `${blockId}/${name}`;
  const progress = useProgress(target);

  const insert = (uploaded: T) => {
    const { dispatch, getItemById, getSelectorForId } = getPuck();
    const block = getItemById(blockId);
    const place = getSelectorForId(blockId);
    // The block may have been deleted meanwhile.
    if (block && place) {
      const props = { ...block.props, [name]: add(block.props[name] as V, uploaded) };
      dispatch({ type: 'replace', destinationIndex: place.index, destinationZone: place.zone, data: { ...block, props } });
    }
  };

  const start = (files: File[]) =>
    runUploads(target, files, async (file) => insert(await upload(file)), explain);

  return { ...progress, start, insert };
}

interface ChooserProps {
  label: string;
  accept: string;
  multiple?: boolean;
  waiting: number;
  problem: string;
  onChoose: (files: File[]) => void;
}

function Chooser({ label, accept, multiple = false, waiting, problem, onChoose }: ChooserProps) {
  const choose = (event: ChangeEvent<HTMLInputElement>) => {
    const files = [...(event.target.files ?? [])];
    event.target.value = ''; // So the same file can be chosen again.
    if (files.length > 0) {
      onChoose(files);
    }
  };

  return (
    <>
      <label className="upload-button">
        {waiting > 0 ? `Uploading${waiting > 1 ? `, ${waiting} left` : ''}…` : label}
        <input type="file" className="sr-only" accept={accept} multiple={multiple} disabled={waiting > 0} onChange={choose} />
      </label>
      {problem && (
        <p role="alert" className="field-error">
          {problem}
        </p>
      )}
    </>
  );
}

function thumbnail(photo: Photo): string {
  return `/media/${photo.key}/${photo.widths[0]}.webp`;
}

export function PhotoField({ field, name, value, onChange }: FieldProps<Photo | null>) {
  const { waiting, problem, start, insert } = useUploadInto<Photo, Photo | null>(name, uploadPhoto, (_old, photo) => photo);

  return (
    <FieldLabel label={field.label ?? ''} el="div">
      {value && <img src={thumbnail(value)} alt="" className="upload-photo" />}
      <div className="upload-row">
        <Chooser label={value ? 'Replace image' : 'Choose an image'} accept="image/*" waiting={waiting} problem={problem} onChoose={(files) => void start(files)} />
        <MediaPicker kind="photo" disabled={waiting > 0} onPick={insert} />
        {value && (
          <button type="button" className="upload-button" onClick={() => onChange(null)}>
            Remove
          </button>
        )}
      </div>
    </FieldLabel>
  );
}

export function PhotosField({ field, name, value: items, onChange }: FieldProps<GalleryItem[]>) {
  const { waiting, problem, start, insert } = useUploadInto<Photo, GalleryItem[]>(name, uploadPhoto, (old, photo) => [...old, { photo, alt: '', caption: '' }]);

  const change = (index: number, text: Partial<GalleryItem>) => onChange(items.map((item, at) => (at === index ? { ...item, ...text } : item)));
  const move = (from: number, to: number) => {
    const item = items[from];
    if (!item || from === to || !items[to]) return;
    const next = [...items];
    next.splice(from, 1);
    next.splice(to, 0, item);
    onChange(next);
  };

  return (
    <FieldLabel label={field.label ?? ''} el="div">
      <ol className="upload-list">
        {items.map(({ photo, alt, caption, focus }, index) => (
          <li key={`${photo.key}-${index}`} className="upload-item">
            <GalleryControls index={index} src={thumbnail(photo)} focus={focus} onFocus={(focus) => change(index, { focus })} move={move} />
            <input type="text" className="field" aria-label={`Description of photo ${index + 1}`} placeholder="Describe it for blind readers" value={alt} onChange={(event) => change(index, { alt: event.target.value })} />
            <TagInput label={`Caption of photo ${index + 1}`} isLabelHidden placeholder="Caption (optional)" max={500} isOneLine value={caption} onChange={(text) => change(index, { caption: text })} />
            <div className="upload-row">
              <button type="button" className="upload-button" disabled={index === 0} aria-label={`Move photo ${index + 1} earlier`} onClick={() => move(index, index - 1)}>
                Up
              </button>
              <button type="button" className="upload-button" disabled={index === items.length - 1} aria-label={`Move photo ${index + 1} later`} onClick={() => move(index, index + 1)}>
                Down
              </button>
              <button type="button" className="upload-button" aria-label={`Remove photo ${index + 1}`} onClick={() => onChange(items.filter((_item, at) => at !== index))}>
                Remove
              </button>
            </div>
          </li>
        ))}
      </ol>
      <Chooser label={items.length > 0 ? 'Add more images' : 'Choose images'} accept="image/*" multiple waiting={waiting} problem={problem} onChoose={(files) => void start(files)} />
      <MediaPicker kind="photo" disabled={waiting > 0} onPick={insert} />
    </FieldLabel>
  );
}

export function FileField({ field, name, value }: FieldProps<Attachment | null>) {
  const { waiting, problem, start, insert } = useUploadInto<Attachment, Attachment | null>(name, uploadAttachment, (_old, file) => file);
  const { fileTypes, maxBytes } = uploadSettings();

  return (
    <FieldLabel label={field.label ?? ''} el="div">
      {value && (
        <p className="upload-name">
          {value.name} ({formatSize(value.size)})
        </p>
      )}
      <Chooser label={value ? 'Replace file' : 'Choose a file'} accept={fileTypes} waiting={waiting} problem={problem} onChoose={(files) => void start(files)} />
      <MediaPicker kind="file" disabled={waiting > 0} onPick={insert} />
      <p className="field-hint">PDF, Word, Excel, CSV or text, up to {formatSize(maxBytes)}.</p>
    </FieldLabel>
  );
}

export function TrackField({ field, name, value }: FieldProps<Track | null>) {
  const { waiting, problem, start, insert } = useUploadInto<Track, Track | null>(name, uploadTrack, (_old, track) => track);

  return (
    <FieldLabel label={field.label ?? ''} el="div">
      {value && <p className="upload-name">{value.name}</p>}
      <Chooser label={value ? 'Replace track' : 'Choose a GPX file'} accept=".gpx" waiting={waiting} problem={problem} onChoose={(files) => void start(files)} />
      <MediaPicker kind="track" disabled={waiting > 0} onPick={insert} />
      <p className="field-hint">Export a GPX file from your watch or app. Times and heart rate are not kept.</p>
    </FieldLabel>
  );
}
