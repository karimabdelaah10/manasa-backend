<?php

use App\Http\Controllers\Api\V1\AlertController;
use App\Http\Controllers\Api\V1\ApplicationController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Controllers\Api\V1\TeacherController;
use App\Http\Middleware\EnsureRole;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CountryController;
use App\Http\Middleware\EnsureActiveAccount;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // not behind auth:api: an expired token (still inside the refresh window) must be able to renew itself
    Route::post('auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:30,1');

    Route::get('countries', [CountryController::class, 'index']);

    Route::middleware('auth:api')->group(function () {
        // logout stays outside the active check: a suspended user can still sign out
        Route::post('auth/logout', [AuthController::class, 'logout']);

        // every other authenticated call needs an active account (put new API routes here)
        Route::middleware(EnsureActiveAccount::class)->group(function () {
            Route::get('auth/me', [AuthController::class, 'me']);
            Route::post('auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1');

            // alerts for anyone (renewal for the teacher, a new request for the teacher...)
            Route::get('alerts', [AlertController::class, 'index']);
            Route::post('alerts/{alertId}/read', [AlertController::class, 'read'])->whereNumber('alertId');

            // teacher (parameter names end in "Id" on purpose: the dashboard has its own {halaqa} / {council} bindings)
            Route::middleware(EnsureRole::class.':teacher')->prefix('teacher')->group(function () {
                Route::get('councils', [TeacherController::class, 'councils']);
                Route::get('councils/{councilId}/halaqas', [TeacherController::class, 'halaqas'])->whereNumber('councilId');
                Route::get('halaqas/{halaqaId}', [TeacherController::class, 'halaqa'])->whereNumber('halaqaId');
                Route::post('halaqas/{halaqaId}/report', [TeacherController::class, 'report'])->whereNumber('halaqaId');
                Route::get('earnings', [TeacherController::class, 'earnings']);
                Route::get('postponement-requests', [TeacherController::class, 'postponementRequests']);
                Route::post('postponement-requests/{requestId}/accept', [TeacherController::class, 'accept'])->whereNumber('requestId');
                Route::post('postponement-requests/{requestId}/reject', [TeacherController::class, 'reject'])->whereNumber('requestId');
            });

            // student and guardian (a guardian acts for his children only)
            Route::middleware(EnsureRole::class.':student,guardian')->prefix('student')->group(function () {
                Route::get('councils', [StudentController::class, 'councils']);
                Route::get('halaqas', [StudentController::class, 'halaqas']);
                Route::get('halaqas/{halaqaId}', [StudentController::class, 'halaqa'])->whereNumber('halaqaId');
                Route::get('reports', [StudentController::class, 'reports']);
                Route::post('halaqas/{halaqaId}/postponement-requests', [StudentController::class, 'requestPostponement'])->whereNumber('halaqaId');
                Route::get('postponement-requests', [StudentController::class, 'postponementRequests']);
            });
        });
    });

    Route::middleware('throttle:5,1')->group(function () {
        Route::post('applications/student', [ApplicationController::class, 'student']);
        Route::post('applications/teacher', [ApplicationController::class, 'teacher']);
    });
});
