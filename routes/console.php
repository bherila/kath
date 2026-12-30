<?php

use App\Models\DailyPageView;
use App\Models\Site;
use Illuminate\Support\Facades\Schedule;

Schedule::call(static function (): void {
    foreach (Site::available()->lazyById() as $site) {
        $site->run(fn () => DailyPageView::discardExpired());
    }
})->dailyAt('00:05')->timezone('UTC');
Schedule::command('health:check-links')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('media:sync')->everyMinute()->withoutOverlapping(10);
