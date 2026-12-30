<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Models\Upload;
use App\Uploads\DeliveryCopy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SyncMedia extends Command
{
    protected $signature = 'media:sync {--all : Rebuild published copies for a planned delivery change}';

    protected $description = 'Retry pending published media exports and withdrawals';

    public function handle(): int
    {
        if (! DeliveryCopy::enabled()) {
            return self::SUCCESS;
        }
        $pending = 0;
        foreach (Site::available()->get() as $site) {
            $site->run(function () use (&$pending): void {
                if ($this->option('all')) {
                    Upload::query()->chunkById(80, function ($batch): void {
                        $keys = [];
                        foreach ($batch as $upload) {
                            if ($upload->kind === 'track') {
                                array_push($keys, ...array_column(array_filter($upload->track), 'key'));
                            } else {
                                $keys[] = $upload->key;
                            }
                        }
                        DeliveryCopy::schedule($keys);
                    });
                }
                DeliveryCopy::drain();
                $pending += DB::table('media_exports')->where('site_id', Site::currentId())->count();
            });
        }
        $this->line("Pending media changes: $pending");

        return $pending ? self::FAILURE : self::SUCCESS;
    }
}
