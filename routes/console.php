<?php

use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    /** @var ClosureCommand $this */
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatically mark attendance-exempt employees as Present on working days (9:00 AM Kuwait time)
Schedule::command('hr:mark-exempt-attendance')
    ->dailyAt('09:00')
    ->timezone('Asia/Kuwait')
    ->withoutOverlapping();

// Tell the HR manager who has not checked in today (10:00 AM Kuwait time, skips Friday & Saturday)
Schedule::command('hr:notify-missing-attendance')
    ->dailyAt('10:00')
    ->timezone('Asia/Kuwait')
    ->withoutOverlapping();
