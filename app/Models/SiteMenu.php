<?php

namespace App\Models;

use App\Blocks\PageLinks;
use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SiteMenu extends Model
{
    use BelongsToSite;

    // Allow the full set of automatic category links plus custom entries.
    public const MAX_LINKS = 64;

    public const MAX_LABEL = 150;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['menus' => 'array', 'revision' => 'integer'];
    }

    public function lists(): array
    {
        if ($this->menus !== null) {
            return $this->menus;
        }
        $header = [];
        foreach (SiteSettings::categories() as $slug => $label) {
            $header[] = ['target' => 'category-'.$slug, 'label' => $label];
        }
        $header[] = ['target' => 'blog', 'label' => 'All posts'];

        return ['header' => $header, 'footer' => [['target' => 'contact', 'label' => 'Contact']]];
    }

    /** Resolve both menus together, never query per link. */
    public static function visible(): array
    {
        $menus = self::query()->firstOrFail()->lists();
        $paths = PageLinks::paths(array_column(array_merge(...array_values($menus)), 'target'));
        $visible = ['header' => [], 'footer' => []];
        foreach ($menus as $group => $entries) {
            foreach ($entries as $entry) {
                $key = $entry['target'];
                $url = $key === 'external' ? $entry['url'] : ($paths[$key] ?? null);
                if ($url !== null && empty($entry['hidden'])) {
                    $visible[$group][] = ['label' => $entry['label'], 'url' => $url, 'target' => $key];
                }
            }
        }

        return $visible;
    }

    public static function publish(array $menus, int $revision): void
    {
        DB::transaction(function () use ($menus, $revision): void {
            SiteSettings::lock();
            // Match withdrawal's lock order. No target can go offline between
            // validating its live route and committing both menus.
            $paths = PageLinks::paths(array_column(array_merge(...array_values($menus)), 'target'), lock: true);
            $record = self::lockForUpdate()->firstOrFail();
            if ($revision !== $record->revision) {
                throw ValidationException::withMessages(['revision' => 'The menus changed in another tab. Reload and check the latest version.']);
            }
            foreach ($menus as $group => $entries) {
                foreach ($entries as $i => $entry) {
                    $key = $entry['target'];
                    if ($key !== 'external' && ! isset($paths[$key])) {
                        throw ValidationException::withMessages(["$group.$i.target" => ucfirst($group).' link '.($i + 1).' needs a published destination.']);
                    }
                }
            }
            $record->menus = $menus;
            $record->revision++;
            $record->save();
        }, 3);
    }

    public static function references(int $id, bool $lock = false): array
    {
        $menus = self::query()->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail()->menus ?? [];
        $groups = [];
        foreach ($menus as $group => $entries) {
            foreach ($entries as $entry) {
                if ($entry['target'] === (string) $id && empty($entry['hidden'])) {
                    $groups[] = $group;
                    break;
                }
            }
        }

        return $groups;
    }

    public static function usesCategory(string $slug): bool
    {
        foreach (self::query()->firstOrFail()->menus ?? [] as $entries) {
            if (in_array('category-'.$slug, array_column($entries, 'target'), true)) {
                return true;
            }
        }

        return false;
    }

    public static function publishedTargetIds(): array
    {
        $ids = [];
        foreach (self::visible() as $entries) {
            foreach ($entries as $entry) {
                if (ctype_digit($entry['target'])) {
                    $ids[] = (int) $entry['target'];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    public static function externalLinks(): array
    {
        $urls = [];
        foreach (self::visible() as $entries) {
            foreach ($entries as $entry) {
                if ($entry['target'] === 'external') {
                    $urls[] = $entry['url'];
                }
            }
        }

        return array_values(array_unique($urls));
    }
}
