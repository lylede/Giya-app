<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Trip reminders: the container is always running (docker/start.sh runs schedule:work).
\Illuminate\Support\Facades\Schedule::command('giya:trip-reminders')->everyFiveMinutes()->withoutOverlapping();
