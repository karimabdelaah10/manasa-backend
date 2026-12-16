<?php

use App\Http\Controllers\Api\V1\ApplicationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CountryController;
use App\Http\Middleware\EnsureActiveAccount;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::get('countries', [CountryController::class, 'index']);

    Route::middleware('auth:api')->group(function () {
        // logout stays outside the active check: a suspended user can still sign out
        Route::post('auth/logout', [AuthController::class, 'logout']);

        // every other authenticated call needs an active account (put new API routes here)
        Route::middleware(EnsureActiveAccount::class)->group(function () {
            Route::get('auth/me', [AuthController::class, 'me']);
            Route::post('auth/refresh', [AuthController::class, 'refresh']);
        });
    });

    Route::middleware('throttle:5,1')->group(function () {
        Route::post('applications/student', [ApplicationController::class, 'student']);
        Route::post('applications/teacher', [ApplicationController::class, 'teacher']);
    });
});
