<?php

namespace App\Models;

use App\Collections\Presentation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The unique path covers both current and historic addresses, including drafts. */
final class PageAddresses
{
    /** Called inside the page save or publication transaction, after locking the owner. */
    public static function record(Post $page): void
    {
        $path = $page->page_path;
        $previous = $page->getRawOriginal('page_path');
        if ($previous && $previous !== '/' && $previous !== $path) {
            // A draft-only name is free to reuse. An address readers saw stays reserved.
            DB::table('page_addresses')->where('page_addresses.site_id', Site::currentId())->where('post_id', $page->id)->where('path', $previous)
                ->where('was_public', false)->delete();
        }

        // The root always has a homepage, even if the custom homepage moves.
        if ($path === '/') {
            return;
        }
        Site::lockForUpdate()->findOrFail(Site::currentId());
        if (Presentation::addresses()->where('path', $path)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['page_path' => 'A collection item owns this address.']);
        }
        $claim = DB::table('page_addresses')->where('page_addresses.site_id', Site::currentId())->where('path', $path);
        $owner = $claim->lockForUpdate()->value('post_id');
        if ($owner === null) {
            $claim->insert(['site_id' => Site::currentId(), 'path' => $path, 'post_id' => $page->id, 'was_public' => $page->isPublished()]);
        } elseif ((int) $owner !== $page->id) {
            throw ValidationException::withMessages(['page_path' => 'That address already redirects to another page. Choose a different one.']);
        } elseif ($page->isPublished()) {
            $claim->update(['was_public' => true]);
        }
    }

    /** @return list<string> */
    public static function aliases(Post $page): array
    {
        return DB::table('page_addresses')->where('page_addresses.site_id', Site::currentId())->where('post_id', $page->id)->where('was_public', true)
            ->where('path', '!=', $page->page_path)->orderBy('path')->pluck('path')->all();
    }

    public static function destination(string $path): ?string
    {
        $current = DB::table('page_addresses')->where('page_addresses.site_id', Site::currentId())
            ->join('posts', 'posts.id', '=', 'page_addresses.post_id')->where('posts.site_id', Site::currentId())
            ->where('page_addresses.path', $path)->where('was_public', true)
            ->whereNotNull('posts.published_at')->where('posts.page_path', '!=', $path)
            ->value('posts.page_path');

        return is_string($current) && preg_match('~^/(?:[a-z0-9]+(?:[-/][a-z0-9]+)*)?$~D', $current) ? $current : null;
    }
}
