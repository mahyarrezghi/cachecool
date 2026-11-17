<?php

use App\Http\Controllers\CronController;
use Illuminate\Support\Facades\Route;

Route::get('/cron/{token}', CronController::class)
    ->whereAlphaNumeric('token')
    ->middleware('throttle:30,1')
    ->name('cron.run');
