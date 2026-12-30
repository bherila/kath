<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The privacy choices used to follow every footer. Now they are an element of the design, in the same place. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('layout_parts')->distinct()->pluck('site_id') as $site) {
            $parts = DB::table('layout_parts')->where('site_id', $site)->whereNull('deleted_at')->get()->keyBy('id')->map(fn ($part) => [
                'code' => $part->code, 'kind' => $part->kind,
                'draft' => json_decode($part->draft, true, flags: JSON_THROW_ON_ERROR),
                'published' => $part->published === null ? null : json_decode($part->published, true, flags: JSON_THROW_ON_ERROR),
            ])->all();
            $has = function (?array $nodes, int $depth = 0) use (&$has, &$parts): bool {
                foreach ($nodes ?? [] as $node) {
                    if ($node['kind'] === 'privacy' || ($node['kind'] === 'part' && $depth < 12 && $has($parts[$node['part']]['published'] ?? null, $depth + 1))) {
                        return true;
                    }
                }

                return false;
            };
            $add = function (int $id) use (&$parts, $has): void {
                $changes = [];
                foreach (['published', 'draft'] as $copy) {
                    if ($parts[$id][$copy] !== null && ! $has($parts[$id][$copy])) {
                        $parts[$id][$copy][] = ['kind' => 'privacy'];
                        $changes[$copy] = json_encode($parts[$id][$copy], JSON_THROW_ON_ERROR);
                    }
                }
                if ($changes) {
                    DB::table('layout_parts')->where('id', $id)->update($changes + ['revision' => DB::raw('revision + 1')]);
                }
            };
            // The shared footer first, then any template that does not use it.
            foreach ($parts as $id => $part) {
                if ($part['code'] === 'footer' && $part['published'] !== null) {
                    $add($id);
                }
            }
            foreach ($parts as $id => $part) {
                if ($part['kind'] === 'template') {
                    $add($id);
                }
            }
        }
    }

    public function down(): void
    {
        $strip = fn (array $nodes) => array_values(array_filter($nodes, fn ($node) => $node['kind'] !== 'privacy'));
        foreach (['layout_parts' => ['draft', 'published'], 'layout_part_versions' => ['nodes']] as $table => $columns) {
            foreach (DB::table($table)->get(['id', ...$columns]) as $row) {
                $changes = [];
                foreach ($columns as $column) {
                    if ($row->$column !== null) {
                        $changes[$column] = json_encode($strip(json_decode($row->$column, true, flags: JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR);
                    }
                }
                DB::table($table)->where('id', $row->id)->update($changes);
            }
        }
    }
};
