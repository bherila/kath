import type { Config, SlotComponent } from '@puckeditor/core';
import { type ReactNode, useEffect, useRef } from 'react';
import ReactMarkdown, { defaultUrlTransform } from 'react-markdown';

import { showTrack } from '../track/showTrack';
import { formatFeet, formatMiles } from '../track/track';
import { CollectionList } from './CollectionList';
import { type BlockType, buildFields, defaultProps, definitions } from './fields';
import { escapeLabel } from './PageLinks';
import { SharedPart } from './SharedPart';
import { useTags } from './TagInput';
import { tripRenderers } from './TripLists';
import type { GalleryItem } from './UploadFields';
import { type Attachment, formatSize, type Photo as PhotoValue, type Track as TrackValue, type TrackVersion } from './uploads';

/*
 * One React component per block type. The fields an editor can change are in
 * blocks.json, which Laravel also reads to check what is saved. To add a block,
 * add it in both places and style its class in resources/css/app.css.
 *
 * These also produce the HTML readers get, so they must work without effects or
 * event handlers, and use only tags allowed in app/Blocks/BlockHtml.php. A block that
 * moves needs its own script, as the track does.
 */

interface EditingProps {
  puck: { isEditing: boolean };
}

interface MarkdownProps extends EditingProps {
  text: string;
}

function Markdown({ text, puck }: MarkdownProps) {
  const fill = useTags(puck.isEditing, escapeLabel);
  if (text.trim() === '') {
    return <EmptyHint puck={puck}>Empty text. Select it to write.</EmptyHint>;
  }

  return (
    <div className="block-text">
      {/* The post title is the page's only h1. Photos get their own block. */}
      <ReactMarkdown
        urlTransform={(url) => url.startsWith('page:') ? url : defaultUrlTransform(url)}
        components={{
          h1: 'h2',
          a: ({ href, title, children }) =>
            href?.startsWith('page:')
              ? <a data-page={href.slice(5)} title={title}>{children}</a>
              : <a href={href} title={title}>{children}</a>,
        }}
        disallowedElements={['img']}
      >
        {fill(text)}
      </ReactMarkdown>
    </div>
  );
}

interface PictureProps {
  photo: PhotoValue;
  alt: string;
  /** For browsers that can't work the width out themselves. */
  sizes: string;
}

/** The browser picks the smallest copy that is sharp enough for the reader's screen. */
function Picture({ photo, alt, sizes }: PictureProps) {
  return (
    <img
      src={photoUrl(photo, 1600)}
      srcSet={photo.widths.map((width) => `${photoUrl(photo, width)} ${width}w`).join(', ')}
      sizes={`auto, ${sizes}`}
      width={photo.width}
      height={photo.height}
      alt={alt}
      loading="lazy"
      decoding="async"
    />
  );
}

/** The largest copy up to this width. */
function photoUrl({ key, widths }: PhotoValue, width: number): string {
  return `/media/${key}/${widths.findLast((candidate) => candidate <= width) ?? widths[0]}.webp`;
}

interface PhotoProps extends EditingProps {
  photo: PhotoValue | null;
  alt: string;
  caption: string;
  position: string;
  size: string;
  content: SlotComponent;
}

function Photo({ photo, alt, caption, position, size, content: Content, puck }: PhotoProps) {
  const fill = useTags(puck.isEditing);
  return (
    <div className={`block-photo is-${position} is-${size}`}>
      {photo ? (
        <figure>
          <Picture photo={photo} alt={alt.trim()} sizes="(min-width: 48rem) 48rem, 100vw" />
          {caption.trim() && <figcaption>{fill(caption.trim())}</figcaption>}
        </figure>
      ) : (
        <EmptyHint puck={puck}>No image yet. Select this to choose one.</EmptyHint>
      )}
      <Content className="block-photo-text" />
    </div>
  );
}

interface GalleryProps extends EditingProps {
  layout: string;
  fit?: 'cover' | 'contain';
  ratio?: string;
  photos: GalleryItem[];
}

