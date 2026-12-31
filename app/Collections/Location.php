<?php

namespace App\Collections;

/** A place on a map, kept as the "latitude, longitude" text that map sites copy. */
final class Location
{
    /** @return array{float, float}|null */
    public static function parse(mixed $text): ?array
    {
        if (! is_string($text) || ! preg_match('/^\s*(-?\d{1,2}(?:\.\d{1,20})?)\s*,\s*(-?\d{1,3}(?:\.\d{1,20})?)\s*$/D', $text, $match)) {
            return null;
        }
        [$lat, $lon] = [round((float) $match[1], 6), round((float) $match[2], 6)];

        return abs($lat) <= 90 && abs($lon) <= 180 ? [$lat, $lon] : null;
    }

    /** @param array{float, float} $place */
    public static function text(array $place): string
    {
        return implode(', ', array_map(fn (float $part): string => rtrim(rtrim(number_format($part + 0.0, 6, '.', ''), '0'), '.'), $place));
    }
}
