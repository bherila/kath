<?php

namespace App\Models;

use App\Blocks\CollectionLists;
use App\Blocks\PageLinks;
use App\Collections\TripRecords;
use App\Layouts\Layout;
use App\Models\Concerns\BelongsToSite;
use App\Rules\PagePath;
use App\Uploads\MediaUsage;
use App\Uploads\PublishedMedia;
use App\View\Tags;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Post extends Model
{
    use BelongsToSite;

    /** @use HasFactory<PostFactory> */
    use HasFactory;

    protected $fillable = ['title', 'summary', 'happened_on', 'categories', 'peaks', 'template_id'];

    protected static function booted(): void
    {
        // Set once, so editing a title never breaks a shared link.
        static::creating(function (Post $post): void {
            $post->slug ??= self::availableSlug($post->title);
        });

        static::deleted(fn (Post $post) => PublishedMedia::post($post));
        static::saved(function (Post $post): void {
            if ($post->wasRecentlyCreated || $post->wasChanged(['html', 'cover', 'published_at'])) {
                PublishedMedia::post($post);
            }
            if ($post->isPage() && ($post->wasRecentlyCreated || $post->wasChanged(['page_path', 'published_at']))) {
                PageAddresses::record($post);
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isPage(): bool
    {
        return $this->page_path !== null;
    }

    public function publicPath(): string
    {
        if (! $this->isPage()) {
            return route('blog.show', $this, false);
        }
        $category = array_search($this->id, SiteSettings::categoryPages(), true);

        // Settings can put a page at a category's address. While the page is offline, the category lists its posts again.
        return $category !== false && self::query()->published()->whereKey($this->id)->exists() ? '/'.$category : $this->page_path;
    }

    public function incoming(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'published_page_links', 'target_id', 'source_id');
    }

    /** Serialise removal with publications that check this page as a target. */
    public function withdraw(bool $delete = false): void
    {
        DB::transaction(function () use ($delete): void {
            $target = self::query()->lockForUpdate()->findOrFail($this->id);
            if (SiteMenu::references($target->id, lock: true) || $target->incoming()->exists()) {
                throw ValidationException::withMessages(['links' => 'Remove the published links shown below before taking this content offline.']);
            }
            TripRecords::retire($target, $delete);
            CollectionLists::publish($target, []);
            PageLinks::clear($target);
            if ($delete) {
                $target->delete();
            } else {
                if ($target->isPublished()) {
                    $target->preserveLiveVersion();
                }
                $target->forceFill(['published_at' => null, 'draft_changed_at' => now(), 'draft_revision' => $target->draft_revision + 1])->save();
            }
        }, 3);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /** Whether the draft differs from what readers see. */
    public function hasUnpublishedChanges(): bool
    {
        return $this->isPublished() && $this->draft_revision !== ($this->published_revision ?? 0);
    }

    /** @return HasMany<PostVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PostVersion::class)->latest('id');
    }

    /**
     * Saves the editor's work without changing what readers see.
     *
     * @param  list<array{type: string, props: array<string, mixed>}>  $blocks
     * @param  int  $revision  The revision these blocks were based on
     * @return int|null The new revision, or null if the draft has moved on since
     */
    public function saveDraft(array $blocks, string $html, int $revision): ?int
    {
        return DB::transaction(function () use ($blocks, $html, $revision): ?int {
            MediaUsage::hold($blocks, $html);
            $draft = json_encode($blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            // The base query leaves updated_at alone: readers' copy has not changed.
            $saved = self::query()->whereKey($this->id)->where('draft_revision', $revision)->toBase()
                ->update(['draft' => $draft, 'draft_html' => $html, 'draft_changed_at' => now(), 'draft_revision' => $revision + 1, 'last_block_revision' => $revision + 1]);
            if ($saved === 1) {
                return $revision + 1;
            }

            // The same save sent twice, because the first reply was lost, is not a conflict.
            $this->refresh();

            return $this->draft_revision === $revision + 1 && $this->last_block_revision === $this->draft_revision
                && $this->draft === json_decode($draft, true) && $this->draft_html === $html
                ? $this->draft_revision
                : null;
        }, 3);
    }

    /** Only these public properties are versioned. The blog slug and content ID never change. */
    public function details(): array
    {
        $common = ['title' => $this->title, 'summary' => $this->summary, 'template_id' => $this->template_id,
            'cover' => $this->cover, 'seo' => $this->seo];

        return $common + ($this->isPage() ? ['page_path' => $this->page_path] : [
            'happened_on' => $this->happened_on->toDateString(),
            'categories' => $this->categories,
            'peaks' => $this->peaks,
            'collection_values' => $this->collection_values,
        ]);
    }

    /** Render a separate copy so draft fields cannot affect route lookup or live links. */
    /** The summary as readers see it. */
    public function summaryText(): string
    {
        return Tags::inPost($this, $this->summary);
    }

    public function draftCopy(): self
    {
        return (clone $this)->forceFill($this->draft_details ?? []);
    }

    public function saveDetails(array $details, int $revision): bool
    {
        return DB::transaction(function () use ($details, $revision): bool {
            $post = self::query()->lockForUpdate()->findOrFail($this->id);
            if ($post->draft_revision !== $revision) {
                return false;
            }
            $current = $post->draftCopy()->details();
            $details = array_replace($current, array_intersect_key($details, $current));
            if ($current !== $details) {
                $post->inheritLegacyBody();
                $post->replaceDraft($details, $post->draft, $post->draft_html);
            }

            return true;
        });
    }

    /** A legacy publication may have HTML but no separately saved draft. An explicit empty draft stays empty. */
    private function inheritLegacyBody(): void
    {
        if ($this->draft === null && $this->draft_html === null && ($this->html ?? '') !== '') {
            $this->draft_html = $this->html;
            $this->draft = $this->liveVersion()?->blocks;
        }
    }

    private function requireRevision(?int $revision): void
    {
        if ($revision !== null && $this->draft_revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'The draft changed in another tab. Review the latest version before continuing.']);
        }
    }

    private function replaceDraft(array $details, ?array $blocks, ?string $html, bool $discard = false): void
    {
        MediaUsage::hold($blocks, $html, $details['cover'] ?? null);
        $next = $this->draft_revision + 1;
        $this->timestamps = false;
        $this->forceFill([
            'draft_details' => $details === $this->details() ? null : $details,
            'draft' => $blocks,
            'draft_html' => $html,
            'draft_revision' => $next,
            'draft_changed_at' => now(),
            'published_revision' => $discard ? $next : $this->published_revision,
        ])->save();
        if ($this->collection_values !== null) {
            TripRecords::sync($this, auth()->user(), $discard);
        }
    }

    /** Shows the reviewed revision, its metadata, links and redirects in one transaction. */
    public function publish(User $user, ?int $revision = null): void
    {
        try {
            DB::transaction(function () use ($user, $revision): void {
                $post = self::query()->lockForUpdate()->findOrFail($this->id);
                $post->requireRevision($revision);
                $post->inheritLegacyBody();
                $details = $post->draftCopy()->details();
                if ($post->isPage()) {
                    PagePath::check($post, $details['page_path']);
                } elseif (array_diff($details['categories'], array_keys(SiteSettings::categories()))) {
                    throw ValidationException::withMessages(['categories' => 'This draft uses a removed category. Choose current categories and save the details before publishing.']);
                }
                MediaUsage::hold($post->draft, $post->draft_html, $details['cover'] ?? null);
                TripRecords::sync($post, $user, true);
                CollectionLists::publish($post, $post->draft ?? []);
                $sharedParts = Layout::publish($details['template_id'], $post->draft ?? []);
                PageLinks::publish($post, $post->draft ?? [], $post->draft_html);
                if ($post->isPublished() && $post->hasUnpublishedChanges()) {
                    $post->preserveLiveVersion();
                }
                if ($post->published_revision !== $post->draft_revision) {
                    $post->keepDraft($user, published: true);
                }
                $post->forceFill($details + [
                    'draft_details' => null,
                    'published_parts' => $sharedParts,
                    'html' => $post->draft_html,
                    'published_revision' => $post->draft_revision,
                    'published_at' => $post->published_at ?? now(),
                ])->save();
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            if (! $this->isPage()) {
                throw $error;
            }
            throw ValidationException::withMessages(['page_path' => 'That address was just taken. Choose another.']);
        }
        $this->refresh();
    }

    /** Older releases did not snapshot metadata or empty bodies. Keep the last live copy. */
    private function preserveLiveVersion(): void
    {
        $live = $this->liveVersion();
        if ($live) {
            if ($live->details === null) {
                $live->update(['details' => $this->details()]);
            }

            return;
        }

        $this->versions()->create([
            'published' => true,
            'details' => $this->details(),
            'blocks' => [],
            'html' => $this->html ?? '',
        ]);
    }

    public function liveVersion(): ?PostVersion
    {
        $version = $this->versions()->where('published', true)->first();

        // Legacy publications of an empty body left an older nonempty version behind.
        return $version && $version->html === ($this->html ?? '') ? $version : null;
    }

    /** Restore is scoped to the same entry and never mutates published data. */
    public function restore(PostVersion $version, User $user, ?int $revision = null, ?string $path = null): void
    {
        DB::transaction(function () use ($version, $user, $revision, $path): void {
            $post = self::query()->lockForUpdate()->findOrFail($this->id);
            $post->requireRevision($revision);
            $snapshot = $post->versions()->findOrFail($version->id);
            $details = ($snapshot->details ?? []) + $post->draftCopy()->details();
            if ($post->isPage()) {
                $details['page_path'] = $path ?? $details['page_path'];
                PagePath::check($post, $details['page_path']);
            }
            $post->protectDraft($user);
            $post->replaceDraft($details, $snapshot->blocks, $snapshot->html);
        });
        $this->refresh();
    }

    public function discard(User $user, int $revision): void
    {
        DB::transaction(function () use ($user, $revision): void {
            $post = self::query()->lockForUpdate()->findOrFail($this->id);
            $post->requireRevision($revision);
            abort_unless($post->hasUnpublishedChanges(), 409);
            $post->protectDraft($user);
            $live = $post->liveVersion();
            if (! $live && ($post->html ?? '') !== '') {
                throw ValidationException::withMessages(['revision' => 'The live blocks are unavailable. Your draft was kept.']);
            }
            $post->replaceDraft($post->details(), $live?->blocks ?? [], $post->html, discard: true);
        });
    }

    private function protectDraft(User $user): void
    {
        if ($this->draft_revision === $this->published_revision && $this->isPublished()) {
            return;
        }
        $details = $this->draftCopy()->details();
        // Avoid loading every historical HTML body while checking for a duplicate.
        foreach ($this->versions()->select(['blocks', 'details'])->cursor() as $known) {
            if ($known->blocks === ($this->draft ?? []) && $known->details === $details) {
                return;
            }
        }
        $this->keepDraft($user, published: false);
    }

    /** Replaces the draft's HTML, unless the draft has moved on since that revision. */
    public function refreshDraftHtml(string $html, int $revision): bool
    {
        return DB::transaction(function () use ($html, $revision): bool {
            MediaUsage::hold(null, $html);
            if (($this->draft ?? []) === [] && ($this->draft_html ?? '') !== '') {
                // Rendering an empty block array cannot reproduce legacy HTML.
                return $this->draft_revision === $revision;
            }

            return self::query()->whereKey($this->id)->where('draft_revision', $revision)->toBase()
                ->update(['draft_html' => $html]) === 1
                || self::query()->whereKey($this->id)->where('draft_revision', $revision)->exists();
        }, 3);
    }

    /** Replaces a version's HTML, and what readers see if that is the version they get. */
    public function refreshVersionHtml(PostVersion $version, string $html): void
    {
        DB::transaction(function () use ($version, $html): void {
            $post = self::query()->lockForUpdate()->findOrFail($this->id);
            if ($version->blocks === [] && $version->html !== '') {
                return;
            }
            $version->update(['html' => $html]);

            // Do not repopulate an empty publication during HTML refresh.
            $isLive = $post->isPublished() && ($post->html ?? '') !== '' && $post->versions()->where('published', true)->first()?->is($version);
            if ($isLive) {
                MediaUsage::hold($version->blocks, $html);
                PageLinks::publish($post, $version->blocks, $html);
                // The base query leaves updated_at alone: the story has not changed.
                self::query()->whereKey($post->id)->toBase()->update(['html' => $html]);
                PublishedMedia::post($post->forceFill(['html' => $html]));
            }
        });
    }

    private function keepDraft(User $user, bool $published): void
    {
        $this->versions()->create([
            'user_id' => $user->id,
            'details' => $this->draftCopy()->details(),
            'published' => $published,
            'blocks' => $this->draft ?? [],
            'html' => $this->draft_html ?? '',
        ]);
    }

    /** @param Builder<Post> $query */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /** @param Builder<Post> $query */
    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->orderByDesc('happened_on')->orderByDesc('id');
    }

    /** @param Builder<Post> $query */
    #[Scope]
    protected function inCategory(Builder $query, string $category): void
    {
        $query->whereJsonContains('categories', $category);
    }

    /** @return array<string, string> Slug => name, in menu order */
    public function categoryNames(): array
    {
        return array_intersect_key(SiteSettings::categories(), array_flip($this->categories));
    }

    /**
     * Every 14,000-foot peak in published 14ers posts, highest first, with its trips.
     *
     * @return Collection<int, array{name: string, elevation: int, posts: list<Post>}>
     */
    public static function fourteeners(): Collection
    {
        $peaks = [];
        foreach (self::query()->whereNull('collection_values')->published()->inCategory('14ers')->newestFirst()->get() as $post) {
            foreach ($post->peaks as $peak) {
                if ($peak['elevation'] >= 14000) {
                    $key = Str::lower($peak['name']);
                    $peaks[$key] ??= [...$peak, 'posts' => []];
                    $peaks[$key]['posts'][] = $post;
                }
            }
        }

        return collect([...array_values($peaks), ...TripRecords::climbed()])->sortBy([['elevation', 'desc'], ['name', 'asc']])->values();
    }

    private static function availableSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 80, '') ?: 'post';
        $slug = $base;
        for ($number = 2; self::query()->where('slug', $slug)->exists(); $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'happened_on' => 'date',
            'categories' => 'array',
            'peaks' => 'array',
            'cover' => 'array',
            'seo' => 'array',
            'collection_values' => 'array',
            'template_id' => 'integer',
            'published_parts' => 'array',
            'published_at' => 'datetime',
            'draft' => 'array',
            'draft_details' => 'array',
            'draft_changed_at' => 'datetime',
            'last_block_revision' => 'integer',
            'draft_revision' => 'integer',
            'published_revision' => 'integer',
        ];
    }
}
