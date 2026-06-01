<?php

declare(strict_types=1);

use DigitaldevLx\LaravelEupago\Http\Controllers\CallbackController;
use DigitaldevLx\LaravelEupago\Http\Middleware\VerifyEupagoCallbackIp;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| EuPago Routes
|--------------------------------------------------------------------------
*/

Route::get('callback', [CallbackController::class, 'callback'])
    ->middleware([
        ThrottleRequests::class.':60,1',
        VerifyEupagoCallbackIp::class,
    ])
    ->name('callback');
