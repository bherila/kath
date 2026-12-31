<?php

namespace App\Collections;

use App\Models\CmsCollection;
use App\Models\Site;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use JsonException;

/**
 * Stable IDs make exports reusable after a display rename. We accept labels for
 * new CSV rows only. Matching an existing record always needs its exact ID.
 */
final class Exchange
{
    public const LIMIT = 200;

    private const COLUMNS = ['_site_id', '_collection_id', '_schema_revision', '_id', '_revision', '_slug'];

    private static function context(CmsCollection $collection): array
    {
        return ['site_id' => Site::currentId(), 'collection_id' => $collection->id, 'schema_revision' => $collection->published_revision];
    }

    /** @param resource $stream */
    public static function write(CmsCollection $collection, string $format, $stream): void
    {
        $fields = $collection->live['fields'];
        $context = self::context($collection);
        if ($format === 'csv') {
            fputcsv($stream, [...self::COLUMNS, ...array_column($fields, 'id')], ',', '"', '', "\r\n");
        } else {
            $header = json_encode(['version' => 1, ...$context, 'fields' => $fields], JSON_THROW_ON_ERROR);
            fwrite($stream, substr($header, 0, -1).',"items":[');
        }
        $first = true;
        foreach ($collection->items()->whereNull('archived_at')->select(['id', 'draft', 'revision'])->lazyById(100) as $item) {
            if ($format === 'csv') {
                $row = [...array_values($context), $item->id, $item->revision, $item->draft['slug']];
                foreach ($fields as $field) {
                    $value = $item->draft['values'][$field['id']] ?? null;
                    $cell = is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : Choices::scalar($value);
                    // Spreadsheet programs evaluate leading operators even in quoted CSV cells.
                    $row[] = self::special($cell) ? "'".$cell : $cell;
                }
                fputcsv($stream, $row, ',', '"', '', "\r\n");
            } else {
                if (! $first) {
                    fwrite($stream, ',');
                }
                fwrite($stream, json_encode(['id' => $item->id, 'revision' => $item->revision, ...$item->draft], JSON_THROW_ON_ERROR));
                $first = false;
            }
        }
        if ($format === 'json') {
            fwrite($stream, ']}');
        }
    }

    private static function special(string $cell): bool
    {
        return preg_match("/^(?:[\t\r\n']|[\s\p{Z}\x{FEFF}]*[=+@＝＋＠－-])/u", $cell) === 1;
    }

    private static function checkContext(CmsCollection $collection, array $input): void
    {
        foreach (self::context($collection) as $name => $expected) {
            if (! isset($input[$name]) || ! is_scalar($input[$name]) || (string) $input[$name] !== (string) $expected) {
                self::fail('The site, collection or published fields differ. Export a fresh copy before updating.');
            }
        }
    }

    public static function read(CmsCollection $collection, UploadedFile $file): array
    {
        try {
            if (strtolower($file->getClientOriginalExtension()) === 'json') {
                $data = json_decode($file->getContent(), true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
                if (! is_array($data) || ($data['version'] ?? null) !== 1) {
                    self::fail('Choose a version 1 JSON export.');
                }
                self::checkContext($collection, $data);
                $rows = $data['items'] ?? null;
            } else {
                $rows = self::csv($collection, $file);
            }
        } catch (JsonException) {
            self::fail('The file contains invalid JSON. Use UTF-8 and check the complex fields.');
        }
        if (! is_array($rows) || ! array_is_list($rows) || ! $rows || count($rows) > self::LIMIT) {
            self::fail('Import 1 to '.self::LIMIT.' rows at a time.');
        }

        return $rows;
    }

    private static function csv(CmsCollection $collection, UploadedFile $file): array
    {
        $reader = $file->openFile();
        $reader->setCsvControl(',', '"', '');
        $header = $reader->fgetcsv();
        if (! $header || count($header) > 66) {
            self::fail('A CSV header with field IDs or labels is required.');
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $fields = array_column($collection->live['fields'], null, 'id');
        $labels = [];
        foreach ($fields as $field) {
            $labels[mb_strtolower($field['label'])] = $field['id'];
        }
        $names = [];
        $usingLabels = false;
        foreach ($header as $cell) {
            $key = trim((string) $cell);
            if (! in_array($key, self::COLUMNS, true) && ! isset($fields[$key])) {
                $key = $labels[mb_strtolower($key)] ?? null;
                $usingLabels = true;
            }
            if (! $key || in_array($key, $names, true)) {
                self::fail('Use a single column for each field, using an ID or exact field label.');
            }
            $names[] = $key;
        }

        $rows = [];
        while (! $reader->eof()) {
            $row = $reader->fgetcsv();
            if (! $row || $row === [null]) {
                continue;
            }
            $line = count($rows) + 2;
            if (count($rows) >= self::LIMIT) {
                self::fail('Split the file into groups of at most '.self::LIMIT.' rows.');
            }
            if (count($row) !== count($names)) {
                self::fail("Check the column count on CSV row $line.");
            }
            $cells = array_combine($names, $row);
            if (($cells['_id'] ?? '') !== '' || array_intersect(['_site_id', '_collection_id', '_schema_revision'], $names)) {
                if ($usingLabels) {
                    self::fail('Use field IDs for updates. Labels are accepted only for new data.');
                }
                self::checkContext($collection, ['site_id' => $cells['_site_id'] ?? null, 'collection_id' => $cells['_collection_id'] ?? null, 'schema_revision' => $cells['_schema_revision'] ?? null]);
            }
            $values = [];
            foreach (array_intersect_key($cells, $fields) as $id => $value) {
                $field = $fields[$id];
                if (! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
                    self::fail("Use UTF-8 text in CSV row $line.");
                }
                if (str_starts_with($value, "'") && self::special(substr($value, 1))) {
                    $value = substr($value, 1);
                }
                if ($value !== '' && (($field['multiple'] ?? false) || in_array($field['type'], ['image', 'file', 'gallery', 'track', 'link', 'multi_choice'], true))) {
                    $value = json_decode($value, true, 16, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
                }
                $values[$id] = $value;
            }
            $rows[] = ['id' => $cells['_id'] ?? null, 'revision' => $cells['_revision'] ?? null, 'slug' => $cells['_slug'] ?? null, 'values' => $values];
        }

        return $rows;
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