function Gallery({ layout, fit, ratio = 'square', photos, puck }: GalleryProps) {
  const fill = useTags(puck.isEditing);
  if (photos.length === 0) {
    return <EmptyHint puck={puck}>Empty gallery. Select it to choose photos.</EmptyHint>;
  }

  const cropped = layout !== 'one' && ratio !== 'natural';
  const contain = cropped && fit === 'contain';
  const shape = layout !== 'one' && ratio !== 'square' ? ` shape-${ratio}` : '';
  return (
    <ul className={`block-gallery is-${layout}${shape}${contain ? ' is-contain' : ''}`}>
      {photos.map(({ photo, alt, caption, focus }, index) => (
        <li key={`${photo.key}-${index}`} className={cropped && !contain && focus ? `focus-${focus}` : undefined}>
          <figure>
            <a href={photoUrl(photo, photo.width)}>
              <Picture photo={photo} alt={alt.trim() || `Photo ${index + 1}`} sizes={layout === 'one' ? '(min-width: 48rem) 48rem, 100vw' : '(min-width: 48rem) 24rem, 50vw'} />
            </a>
            {caption.trim() && <figcaption>{fill(caption.trim())}</figcaption>}
          </figure>
        </li>
      ))}
    </ul>
  );
}

interface FileProps extends EditingProps {
  file: Attachment | null;
  text: string;
}

function File({ file, text, puck }: FileProps) {
  const fill = useTags(puck.isEditing);
  if (!file) {
    return <EmptyHint puck={puck}>No file yet. Select this to choose one.</EmptyHint>;
  }
  const type = file.name.split('.').pop()?.toUpperCase();

  return (
    <p className="block-file">
      <a href={`/files/${file.key}`}>{fill(text.trim()) || file.name}</a>{' '}
      <span>
        ({type}, {formatSize(file.size)})
      </span>
    </p>
  );
}

interface TrackProps extends EditingProps {
  track: TrackValue | null;
  ends: string;
  height: string;
  profile: string;
  layout?: string;
  download: string;
}

function Track({ track, ends, height, profile, layout = 'stacked', download, puck }: TrackProps) {
  if (!track) {
    return <EmptyHint puck={puck}>No track yet. Select this to choose a GPX file.</EmptyHint>;
  }
  const version = ends === 'shown' ? track.whole : track.hidden;
  if (!version) {
    return <EmptyHint puck={puck}>This track never gets far from its start and end, so hiding them leaves nothing to show.</EmptyHint>;
  }

  const view = (
    <TrackView
      version={version}
      isWhole={ends === 'shown'}
      height={height}
      layout={layout}
      hasProfile={profile === 'shown' && version.gain !== null}
      hasDownload={download === 'yes'}
    />
  );
  return puck.isEditing ? <TrackPreview key={[version.key, height, profile].join()}>{view}</TrackPreview> : view;
}

interface TrackViewProps {
  version: TrackVersion;
  isWhole: boolean;
  height: string;
  layout: string;
  hasProfile: boolean;
  hasDownload: boolean;
}

/** resources/js/track draws the map and the elevations into this. */
function TrackView({ version: { key, distance, gain, high }, isWhole, height, layout, hasProfile, hasDownload }: TrackViewProps) {
  return (
    <div className="block-track" data-track={key}>
      <div className={`track-visuals is-${hasProfile ? layout : 'stacked'}`}>
        <div className={`track-map is-${height}`}>
          <p className="track-note">The map needs JavaScript.</p>
        </div>
        {hasProfile && <div className="track-profile" />}
      </div>
      <dl className="track-facts">
        <Fact label="Distance" value={formatMiles(distance)} />
        {gain !== null && <Fact label="Elevation gain" value={formatFeet(gain)} />}
        {high !== null && <Fact label="Highest point" value={formatFeet(high)} />}
      </dl>
      {!isWhole && <p className="track-hint">The start and end are left out, and not counted here.</p>}
      {hasDownload && (
        <p className="track-download">
          <a href={`/tracks/${key}.gpx`}>Download this track</a> <span>(GPX)</span>
        </p>
      )}
    </div>
  );
}

