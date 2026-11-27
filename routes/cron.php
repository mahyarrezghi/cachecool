<?php

use App\Http\Controllers\CronController;
use Illuminate\Support\Facades\Route;

Route::post('/cron', CronController::class)
    ->middleware('throttle:30,1')
    ->name('cron.run.header');

Route::get('/cron/{token}', CronController::class)
    ->whereAlphaNumeric('token')
    ->middleware('throttle:30,1')
    ->name('cron.run');
