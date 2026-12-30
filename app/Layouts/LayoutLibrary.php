<?php

namespace App\Layouts;

use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** One template surrounds the page body. Shared sections can refer to other sections, never to a template. */
final class LayoutLibrary
{
    public const ELEMENTS = [
        'part' => 'Shared component', 'heading' => 'Heading', 'text' => 'Text',
        'brand' => 'Site name', 'header' => 'Main links', 'footer' => 'Footer links',
        'theme' => 'Theme switch', 'copyright' => 'Copyright', 'social' => 'Social links',
        'privacy' => 'Privacy choices', 'rule' => 'Divider', 'content' => 'Page content',
    ];

    public static function install(int $siteId): void
    {
        DB::transaction(function () use ($siteId): void {
            $table = DB::table('layout_parts')->where('site_id', $siteId);
            if ($table->where('code', 'default')->exists()) {
                return;
            }
            $add = static function (string $name, string $code, array $nodes) use ($siteId): int {
                $initial = json_encode($nodes, JSON_THROW_ON_ERROR);

                return DB::table('layout_parts')->insertGetId([
                    'site_id' => $siteId, 'code' => $code, 'kind' => $code === 'default' ? 'template' : 'component',
                    'name' => $name, 'draft' => $initial, 'published' => $initial, 'created_at' => now(), 'updated_at' => now(),
                ]);
            };
            $nav = $add('Navigation', 'navigation', [['kind' => 'header']]);
            $header = $add('Header', 'header', [['kind' => 'brand'], ['kind' => 'theme'], ['kind' => 'part', 'part' => $nav]]);
            $footer = $add('Footer', 'footer', [['kind' => 'copyright'], ['kind' => 'footer'], ['kind' => 'social'], ['kind' => 'privacy']]);
            $add('Site default', 'default', [['kind' => 'part', 'part' => $header], ['kind' => 'content'], ['kind' => 'part', 'part' => $footer]]);
        });
    }

    /** Get a consistent, site-local graph once. Do not fetch a row per instance. */
    public static function all(bool $lock = false): Collection
    {
        return LayoutPart::query()->when($lock, fn ($query) => $query->lockForUpdate())->orderBy('id')->get()->keyBy('id');
    }

    public static function create(string $kind, string $name): LayoutPart
    {
        $nodes = $kind === 'template' ? self::all()->firstWhere('code', 'default')?->published ?? [['kind' => 'content']] : [['kind' => 'text', 'text' => $name]];

        return LayoutPart::create(['kind' => $kind, 'name' => $name, 'draft' => $nodes]);
    }

    public static function save(LayoutPart $part, int $revision, User $user, string $name, array $nodes): void
    {
        self::change($part, $revision, function (LayoutPart $current, Collection $parts) use ($user, $name, $nodes): void {
            self::replace($current, $parts, $user, $name, $nodes);
        });
    }

