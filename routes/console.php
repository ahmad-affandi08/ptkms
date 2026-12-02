<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('hr:remind')->everyThirtyMinutes()->withoutOverlapping();

Schedule::command('sales:remind')->dailyAt('01:00')->withoutOverlapping(); // 08:00 WIB
