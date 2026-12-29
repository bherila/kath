<?php

namespace App\Uploads;

/**
 * Turns a GPX file into the line readers see, and its distance and climb.
 *
 * With the ends hidden, every number covers only the part shown. The full distance
 * would tell a reader how far beyond the end of the line the hidden start is.
 * All lengths are in meters.
 *
 * @phpstan-type Point array{lat: float, lon: float, ele: float|null}
 * @phpstan-type Spot array{lat: float, lon: float, ele: float|null, at: float}
 * @phpstan-type Line list<Spot>
 * @phpstan-type Shown array{distance: int, gain: int|null, high: int|null, lines: list<list<array{float, float, int|null, int}>>}
 */
final class Track
{
    /** Measured from the middle of a grid square, so at least 400 m around the place itself. */
    private const HIDDEN_RADIUS = 800.0;

    /** In degrees of latitude, about 550 m. See hidingPlace(). */
    private const HIDDEN_GRID = 0.005;

    /** Elevations are averaged over this far each way, first for the profile, then for the climb. */
    private const SMOOTH_PROFILE = 15.0;

    private const SMOOTH_CLIMB = 50.0;

    /** Rises smaller than this are GPS error more often than hills. */
    private const MIN_CLIMB = 5.0;

    private const METERS_PER_DEGREE = 111_195;

    private const MAX_POINTS = 4000;

    /**
     * Each line is a list of [latitude, longitude, elevation, distance so far].
     *
     * @param  list<list<list<Point>>>  $recordings  From Gpx::read()
     * @return Shown|null Null if hiding the ends leaves nothing to show
     */
    public static function make(array $recordings, bool $hideEnds): ?array
    {
        $measured = self::measure(self::fillElevations($hideEnds ? self::withoutEnds($recordings) : $recordings));
        if ($measured === []) {
            return null;
        }

        $lines = array_merge(...self::smooth($measured, self::SMOOTH_PROFILE));
        $end = $lines[array_key_last($lines)];
        $elevations = array_column(array_merge(...$lines), 'ele');
        $hasElevation = $elevations[0] !== null;

        return [
            'distance' => (int) round($end[array_key_last($end)]['at']),
            'gain' => $hasElevation ? (int) round(self::climb(self::smooth($measured, self::SMOOTH_CLIMB))) : null,
            'high' => $hasElevation ? (int) round(max($elevations)) : null,
            'lines' => self::compact(self::simplify($lines)),
        ];
    }

    /**
     * Fills in the odd missing elevation with the one before it. If most are missing,
     * the track is treated as having none.
     *
     * @param  list<list<list<Point>>>  $recordings
     * @return list<list<list<Point>>>
     */
    private static function fillElevations(array $recordings): array
    {
        $all = array_column(array_merge(...array_merge([], ...$recordings)), 'ele');
        $known = array_values(array_filter($all, is_float(...)));
        $usable = count($known) * 2 >= count($all);
        $last = $known[0] ?? null;

        foreach ($recordings as &$lines) {
            foreach ($lines as &$line) {
                foreach ($line as &$point) {
                    $last = $point['ele'] ?? $last;
                    $point['ele'] = $usable ? $last : null;
                }
            }
        }

        return $recordings;
    }

    /**
     * Adds how far along each point is. Gaps between lines add nothing.
     *
     * @param  list<list<list<Point>>>  $recordings
     * @return list<list<Line>>
     */
    private static function measure(array $recordings): array
    {
        $at = 0.0;
        $measured = [];
        foreach ($recordings as $r => $lines) {
            foreach ($lines as $l => $line) {
                foreach ($line as $i => $point) {
                    $at += $i === 0 ? 0.0 : Gpx::distance($line[$i - 1], $point);
                    $measured[$r][$l][] = [...$point, 'at' => $at];
                }
            }
        }

        return $measured;
    }

    /**
     * @param  list<list<Line>>  $recordings
     * @return list<list<Line>>
     */
    private static function smooth(array $recordings, float $reach): array
    {
        return array_map(fn (array $lines): array => array_map(function (array $line) use ($reach): array {
            if ($line[0]['ele'] === null) {
                return $line;
            }
            $smoothed = $line;
            $from = $to = 0;
            $sum = 0.0;
            foreach ($line as $i => $spot) {
                while ($to < count($line) && $line[$to]['at'] <= $spot['at'] + $reach) {
                    $sum += $line[$to++]['ele'];
                }
                while ($line[$from]['at'] < $spot['at'] - $reach) {
                    $sum -= $line[$from++]['ele'];
                }
                $smoothed[$i]['ele'] = $sum / ($to - $from);
            }

            return $smoothed;
        }, $lines), $recordings);
    }

    /**
     * Adds up each rise from a low point to the next high point.
     *
     * @param  list<list<Line>>  $recordings
     */
    private static function climb(array $recordings): float
    {
        $climb = 0.0;
        foreach ($recordings as $lines) {
            $elevations = array_column(array_merge(...$lines), 'ele');
            $low = $high = $elevations[0];
            $rising = false;
            foreach ($elevations as $elevation) {
                if ($rising) {
                    $high = max($high, $elevation);
                    if ($high - $elevation >= self::MIN_CLIMB) {
                        $climb += $high - $low;
                        $low = $elevation;
                        $rising = false;
                    }
                } else {
                    $low = min($low, $elevation);
                    if ($elevation - $low >= self::MIN_CLIMB) {
                        $high = $elevation;
                        $rising = true;
                    }
                }
            }
            $climb += $rising ? $high - $low : 0.0;
        }

        return $climb;
    }

