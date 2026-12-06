<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('bets:settle')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command('odds:refresh')
    ->everyThreeHours()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('seasons:close')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();
