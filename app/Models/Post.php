<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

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
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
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
        ];
    }
}