    /**
     * Leaves out everything near where any recording starts or ends, even if the track
     * passes there again later.
     *
     * @param  list<list<list<Point>>>  $recordings
     * @return list<list<list<Point>>>
     */
    private static function withoutEnds(array $recordings): array
    {
        $places = [];
        foreach ($recordings as $lines) {
            $end = $lines[array_key_last($lines)];
            $places[] = self::hidingPlace($lines[0][0]);
            $places[] = self::hidingPlace($end[array_key_last($end)]);
        }
        $places = array_unique($places, SORT_REGULAR);
        $isHidden = fn (array $point): bool => array_any($places, fn (array $place): bool => Gpx::distance($place, $point) < self::HIDDEN_RADIUS);

        $shown = array_map(function (array $lines) use ($isHidden): array {
            $pieces = [];
            foreach ($lines as $line) {
                $piece = [];
                foreach ($line as $point) {
                    if ($isHidden($point)) {
                        $pieces[] = $piece;
                        $piece = [];
                    } else {
                        $piece[] = $point;
                    }
                }
                $pieces[] = $piece;
            }

            return array_values(array_filter($pieces, fn (array $piece): bool => count($piece) > 1));
        }, $recordings);

        return array_values(array_filter($shown));
    }

    /**
     * The middle of the grid square a place is in. A circle drawn around the place itself
     * would give it away, because the cut ends of a few tracks show where the circle is.
     *
     * @param  Point  $spot
     * @return array{lat: float, lon: float}
     */
    private static function hidingPlace(array $spot): array
    {
        $lat = (floor($spot['lat'] / self::HIDDEN_GRID) + 0.5) * self::HIDDEN_GRID;
        $width = self::HIDDEN_GRID / max(0.01, cos(deg2rad($lat)));

        return ['lat' => $lat, 'lon' => (floor($spot['lon'] / $width) + 0.5) * $width];
    }

    /**
     * Drops points that change the line by less than a few meters.
     *
     * @param  list<Line>  $lines
     * @return list<Line>
     */
    private static function simplify(array $lines): array
    {
        for ($tolerance = 3.0; ; $tolerance *= 2) {
            $simple = array_map(fn (array $line): array => self::simplifyLine($line, $tolerance), $lines);
            // A track broken into very many pieces can't get below two points each.
            if (array_sum(array_map(count(...), $simple)) <= self::MAX_POINTS || $tolerance > 1000) {
                return $simple;
            }
        }
    }

    /**
     * The Ramer–Douglas–Peucker method, counting elevation as well as position.
     *
     * @param  Line  $line
     * @return Line
     */
    private static function simplifyLine(array $line, float $tolerance): array
    {
        $east = self::METERS_PER_DEGREE * cos(deg2rad($line[0]['lat']));
        $flat = array_map(fn (array $spot): array => [$spot['lon'] * $east, $spot['lat'] * self::METERS_PER_DEGREE, $spot['ele'] ?? 0.0], $line);

        $keep = [0 => true, count($line) - 1 => true];
        $stack = [[0, count($line) - 1]];
        while ($stack !== []) {
            [$from, $to] = array_pop($stack);
            $farthest = 0.0;
            $split = null;
            for ($i = $from + 1; $i < $to; $i++) {
                $off = self::offLine($flat[$i], $flat[$from], $flat[$to]);
                if ($off > $farthest) {
                    $farthest = $off;
                    $split = $i;
                }
            }
            if ($split !== null && $farthest > $tolerance) {
                $keep[$split] = true;
                array_push($stack, [$from, $split], [$split, $to]);
            }
        }

        return array_values(array_intersect_key($line, $keep));
    }

    /**
     * How far a point is from the straight line between two others.
     *
     * @param  array{float, float, float}  $point
     * @param  array{float, float, float}  $a
     * @param  array{float, float, float}  $b
     */
    private static function offLine(array $point, array $a, array $b): float
    {
        [$x, $y, $z] = [$b[0] - $a[0], $b[1] - $a[1], $b[2] - $a[2]];
        $length = $x * $x + $y * $y + $z * $z;
        $along = $length === 0.0 ? 0.0 : max(0.0, min(1.0, (($point[0] - $a[0]) * $x + ($point[1] - $a[1]) * $y + ($point[2] - $a[2]) * $z) / $length));

        return sqrt(($point[0] - $a[0] - $along * $x) ** 2 + ($point[1] - $a[1] - $along * $y) ** 2 + ($point[2] - $a[2] - $along * $z) ** 2);
    }

    /**
     * @param  list<Line>  $lines
     * @return list<list<array{float, float, int|null, int}>>
     */
    private static function compact(array $lines): array
    {
        return array_map(fn (array $line): array => array_map(fn (array $spot): array => [
            round($spot['lat'], 5),
            round($spot['lon'], 5),
            $spot['ele'] === null ? null : (int) round($spot['ele']),
            (int) round($spot['at']),
        ], $line), $lines);
    }
}
