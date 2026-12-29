<?php

namespace App\Models;

use App\Blocks\PageLinks;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    protected $fillable = ['title', 'summary', 'happened_on', 'categories', 'peaks'];

    protected static function booted(): void
    {
        // Set once, so editing a title never breaks a shared link.
        static::creating(function (Post $post): void {
            $post->slug ??= self::availableSlug($post->title);
        });

        static::saved(function (Post $post): void {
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
        return $this->page_path ?? route('blog.show', $this, false);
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
            if ($target->incoming()->exists()) {
                throw ValidationException::withMessages(['links' => 'Remove the published links shown below before taking this content offline.']);
            }
            PageLinks::clear($target);
            if ($delete) {
                $target->delete();
            } else {
                $target->forceFill(['published_at' => null])->save();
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
        $draft = json_encode($blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        // The base query leaves updated_at alone: readers' copy has not changed.
        $saved = self::query()->whereKey($this->id)->where('draft_revision', $revision)->toBase()
            ->update(['draft' => $draft, 'draft_html' => $html, 'draft_revision' => $revision + 1]);
        if ($saved === 1) {
            return $revision + 1;
        }

        // The same save sent twice, because the first reply was lost, is not a conflict.
        $this->refresh();

        return $this->draft_revision === $revision + 1 && $this->draft === json_decode($draft, true)
            ? $this->draft_revision
            : null;
    }

    /** Shows the draft to readers and keeps a copy of it. */
    public function publish(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $post = self::query()->lockForUpdate()->findOrFail($this->id);
            PageLinks::publish($post, $post->draft ?? [], $post->draft_html);
            if (($post->draft ?? []) !== [] && $post->published_revision !== $post->draft_revision) {
                $post->keepDraft($user, published: true);
            }
            $post->forceFill([
                'html' => $post->draft_html,
                'published_revision' => $post->draft_revision,
                'published_at' => $post->published_at ?? now(),
            ])->save();
        }, 3);
        $this->refresh();
    }

    /** Puts an earlier version in the draft. Work not kept elsewhere becomes a version first. */
    public function restore(PostVersion $version, User $user): void
    {
        DB::transaction(function () use ($version, $user): void {
            $post = self::query()->lockForUpdate()->findOrFail($this->id);
            if (($post->draft ?? []) !== [] && ! $post->versions()->pluck('blocks')->contains(fn (array $blocks): bool => $blocks === $post->draft)) {
                $post->keepDraft($user, published: false);
            }
            $post->forceFill([
                'draft' => $version->blocks,
                'draft_html' => $version->html,
                'draft_revision' => $post->draft_revision + 1,
            ])->save();
        });
        $this->refresh();
    }

    /** Replaces the draft's HTML, unless the draft has moved on since that revision. */
    public function refreshDraftHtml(string $html, int $revision): bool
    {
        return self::query()->whereKey($this->id)->where('draft_revision', $revision)->toBase()
            ->update(['draft_html' => $html]) === 1
            || self::query()->whereKey($this->id)->where('draft_revision', $revision)->exists();
    }

    /** Replaces a version's HTML, and what readers see if that is the version they get. */
    public function refreshVersionHtml(PostVersion $version, string $html): void
    {
        DB::transaction(function () use ($version, $html): void {
            $post = self::query()->lockForUpdate()->findOrFail($this->id);
            $version->update(['html' => $html]);

            // Publishing an empty post keeps no version, so its empty HTML must stay.
            $isLive = $post->isPublished() && ($post->html ?? '') !== '' && $post->versions()->where('published', true)->first()?->is($version);
            if ($isLive) {
                PageLinks::publish($post, $version->blocks, $html);
                // The base query leaves updated_at alone: the story has not changed.
                self::query()->whereKey($post->id)->toBase()->update(['html' => $html]);
            }
        });
    }

    private function keepDraft(User $user, bool $published): void
    {
        $this->versions()->create([
            'user_id' => $user->id,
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
        return array_intersect_key(config('site.categories'), array_flip($this->categories));
    }

    /**
     * Every 14,000-foot peak in published 14ers posts, highest first, with its trips.
     *
     * @return Collection<int, array{name: string, elevation: int, posts: list<Post>}>
     */
    public static function fourteeners(): Collection
    {
        $peaks = [];
        foreach (self::query()->published()->inCategory('14ers')->newestFirst()->get() as $post) {
            foreach ($post->peaks as $peak) {
                if ($peak['elevation'] >= 14000) {
                    $key = Str::lower($peak['name']);
                    $peaks[$key] ??= [...$peak, 'posts' => []];
                    $peaks[$key]['posts'][] = $post;
                }
            }
        }

        return collect($peaks)->sortBy([['elevation', 'desc'], ['name', 'asc']])->values();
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
            'published_at' => 'datetime',
            'draft' => 'array',
            'draft_revision' => 'integer',
            'published_revision' => 'integer',
        ];
    }
}
