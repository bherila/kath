<?php

namespace App\Services\Wedding\Backup;

use App\Models\WeddingUpload;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The saved (ready and hidden) rows of wedding_uploads as gzipped JSON lines:
 * a header, then one raw row per line. Left out:
 *  - unfinished uploads: their files are not backed up, and restoring such a
 *    row would make wedding:prune-uploads delete whatever is at its key;
 *  - uploader_ip: only the daily quota uses it, so it is not worth keeping.
 */
class WeddingUploadsDump
{
    private const TABLE = 'wedding_uploads';

    private const FORMAT = 1;

    private const OMITTED_COLUMNS = ['uploader_ip'];

    /**
     * @return array{content: string, rows: int, fingerprint: string}
     */
    public function export(): array
    {
        $lines = DB::table(self::TABLE)
            ->whereIn('status', [WeddingUpload::STATUS_READY, WeddingUpload::STATUS_HIDDEN])
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): string => $this->encode(array_diff_key((array) $row, array_flip(self::OMITTED_COLUMNS))));

        $header = $this->encode([
            'format' => self::FORMAT,
            'table' => self::TABLE,
            'rows' => $lines->count(),
            'created_at' => now()->toIso8601String(),
        ]);
        $body = $lines->implode("\n");

        return [
            'content' => (string) gzencode($header."\n".$body),
            'rows' => $lines->count(),
            'fingerprint' => substr(hash('sha256', $body), 0, 16),
        ];
    }

    /**
     * Add the dump's rows that the table no longer has, matched by ulid.
     * Existing rows are never changed. A row keeps its id unless another
     * upload has taken it since, and links between copies follow.
     *
     * @return array{rows: int, missing: int} rows in the dump, and how many were (or would be) added
     */
    public function import(string $content, bool $apply): array
    {
        $rows = $this->decode($content);
        $table = DB::table(self::TABLE);
        $columns = array_flip(Schema::getColumnListing(self::TABLE));
        /** @var array<string, int> $current */
        $current = (clone $table)->pluck('id', 'ulid')->all();
        $missing = array_values(array_filter($rows, fn (array $row): bool => ! isset($current[$row['ulid']])));

        if ($apply && $missing !== []) {
            try {
                DB::transaction(function () use ($rows, $missing, $table, $columns, $current): void {
                    $taken = array_flip($current);
                    $newIds = $current;
                    foreach ($missing as $row) {
                        $values = [...array_intersect_key($row, $columns), 'duplicate_of_id' => null];
                        if (isset($taken[$row['id']])) {
                            unset($values['id']);
                        }
                        $newIds[$row['ulid']] = (clone $table)->insertGetId($values);
                        $taken[$newIds[$row['ulid']]] = true;
                    }

                    // Rows can point at later ones, so link once all exist.
                    $ulids = array_column($rows, 'ulid', 'id');
                    foreach ($missing as $row) {
                        $target = $newIds[$ulids[$row['duplicate_of_id'] ?? 0] ?? ''] ?? null;
                        if ($target !== null) {
                            (clone $table)->where('id', $newIds[$row['ulid']])->update(['duplicate_of_id' => $target]);
                        }
                    }
                });
            } catch (QueryException $e) {
                // The original quotes the row, so it must not reach a log.
                throw new BackupException('The database refused a row (SQLSTATE '.$e->getCode().'). Nothing was restored.');
            }
        }

        return ['rows' => count($rows), 'missing' => count($missing)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function decode(string $content): array
    {
        $lines = explode("\n", trim((string) @gzdecode($content)));
        $header = json_decode((string) array_shift($lines), true);
        $rows = array_map(fn (string $line): mixed => json_decode($line, true), $lines);

        if (! is_array($header) || ($header['format'] ?? null) !== self::FORMAT || ($header['table'] ?? null) !== self::TABLE
            || count($rows) !== ($header['rows'] ?? null)
            || array_filter($rows, fn (mixed $row): bool => ! isset($row['id'], $row['ulid'])) !== []) {
            throw new BackupException('This is not a complete wedding_uploads dump.');
        }

        return $rows;
    }

    /** @param array<string, mixed> $value */
    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
