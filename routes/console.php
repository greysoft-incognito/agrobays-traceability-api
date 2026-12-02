<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('ops:check')->hourly()->withoutOverlapping();
Schedule::command('submissions:check')->hourly()->withoutOverlapping();
Schedule::command('usage:close')->monthlyOn(1, '01:00')->withoutOverlapping();
