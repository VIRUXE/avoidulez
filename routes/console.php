<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Volunteer maps change during the day; a fresh import at 04:00 UTC keeps
// the camera list current without anyone remembering to run it.
Schedule::command('cameras:refresh')->dailyAt('04:00');
