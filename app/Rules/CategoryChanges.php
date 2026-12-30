<?php

namespace App\Rules;

use App\Blocks\PageLinks;
use App\Blocks\TripLists;
use App\Collections\Presentation;
use App\Models\Post;
use App\Models\PostVersion;
use App\Models\Site;
use App\Models\SiteMenu;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CategoryChanges
{
    public static function check(array $current, array $next): void
    {
        $added = array_keys(array_diff_key($next, $current));
        if ($added) {
            // Page paths reserve their whole first segment, including old public paths.
            $reserved = PagePath::reserved();
            foreach (Presentation::addresses()->pluck('path') as $path) {
                $reserved[] = explode('/', $path)[1];
            }
            foreach (DB::table('page_addresses')->where('site_id', Site::currentId())->pluck('path') as $path) {
                $reserved[] = explode('/', $path)[1];
            }
            foreach (Post::whereNotNull('page_path')->whereNotNull('draft_details')->pluck('draft_details') as $details) {
                $reserved[] = explode('/', $details['page_path'] ?? '/')[1];
            }
            foreach (array_intersect($added, $reserved) as $slug) {
                throw ValidationException::withMessages(['categories' => "/{$slug} conflicts with a site address, page, draft or redirect. Choose another address."]);
            }
        }

        $removed = array_keys(array_diff_key($current, $next));
        if (! $removed) {
            return;
        }

        foreach ($removed as $slug) {
            if (SiteMenu::usesCategory($slug)) {
                throw ValidationException::withMessages(['categories' => "Remove /{$slug} from Menus before removing this category."]);
            }
        }

        // The draft can differ from the live blocks. Read both in a single query,
        // excluding earlier versions and avoiding a query per post.
        $live = PostVersion::select('blocks')->whereColumn('post_id', 'posts.id')
            ->whereNotNull('posts.published_at')->where('published', true)->latest('id')->limit(1);
        $posts = Post::select(['id', 'title', 'categories', 'draft_details', 'draft'])
            ->selectSub($live, 'live_blocks')->withCasts(['live_blocks' => 'array']);
        foreach ($posts->lazyById(50) as $post) {
            $assigned = array_merge($post->categories ?? [], $post->draft_details['categories'] ?? []);
            $uses = array_intersect($removed, array_merge($assigned, self::blockCategories($post->draft ?? []), self::blockCategories($post->live_blocks ?? [])));
            if ($uses) {
                $label = $current[reset($uses)];
                throw ValidationException::withMessages(['categories' => "“{$post->title}” or its draft still uses {$label}. Change its categories, links or trip lists first."]);
            }
        }
    }

    private static function blockCategories(array $blocks): array
    {
        $categories = [];
        foreach (TripLists::lists($blocks) as $list) {
            if ($list['type'] === 'CategoryPosts') {
                $categories[] = $list['props']['category'];
            }
        }
        foreach (array_keys(PageLinks::references($blocks)) as $key) {
            if (is_string($key) && str_starts_with($key, 'category-')) {
                $categories[] = substr($key, 9);
            }
        }

        return $categories;
    }
}