interface TrackPreviewProps {
  children: ReactNode;
}

/** The editor has no page script to draw the map, so it is drawn from here. */
function TrackPreview({ children }: TrackPreviewProps) {
  const wrapper = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const block = wrapper.current?.querySelector<HTMLElement>('[data-track]');
    return block ? showTrack(block, true) : undefined;
  }, []);

  return <div ref={wrapper}>{children}</div>;
}

interface FactProps {
  label: string;
  value: string;
}

function Fact({ label, value }: FactProps) {
  return (
    <div>
      <dt>{label}</dt>
      <dd>{value}</dd>
    </div>
  );
}

interface ColumnsProps {
  layout: string;
  first: SlotComponent;
  second: SlotComponent;
  third: SlotComponent;
}

function Columns({ layout, first: First, second: Second, third: Third }: ColumnsProps) {
  return (
    <div className={`block-columns is-${layout}`}>
      <First className="block-column" />
      <Second className="block-column" />
      {layout === 'three' && <Third className="block-column" />}
    </div>
  );
}

interface SectionProps {
  background: string;
  width: string;
  content: SlotComponent;
}

function Section({ background, width, content: Content }: SectionProps) {
  return (
    <section className={`block-section is-${background} is-${width}`}>
      <Content className="block-section-content" />
    </section>
  );
}

interface TripFactsProps extends EditingProps {
  route: string;
  distance: number | null;
  gain: number | null;
  time: string;
}

function TripFacts({ route, distance, gain, time, puck }: TripFactsProps) {
  const fill = useTags(puck.isEditing);
  const facts = [
    { label: 'Route', value: fill(route.trim()) },
    { label: 'Distance', value: measure(distance, 'miles') },
    { label: 'Elevation gain', value: measure(gain, 'ft') },
    { label: 'Time', value: fill(time.trim()) },
  ].filter((fact) => fact.value !== '');

  if (facts.length === 0) {
    return <EmptyHint puck={puck}>Empty trip facts. Select it to fill them in.</EmptyHint>;
  }

  return (
    <dl className="block-facts">
      {facts.map(({ label, value }) => (
        <div key={label} className="block-fact">
          <dt>{label}</dt>
          <dd>{value}</dd>
        </div>
      ))}
    </dl>
  );
}

function measure(value: unknown, unit: string): string {
  return typeof value === 'number' ? `${value.toLocaleString('en-US')} ${unit}` : '';
}

interface EmptyHintProps extends EditingProps {
  children: ReactNode;
}

/** Shown in the editor only, so an unfinished block is easy to find and never published. */
function EmptyHint({ puck, children }: EmptyHintProps) {
  return puck.isEditing ? <p className="block-empty">{children}</p> : <></>;
}

interface Block {
  props: Record<string, unknown>;
}

/** Choosing two columns moves the third column's blocks into the second, so none disappear. */
export function keepThirdColumn<T extends Block>(block: T): T {
  const { layout, second, third } = block.props;
  if (layout === 'three' || !Array.isArray(third) || third.length === 0) {
    return block;
  }

  return { ...block, props: { ...block.props, second: [...(Array.isArray(second) ? second : []), ...third], third: [] } };
}

interface PageProps extends EditingProps {
  children: ReactNode;
}

function Page({ children, puck }: PageProps) {
  return <div className={puck.isEditing ? 'post-body is-editing' : 'post-body'}>{children}</div>;
}

const renderers = { Markdown, Photo, Gallery, File, Track, Columns, Section, TripFacts, SharedPart, CollectionList, ...tripRenderers } satisfies Record<BlockType, unknown>;

export const config = {
  components: Object.fromEntries(
    Object.entries(definitions).map(([type, definition]) => [
      type,
      {
        label: definition.label,
        fields: buildFields(definition),
        defaultProps: defaultProps(definition),
        render: renderers[type as BlockType],
        ...(type === 'Columns' ? { resolveData: keepThirdColumn } : {}),
      },
    ]),
  ),
  // The post's title and details have their own page, so the page itself has no fields.
  root: { fields: {}, render: Page },
} as unknown as Config;
