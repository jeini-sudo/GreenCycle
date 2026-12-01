<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\Api\V1\CareController;
use Illuminate\Support\Facades\Schedule;
use App\Http\Controllers\Api\V1\DecayController;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Schedule::call(function () {
    app(DecayController::class)->processDecay();
    app(CareController::class)->processAutomaticWatering();
})->everyMinute()
    ->name('tree-maintenance')
    ->withoutOverlapping();