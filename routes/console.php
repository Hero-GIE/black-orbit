<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('articles:sync-wordpress')->everyFifteenMinutes();

Schedule::command('personalities:rotate-featured')
    ->dailyAt('08:00')
    ->withoutOverlapping();
