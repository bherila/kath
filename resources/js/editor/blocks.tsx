import type { Config, SlotComponent } from '@puckeditor/core';
import type { ReactNode } from 'react';
import ReactMarkdown from 'react-markdown';

import { type BlockType, buildFields, defaultProps, definitions } from './fields';
import type { GalleryItem } from './UploadFields';
import { type Attachment, formatSize, type Photo as PhotoValue } from './uploads';

/*
 * One React component per block type. The fields an editor can change are in
 * blocks.json, which Laravel also reads to check what is saved. To add a block,
 * add it in both places and style its class in resources/css/app.css.
 *
 * These also produce the HTML readers get, so they must work without effects or
 * event handlers, and use only tags allowed in app/Blocks/BlockHtml.php.
 */

interface EditingProps {
  puck: { isEditing: boolean };
}

interface MarkdownProps extends EditingProps {
  text: string;
}

function Markdown({ text, puck }: MarkdownProps) {
  if (text.trim() === '') {
    return <EmptyHint puck={puck}>Empty text. Select it to write.</EmptyHint>;
  }

  return (
    <div className="block-text">
      {/* The post title is the page's only h1. Photos get their own block. */}
      <ReactMarkdown components={{ h1: 'h2' }} disallowedElements={['img']}>
        {text}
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
  return (
    <div className={`block-photo is-${position} is-${size}`}>
      {photo ? (
        <figure>
          <Picture photo={photo} alt={alt.trim()} sizes="(min-width: 48rem) 48rem, 100vw" />
          {caption.trim() && <figcaption>{caption.trim()}</figcaption>}
        </figure>
      ) : (
        <EmptyHint puck={puck}>No photo yet. Select this to choose one.</EmptyHint>
      )}
      <Content className="block-photo-text" />
    </div>
  );
}

interface GalleryProps extends EditingProps {
  layout: string;
  photos: GalleryItem[];
}

function Gallery({ layout, photos, puck }: GalleryProps) {
  if (photos.length === 0) {
    return <EmptyHint puck={puck}>Empty gallery. Select it to choose photos.</EmptyHint>;
  }

  return (
    <ul className={`block-gallery is-${layout}`}>
      {photos.map(({ photo, alt, caption }, index) => (
        <li key={`${photo.key}-${index}`}>
          <figure>
            {/* Opens the whole photo, because rows of photos are cropped to line up. */}
            <a href={photoUrl(photo, photo.width)}>
              <Picture photo={photo} alt={alt.trim() || `Photo ${index + 1}`} sizes={layout === 'one' ? '(min-width: 48rem) 48rem, 100vw' : '(min-width: 48rem) 24rem, 50vw'} />
            </a>
            {caption.trim() && <figcaption>{caption.trim()}</figcaption>}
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
  if (!file) {
    return <EmptyHint puck={puck}>No file yet. Select this to choose one.</EmptyHint>;
  }
  const type = file.name.split('.').pop()?.toUpperCase();

  return (
    <p className="block-file">
      <a href={`/files/${file.key}`}>{text.trim() || file.name}</a>{' '}
      <span>
        ({type}, {formatSize(file.size)})
      </span>
    </p>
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
  const facts = [
    { label: 'Route', value: route.trim() },
    { label: 'Distance', value: measure(distance, 'miles') },
    { label: 'Elevation gain', value: measure(gain, 'ft') },
    { label: 'Time', value: time.trim() },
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

const renderers = { Markdown, Photo, Gallery, File, Columns, Section, TripFacts } satisfies Record<BlockType, unknown>;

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