    private static function replace(LayoutPart $part, Collection $parts, User $user, string $name, array $nodes): void
    {
        $slots = 0;
        $clean = [];
        foreach ($nodes as $node) {
            $kind = $node['kind'];
            $row = ['kind' => $kind];
            if ($kind === 'content') {
                $slots++;
            }
            if (in_array($kind, ['text', 'heading'], true)) {
                $row['text'] = trim($node['text'] ?? '');
                if ($row['text'] === '') {
                    self::invalid('Add text or remove the empty line.');
                }
            }
            if ($kind === 'part') {
                $row['part'] = (int) ($node['part'] ?? 0);
            }
            if ($kind === 'privacy' && filter_var($node['open'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $row['open'] = true;
            }
            $clean[] = $row;
        }
        if ($slots !== ($part->kind === 'template' ? 1 : 0)) {
            self::invalid('Keep exactly one Page content slot in a template and none in a component.');
        }
        self::expand($clean, $parts, [$part->id]);
        if ($part->draft === $clean && $part->name === $name) {
            return;
        }
        self::remember($part, $user);
        $part->name = $name;
        $part->draft = $clean;
        $part->revision++;
        $part->save();
    }

    private static function remember(LayoutPart $part, User $user): void
    {
        $part->history()->create(['name' => $part->name, 'user_id' => $user->id, 'nodes' => $part->draft, 'published' => $part->draft === $part->published]);
    }

    public static function restore(LayoutPart $part, int $revision, User $user, int $version): void
    {
        self::change($part, $revision, function (LayoutPart $current, Collection $parts) use ($user, $version): void {
            $snapshot = $current->history()->findOrFail($version);
            self::replace($current, $parts, $user, $snapshot->name, $snapshot->nodes);
        });
    }

    public static function publish(LayoutPart $part, int $revision, string $impact): void
    {
        self::change($part, $revision, function (LayoutPart $current, Collection $parts) use ($impact): void {
            if (! hash_equals(self::review($current, $parts, true)['impact'], $impact)) {
                throw ValidationException::withMessages(['impact' => 'The affected pages or components changed. Review again before publishing.']);
            }
            $current->published = $current->draft;
            // A change can invalidate a parent template even if it works in isolation.
            foreach ($parts as $candidate) {
                if ($candidate->published !== null) {
                    self::expand($candidate->published, $parts, [$candidate->id]);
                }
            }
            $current->revision++;
            $current->save();
        });
    }

    public static function archive(LayoutPart $part, int $revision): void
    {
        self::change($part, $revision, function (LayoutPart $current, Collection $parts): void {
            $uses = self::review($current, $parts, true);
            if ($current->code === 'default' || $uses['parents'] || $uses['pages']) {
                throw ValidationException::withMessages(['uses' => 'Remove the live uses shown below before archiving.']);
            }
            $current->delete();
        });
    }

    public static function recover(int $id, int $revision, User $user): void
    {
        DB::transaction(function () use ($id, $revision, $user): void {
            $part = LayoutPart::onlyTrashed()->lockForUpdate()->findOrFail($id);
            if ($part->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Reload the archive before restoring.']);
            }
            if ($part->published !== null && $part->draft !== $part->published) {
                $part->history()->create(['name' => $part->name, 'user_id' => $user->id, 'nodes' => $part->published, 'published' => true]);
            }
            $part->published = null;
            $part->revision++;
            $part->restore();
        });
    }

    private static function change(LayoutPart $part, int $revision, callable $action): void
    {
        DB::transaction(function () use ($part, $revision, $action): void {
            $parts = self::all(true);
            $current = $parts->get($part->id);
            if (! $current || $revision !== $current->revision) {
                throw ValidationException::withMessages(['revision' => 'The component or template changed. Reload to see the latest version.']);
            }
            $action($current, $parts);
        }, 3);
    }

    /** Expand only published children. Bound depth and total work, including repeated instances. */
    public static function expand(array $nodes, Collection $parts, array $ancestors = [], int &$remaining = 256): array
    {
        $flat = [];
        foreach ($nodes as $node) {
            if (--$remaining < 0 || count($ancestors) > 10) {
                self::invalid('This layout is too large or too deeply nested. Simplify the shared sections.');
            }
            if ($node['kind'] !== 'part') {
                $flat[] = $node;

                continue;
            }
            $child = $parts->get($node['part']);
            if (! $child || $child->kind !== 'component' || $child->published === null) {
                self::invalid('Choose a published component from this site.');
            }
            if (in_array($child->id, $ancestors, true)) {
                self::invalid('A component cannot contain itself, even through another component.');
            }
            array_push($flat, ...self::expand($child->published, $parts, [...$ancestors, $child->id], $remaining));
        }

        return $flat;
    }

    /** Whether a live design shows this element to readers, on every page or in a published story. */
    public static function shows(string $kind): bool
    {
        $parts = self::all();
        $holds = $parts->filter(fn (LayoutPart $part) => $part->published !== null
            && in_array($kind, array_column(self::expand($part->published, $parts), 'kind'), true));
        if ($holds->contains('code', 'default')) {
            return true;
        }

        return $holds->isNotEmpty() && Post::query()->published()->where(function ($query) use ($holds): void {
            $query->whereIn('template_id', $holds->where('kind', 'template')->modelKeys());
            foreach ($holds->where('kind', 'component')->modelKeys() as $id) {
                $query->orWhereJsonContains('published_parts', $id);
            }
        })->exists();
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['nodes' => $message]);
    }

    /** Walk the published graph in reverse. Unpublished uses warn but do not block archival. */
    public static function review(LayoutPart $part, ?Collection $parts = null, bool $lock = false): array
    {
        $parts ??= self::all();
        $affected = [$part->id => true];
        $parents = [];
        $drafts = [];
        do {
            $before = count($affected);
            foreach ($parts as $candidate) {
                if (! isset($affected[$candidate->id]) && array_intersect_key($affected, array_flip(array_column($candidate->published ?? [], 'part')))) {
                    $parents[$candidate->id] = $candidate->name;
                    $affected[$candidate->id] = true;
                }
            }
        } while (count($affected) > $before);
        foreach ($parts as $candidate) {
            if (! isset($affected[$candidate->id]) && in_array($part->id, array_column($candidate->draft, 'part'), true)) {
                $drafts[$candidate->id] = $candidate->name;
            }
        }
        $default = $parts->firstWhere('code', 'default')?->id;
        $siteWide = isset($affected[$default]);
        $pages = [];
        $fingerprint = hash_init('sha256');
        hash_update($fingerprint, json_encode([$parts->pluck('revision', 'id'), Site::currentId(), $part->id], JSON_THROW_ON_ERROR));
        $posts = Post::query()->published()->select(['id', 'slug', 'page_path', 'title', 'template_id', 'published_parts', 'published_revision'])->when($lock, fn ($query) => $query->lockForUpdate());
        foreach ($posts->lazyById(100) as $post) {
            if (isset($affected[$post->template_id ?? $default]) || array_intersect(array_keys($affected), $post->published_parts ?? [])) {
                $pages[$post->id] = ['title' => $post->title, 'url' => $post->publicPath()];
                hash_update($fingerprint, json_encode([$post->id, $post->published_revision, $post->publicPath()], JSON_THROW_ON_ERROR));
            }
        }
        $impact = hash_final($fingerprint);

        return compact('parents', 'drafts', 'siteWide', 'pages', 'impact');
    }
}
