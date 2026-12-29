/** Meters, as the server measures. Readers see miles and feet. */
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

export function toMiles(meters: number): number {
  return meters / METERS_PER_MILE;
}

export function toFeet(meters: number): number {
  return meters / METERS_PER_FOOT;
}

export function formatMiles(meters: number): string {
  return `${toMiles(meters).toLocaleString('en-US', { maximumFractionDigits: 1 })} miles`;
}

export function formatFeet(meters: number): string {
  return `${Math.round(toFeet(meters)).toLocaleString('en-US')} ft`;
}
