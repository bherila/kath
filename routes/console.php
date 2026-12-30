<?php

use App\Models\DailyPageView;
use Illuminate\Support\Facades\Schedule;

Schedule::call([DailyPageView::class, 'discardExpired'])->dailyAt('00:05')->timezone('UTC');
Schedule::command('health:check-links')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('media:sync')->everyMinute()->withoutOverlapping(10);
