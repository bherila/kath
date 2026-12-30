<?php

namespace App\View;

use App\Collections\TripRecords;
use App\Layouts\Layout;
use App\Models\SiteSettings;

class Details
{
    public const LABELS = [
        'title' => 'Title', 'page_path' => 'Address', 'summary' => 'Summary',
        'happened_on' => 'Trip date', 'categories' => 'Categories', 'peaks' => 'Peaks', 'cover' => 'Cover image', 'collection_values' => 'Trip fields', 'seo' => 'Search and sharing', 'template_id' => 'Template',
    ];

    public static function display(string $key, mixed $value): string
    {
        return match ($key) {
            'collection_values' => TripRecords::describe($value ?? []),
            'seo' => PageMeta::describe($value),
            'peaks' => implode("\n", array_map(fn ($peak) => $peak['name'].', '.number_format($peak['elevation']), $value)),
            'categories' => implode(', ', array_map(fn ($slug) => SiteSettings::categories()[$slug] ?? $slug, $value)),
            'template_id' => Layout::templateLabel($value),
            'summary' => Tags::readable((string) $value),
            default => (string) $value,
        };
    }

    /** Only count top-level blocks. A change to a slot is an edit to its parent. */
    public static function blockChanges(array $before, array $after): string
    {
        $old = collect($before)->keyBy('props.id');
        $new = collect($after)->keyBy('props.id');
        $changes = [];
        foreach ([
            'added' => $new->diffKeys($old)->count(),
            'edited' => $new->intersectByKeys($old)->filter(fn ($block, $id) => $block !== $old[$id])->count(),
            'removed' => $old->diffKeys($new)->count(),
        ] as $label => $count) {
            if ($count) {
                $changes[] = $count.' '.$label;
            }
        }

        return $changes ? implode(', ', $changes) : ($before === $after ? 'Unchanged' : 'Order changed');
    }
}
