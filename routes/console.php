<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fee reminders once a day, mid-morning Nigerian time.
Schedule::command('figureedu:fee-reminders')->dailyAt('10:00')->timezone('Africa/Lagos')->withoutOverlapping();
