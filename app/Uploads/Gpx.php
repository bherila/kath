<?php

namespace App\Uploads;

use InvalidArgumentException;
use LibXMLError;
use XMLReader;
use XMLWriter;

/**
 * Reads and writes GPX files. Only places and elevations are read: times, heart rates
 * and names never leave the uploaded file.
 *
 * @phpstan-type Point array{lat: float, lon: float, ele: float|null}
 */
final class Gpx
{
    /** In meters. Points closer together than this are GPS jitter, mostly from standing still. */
    private const MIN_STEP = 5.0;

    private const MAX_POINTS = 40_000;

    private const EARTH_RADIUS = 6_371_000;

    /**
     * Each recording is a list of lines. A device starts a new line after a pause.
     *
     * @return list<list<list<Point>>>
     *
     * @throws InvalidArgumentException if there is no track to read
     */
    public static function read(string $path): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $reader = XMLReader::open($path, null, LIBXML_NONET);
            $recordings = $reader instanceof XMLReader ? self::recordings($reader) : ['trk' => [], 'rte' => []];
            // Lesser errors are common in real files and don't stop the points being read.
            if (array_any(libxml_get_errors(), fn (LibXMLError $error): bool => $error->level === LIBXML_ERR_FATAL)) {
                throw new InvalidArgumentException('That file could not be read. Export it as GPX again and retry.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        // A planned route is used only when nothing was recorded.
        foreach ($recordings as $found) {
            if ($found !== []) {
                return $found;
            }
        }

        throw new InvalidArgumentException('There is no track in that file.');
    }

    /** @return array{trk: list<list<list<Point>>>, rte: list<list<list<Point>>>} */
    private static function recordings(XMLReader $reader): array
    {
        $recordings = ['trk' => [], 'rte' => []];
        $lines = [];
        $line = [];
        $point = null;
        $pointDepth = 0;
        $count = 0;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE) {
                throw new InvalidArgumentException('That is not a GPX file.');
            }
            $starts = $reader->nodeType === XMLReader::ELEMENT;
            $ends = $reader->nodeType === XMLReader::END_ELEMENT || ($starts && $reader->isEmptyElement);

            if ($starts && in_array($reader->localName, ['trkpt', 'rtept'], true)) {
                $point = self::point($reader);
                $pointDepth = $reader->depth;
            } elseif ($starts && $reader->localName === 'ele' && $point !== null && $reader->depth === $pointDepth + 1) {
                $elevation = trim($reader->readString());
                $point['ele'] = is_numeric($elevation) ? (float) $elevation : null;
            }

            if (! $ends) {
                continue;
            }
            switch ($reader->localName) {
                case 'trkpt':
                case 'rtept':
                    if ($point !== null && ($line === [] || self::distance($line[array_key_last($line)], $point) >= self::MIN_STEP)) {
                        $line[] = $point;
                        if (++$count > self::MAX_POINTS) {
                            throw new InvalidArgumentException('That track is too long. Split it into shorter ones.');
                        }
                    }
                    $point = null;
                    break;

                case 'trkseg':
                case 'trk':
                case 'rte':
                    if (count($line) > 1) {
                        $lines[] = $line;
                    }
                    $line = [];
                    if ($reader->localName !== 'trkseg') {
                        if ($lines !== []) {
                            $recordings[$reader->localName][] = $lines;
                        }
                        $lines = [];
                    }
            }
        }

        return $recordings;
    }

    /** @return Point|null Null if it is not a place on Earth */
    private static function point(XMLReader $reader): ?array
    {
        $lat = $reader->getAttribute('lat');
        $lon = $reader->getAttribute('lon');
        if (! is_numeric($lat) || ! is_numeric($lon) || abs((float) $lat) > 90 || abs((float) $lon) > 180) {
            return null;
        }

        return ['lat' => (float) $lat, 'lon' => (float) $lon, 'ele' => null];
    }

    /**
     * @param  array{lat: float, lon: float, ...}  $a
     * @param  array{lat: float, lon: float, ...}  $b
     * @return float Meters
     */
    public static function distance(array $a, array $b): float
    {
        $lat = deg2rad($b['lat'] - $a['lat']);
        $lon = deg2rad($b['lon'] - $a['lon']);
        $h = sin($lat / 2) ** 2 + cos(deg2rad($a['lat'])) * cos(deg2rad($b['lat'])) * sin($lon / 2) ** 2;

        return 2 * self::EARTH_RADIUS * asin(min(1.0, sqrt($h)));
    }

    /** @param list<list<array{float, float, int|null, int}>> $lines As App\Uploads\Track keeps them */
    public static function write(array $lines, string $creator): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('gpx');
        $xml->writeAttribute('version', '1.1');
        $xml->writeAttribute('creator', $creator);
        $xml->writeAttribute('xmlns', 'http://www.topografix.com/GPX/1/1');
        $xml->startElement('trk');
        foreach ($lines as $line) {
            $xml->startElement('trkseg');
            foreach ($line as [$lat, $lon, $elevation]) {
                $xml->startElement('trkpt');
                $xml->writeAttribute('lat', (string) $lat);
                $xml->writeAttribute('lon', (string) $lon);
                if ($elevation !== null) {
                    $xml->writeElement('ele', (string) $elevation);
                }
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endDocument();

        return $xml->outputMemory();
    }
}
