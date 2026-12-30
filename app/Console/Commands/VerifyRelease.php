<?php

namespace App\Console\Commands;

use App\Http\Controllers\BlogController;
use App\Models\PageAddresses;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VerifyRelease extends Command
{
    protected $signature = 'release:verify';

    protected $description = 'Check migration history, page addresses and public rendering without publishing changes';

    public function handle(Migrator $migrator, BlogController $blog): int
    {
        $files = $migrator->getMigrationFiles(database_path('migrations'));
        if (! $files || ! $migrator->repositoryExists() || array_diff(array_keys($files), $migrator->getRepository()->getRan())) {
            $this->error('The migration ledger is incomplete.');

            return self::FAILURE;
        }

        if (! Schema::hasColumns('daily_page_views', ['day', 'subject', 'views', 'opted_in_views', 'browsers', 'registers']) ||
            ! Schema::hasColumns('posts', ['draft_details', 'last_block_revision', 'draft_changed_at', 'cover']) ||
            ! Schema::hasColumns('uploads', ['deleted_at', 'purged_at']) ||
            ! Schema::hasColumns('external_link_checks', ['url_hash', 'checked_at', 'failed_days']) ||
            ! Schema::hasColumn('ignored_health_issues', 'fingerprint') ||
            ! Schema::hasColumns('site_settings', ['settings', 'preview_key', 'revision']) ||
            ! Schema::hasColumns('site_menus', ['menus', 'revision']) ||
            ! DB::table('site_settings')->where('id', 1)->exists() ||
            ! DB::table('site_menus')->where('id', 1)->exists() ||
            ! Schema::hasColumn('post_versions', 'details') || ! $this->addressesMatch()) {
            $this->error('The CMS schema or page address history is incomplete.');

            return self::FAILURE;
        }

        // Exercise the real controllers, templates, database reads and asset manifest
        // without opening a public maintenance exception or printing rendered content.
        $home = $blog->home(Request::create('/'))->render();
        $index = $blog->index()->render();
        $sitemap = $blog->sitemap();
        if (! str_contains($home, '<main') || ! str_contains($index, '<main') ||
            ! $sitemap->isOk() || ! str_contains($sitemap->getContent(), '<urlset')) {
            $this->error('Public rendering failed.');

            return self::FAILURE;
        }

        $this->info('Release verified.');

        return self::SUCCESS;
    }

    private function addressesMatch(): bool
    {
        $missing = DB::table('posts as p')
            ->leftJoin('page_addresses as a', function ($join): void {
                $join->on('a.post_id', '=', 'p.id')->on('a.path', '=', 'p.page_path');
            })
            ->where('p.page_path', '!=', '/')
            ->where(fn ($query) => $query->whereNull('a.path')
                ->orWhere(fn ($live) => $live->whereNotNull('p.published_at')->where('a.was_public', false)))
            ->exists();
        if ($missing) {
            return false;
        }

        // Exercise the actual resolver once, regardless of the number of aliases.
        $alias = DB::table('page_addresses as a')->join('posts as p', 'p.id', '=', 'a.post_id')
            ->where('a.was_public', true)->whereNotNull('p.published_at')
            ->whereColumn('a.path', '!=', 'p.page_path')->first(['a.path', 'p.page_path']);

        return ! $alias || PageAddresses::destination($alias->path) === $alias->page_path;
    }
}
