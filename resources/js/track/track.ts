/** Meters, as the server measures. Display units are a property of each track block. */
export interface Spot {
  lat: number;
  lon: number;
  elevation: number | null;
  /** How far along the track this is. */
  at: number;
}

/** A track is several lines when recording was paused or part of it is hidden. */
export type Line = Spot[];

export async function fetchTrack(key: string): Promise<Line[]> {
  const response = await fetch(`/tracks/${key}.json`);
  if (!response.ok) {
    throw new Error(`The track could not be loaded (${response.status}).`);
  }
  const { lines } = (await response.json()) as { lines: [number, number, number | null, number][][] };
  return lines.map((line) => line.map(([lat, lon, elevation, at]) => ({ lat, lon, elevation, at })));
}

/** The place this far along, between the points either side of it. */
export function spotAt(lines: Line[], at: number): Spot | undefined {
  const line = lines.find((candidate) => at <= (candidate.at(-1)?.at ?? 0)) ?? lines.at(-1);
  const index = line?.findIndex((spot) => spot.at >= at) ?? -1;
  const next = line?.[index] ?? line?.at(-1);
  const previous = line?.[index - 1];
  if (!next || !previous || index < 1) {
    return next;
  }

  const share = (at - previous.at) / (next.at - previous.at);
  const between = (from: number, to: number) => from + (to - from) * share;
  return {
    lat: between(previous.lat, next.lat),
    lon: between(previous.lon, next.lon),
    elevation: previous.elevation === null || next.elevation === null ? null : between(previous.elevation, next.elevation),
    at,
  };
}

const METERS_PER_MILE = 1609.344;
const METERS_PER_FOOT = 0.3048;

export function trackUnits(distanceUnit: 'mi' | 'km' = 'mi', elevationUnit: 'ft' | 'm' = 'ft') {
  const distance = (meters: number) => meters / (distanceUnit === 'km' ? 1000 : METERS_PER_MILE);
  const elevation = (meters: number) => elevationUnit === 'm' ? meters : meters / METERS_PER_FOOT;
  return {
    distance, elevation, distanceUnit, elevationUnit,
    minimumRange: elevation(200 * METERS_PER_FOOT),
    formatDistance(meters: number) {
      const value = distance(meters).toLocaleString('en-US', { maximumFractionDigits: 1 });
      return `${value} ${distanceUnit === 'km' ? 'km' : value === '1' ? 'mile' : 'miles'}`;
    },
    formatElevation(meters: number) {
      return `${Math.round(elevation(meters)).toLocaleString('en-US')} ${elevationUnit}`;
    },
  };
}
