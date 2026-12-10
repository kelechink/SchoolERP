<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fee reminders once a day, mid-morning Nigerian time.
Schedule::command('figureedu:fee-reminders')->dailyAt('10:00')->timezone('Africa/Lagos')->withoutOverlapping();

// Milestone 6: backups, missed Paystack payments, platform billing.
Schedule::command('figureedu:backup')->dailyAt('02:00')->timezone('Africa/Lagos')->withoutOverlapping();
Schedule::command('figureedu:paystack-reconcile')->dailyAt('06:00')->timezone('Africa/Lagos')->withoutOverlapping();
Schedule::command('figureedu:platform-billing')->dailyAt('09:00')->timezone('Africa/Lagos')->withoutOverlapping();

// Milestone 7: assistant morning run before staff arrive (reminders wait for quiet hours to end).
Schedule::command('figureedu:assistant-morning')->dailyAt('06:45')->timezone('Africa/Lagos')->withoutOverlapping();

// Milestone 8: release stock held for store orders that were not paid in time.
Schedule::command('figureedu:store-holds')->hourly()->withoutOverlapping();
Schedule::command('figureedu:bus-stale')->everyMinute()->withoutOverlapping();
Schedule::command('figureedu:cbt-finalise')->everyMinute()->withoutOverlapping();
Schedule::command('figureedu:bus-prune')->dailyAt('02:30');

// Weekly practice: quizzes drafted Friday afternoon from the week's lesson notes; families get scores on Monday morning.
Schedule::command('figureedu:practice')->weeklyOn(5, '14:00')->timezone('Africa/Lagos')->withoutOverlapping();
Schedule::command('figureedu:practice --report')->weeklyOn(1, '07:30')->timezone('Africa/Lagos')->withoutOverlapping();
Schedule::command('figureedu:enquiry-follow-ups')->dailyAt('10:30')->timezone('Africa/Lagos')->withoutOverlapping();
Schedule::command('figureedu:chat-nudge')->everyFifteenMinutes()->withoutOverlapping();

// AI insights: Monday morning briefing on students at risk and weak subjects.
Schedule::command('figureedu:insights')->weeklyOn(1, '06:30')->timezone('Africa/Lagos')->withoutOverlapping();

// AI study helper: old chats are deleted (flagged ones are kept until followed up).
Schedule::command('figureedu:study-prune')->dailyAt('03:00')->timezone('Africa/Lagos');

// Morning nudges for approvers and storekeepers.
Schedule::command('figureedu:daily-alerts')->dailyAt('07:15')->timezone('Africa/Lagos')->withoutOverlapping();
