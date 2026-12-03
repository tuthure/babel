<?php

declare(strict_types=1);

use App\Console\Commands\AnnoncerBibliotheque;
use App\Console\Commands\ReleverTextesBannis;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(AnnoncerBibliotheque::class)
    ->everyFiveMinutes()
    ->withoutOverlapping(5);

Schedule::command(ReleverTextesBannis::class)
    ->everyFifteenMinutes()
    ->withoutOverlapping(10);
