import { createContext, useContext } from 'react';

import { useTags } from './TagInput';
import type { Photo } from './uploads';

export interface TripSettings {
  categories: Record<string, string>;
  related: string[];
  trips: {
    id: string;
    title: string;
    date: string;
    categories: string[];
    summary?: string;
    cover?: (Photo & { alt: string; focus: string }) | null;
  }[];
}

export const TripContext = createContext<TripSettings>({ categories: {}, related: [], trips: [] });

interface CategoryProps {
  value: string;
  onChange: (value: string) => void;
}

export function CategoryField({ value, onChange }: CategoryProps) {
  const { categories } = useContext(TripContext);
  return (
    <label className="page-links">
      Category
      <select value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">Choose a category…</option>
        {Object.entries(categories).map(([slug, name]) => <option key={slug} value={slug}>{name}</option>)}
      </select>
    </label>
  );
}

interface FeaturedProps {
  value: string[];
  onChange: (value: string[]) => void;
  field: { label: string; max: number };
}

export function FeaturedField({ value, onChange, field }: FeaturedProps) {
  const { trips } = useContext(TripContext);
  const choices = trips.filter((trip) => !value.includes(trip.id));
  function move(from: number, to: number) {
    const next = [...value];
    next.splice(to, 0, ...next.splice(from, 1));
    onChange(next);
  }

  return (
    <div className="page-links">
      <p>{field.label} ({value.length}/{field.max})</p>
      <ol className="trip-picks">
        {value.map((id, i) => {
          const trip = trips.find((item) => item.id === id);
          const title = trip?.title ?? 'Unavailable trip #' + id;
          return (
            <li key={id}>
              <strong>{title}</strong>
              <div>
                <button type="button" aria-label={'Move ' + title + ' up'} disabled={i === 0} onClick={() => move(i, i - 1)}>↑</button>
                <button type="button" aria-label={'Move ' + title + ' down'} disabled={i === value.length - 1} onClick={() => move(i, i + 1)}>↓</button>
                <button type="button" aria-label={'Remove ' + title} onClick={() => onChange(value.filter((item) => item !== id))}>Remove</button>
              </div>
            </li>
          );
        })}
      </ol>
      {value.length < field.max && choices.length > 0 && (
        <select aria-label="Add a featured trip" value="" onChange={(event) => onChange([...value, event.target.value])}>
          <option disabled value="">Add a featured trip…</option>
          {choices.map((trip) => <option key={trip.id} value={trip.id}>{trip.title} · {trip.date}</option>)}
        </select>
      )}
      {!trips.length && <p>Publish a trip to feature it here.</p>}
    </div>
  );
}

interface ListProps {
  id: string;
  heading: string;
  trips?: string[];
  category?: string;
  limit?: string;
  puck: { isEditing: boolean };
}

interface PreviewProps extends ListProps {
  type: 'LatestPosts' | 'CategoryPosts' | 'FeaturedTrips' | 'RelatedPosts';
}

function TripList({ id, heading, type, trips: picks = [], category, limit = '4', puck }: PreviewProps) {
  const { related, trips } = useContext(TripContext);
  const fill = useTags(puck.isEditing);
  // Only the marker is saved. Readers always see current, server-rendered trips.
  if (!puck.isEditing) return <div data-trip-list={id} />;

  let matches = trips;
  let hint = 'No matching trips yet. This list stays hidden until there’s a match.';
  if (type === 'FeaturedTrips') {
    matches = picks.flatMap((key) => trips.find((trip) => trip.id === key) ?? []);
    hint = 'Choose published trips to feature.';
  } else {
    if (type === 'CategoryPosts') {
      matches = trips.filter((trip) => category && trip.categories.includes(category));
      if (!category) hint = 'Choose a category to show trips.';
    } else if (type === 'RelatedPosts') {
      matches = trips.filter((trip) => trip.categories.some((key) => related.includes(key)));
      if (!related.length) hint = 'Related posts use this trip’s categories. On a standalone page, use Posts by category.';
    }
    matches = matches.slice(0, Number(limit));
  }

  return (
    <div className="block-trips">
      {heading.trim() && <h2 className="mb-4 text-2xl font-semibold tracking-tight">{fill(heading)}</h2>}
      {type === 'FeaturedTrips' && matches.length < picks.length && <p className="block-empty">Remove unavailable trips before publishing.</p>}
      {matches.length === 0 ? <p className="block-empty">{hint}</p> : (
        <ul className="trip-cards">
          {matches.map((trip, index) => (
            <li key={trip.id} className="card">
              {trip.cover && (
                <div className="trip-cover">
                  <img className={'cover-' + trip.cover.focus} alt={trip.cover.alt} decoding="async"
                    width={trip.cover.width} height={trip.cover.height} loading={index < 2 ? 'eager' : 'lazy'}
                    src={'/media/' + trip.cover.key + '/' + trip.cover.widths[0] + '.webp'}
                    srcSet={trip.cover.widths.map((w) => '/media/' + trip.cover?.key + '/' + w + '.webp ' + w + 'w').join(', ')}
                    sizes="(min-width: 640px) 480px, 100vw" />
                </div>
              )}
              <span className="text-sm text-muted-foreground">{trip.date}</span>
              <h3 className="mt-1 text-xl font-semibold tracking-tight">{trip.title}</h3>
              <p className="mt-2 text-muted-foreground">{trip.summary}</p>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function LatestPosts(props: ListProps) {
  return <TripList {...props} type="LatestPosts" />;
}

function CategoryPosts(props: ListProps) {
  return <TripList {...props} type="CategoryPosts" />;
}

function FeaturedTrips(props: ListProps) {
  return <TripList {...props} type="FeaturedTrips" />;
}

function RelatedPosts(props: ListProps) {
  return <TripList {...props} type="RelatedPosts" />;
}

export const tripRenderers = { LatestPosts, CategoryPosts, FeaturedTrips, RelatedPosts };
