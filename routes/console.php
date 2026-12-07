<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Trip reminders: the container is always running (docker/start.sh runs schedule:work).
\Illuminate\Support\Facades\Schedule::command('giya:trip-reminders')->everyFiveMinutes()->withoutOverlapping();

// Fiestas and other dated events, pushed to every devotee with notifications on.
\Illuminate\Support\Facades\Schedule::command('giya:event-reminders')->everyFiveMinutes()->withoutOverlapping();

// Sunday Mass: a reminder on Saturday at 5 PM, Cebu time, naming the pilgrim's parish.
\Illuminate\Support\Facades\Schedule::command('giya:mass-reminders')->saturdays()->at('17:00')->timezone('Asia/Manila')->withoutOverlapping();
