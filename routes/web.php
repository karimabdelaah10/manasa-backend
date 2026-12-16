<?php

use App\Enums\Role;
use App\Http\Controllers\Dashboard\AccountController;
use App\Http\Controllers\Dashboard\AdminController;
use App\Http\Controllers\Dashboard\ApplicationController;
use App\Http\Controllers\Dashboard\AuthController;
use App\Http\Controllers\Dashboard\CountryController;
use App\Http\Controllers\Dashboard\HomeController;
use App\Http\Controllers\Dashboard\StudentController;
use App\Http\Controllers\Dashboard\TeacherController;
use App\Http\Middleware\EnsureDashboardAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\User;
use App\Support\Visibility;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

/*
 * People pages: every binding is limited to what the signed-in user may see, so anything else is a 404
 * (an admin sees only his own teachers and their students; the super admin sees everyone).
 */
Route::bind('teacher', fn ($id) => Visibility::teachers(request()->user())->findOrFail($id));
Route::bind('family', fn ($id) => Visibility::families(request()->user())->findOrFail($id));
Route::bind('admin', fn ($id) => User::role(Role::Admin->value)->findOrFail($id));
Route::bind('account', function ($id) {
    $user = User::findOrFail($id);
    abort_unless(Visibility::canSee(request()->user(), $user), 404);

    return $user;
});

Route::prefix('dashboard')->name('dashboard.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AuthController::class, 'show'])->name('login');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    });

    Route::middleware(['auth', EnsureDashboardAccess::class])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', HomeController::class)->name('home');

        Route::middleware(EnsureSuperAdmin::class)->prefix('countries')->name('countries.')->group(function () {
            Route::get('/', [CountryController::class, 'index'])->name('index');
            Route::get('create', [CountryController::class, 'create'])->name('create');
            Route::post('/', [CountryController::class, 'store'])->name('store');
            Route::get('{country}/edit', [CountryController::class, 'edit'])->name('edit');
            Route::put('{country}', [CountryController::class, 'update'])->name('update');
            Route::get('{country}/deactivate', [CountryController::class, 'confirmDeactivate'])->name('deactivate');
            Route::post('{country}/deactivate', [CountryController::class, 'deactivate']);
            Route::post('{country}/activate', [CountryController::class, 'activate'])->name('activate');
        });

        Route::prefix('teachers')->name('teachers.')->group(function () {
            Route::get('/', [TeacherController::class, 'index'])->name('index');
            Route::get('create', [TeacherController::class, 'create'])->name('create');
            Route::post('/', [TeacherController::class, 'store'])->name('store');
            Route::get('{teacher}', [TeacherController::class, 'show'])->name('show');
            Route::put('{teacher}', [TeacherController::class, 'update'])->name('update');
        });

        Route::prefix('students')->name('students.')->group(function () {
            Route::get('/', [StudentController::class, 'index'])->name('index');
            Route::get('create', [StudentController::class, 'create'])->name('create');
            Route::post('/', [StudentController::class, 'store'])->name('store');
            Route::get('{family}', [StudentController::class, 'show'])->name('show');
        });

        Route::prefix('accounts/{account}')->name('accounts.')->group(function () {
            Route::post('suspend', [AccountController::class, 'suspend'])->name('suspend');
            Route::post('reactivate', [AccountController::class, 'reactivate'])->name('reactivate');
            Route::post('reset-password', [AccountController::class, 'resetPassword'])->name('reset-password');
        });

        Route::middleware(EnsureSuperAdmin::class)->prefix('admins')->name('admins.')->group(function () {
            Route::get('/', [AdminController::class, 'index'])->name('index');
            Route::get('create', [AdminController::class, 'create'])->name('create');
            Route::post('/', [AdminController::class, 'store'])->name('store');
            Route::post('promote', [AdminController::class, 'promote'])->name('promote');
            Route::get('{admin}', [AdminController::class, 'show'])->name('show');
            Route::post('{admin}/teachers', [AdminController::class, 'assign'])->name('assign');
            Route::post('{admin}/replace', [AdminController::class, 'replace'])->name('replace');
            Route::post('{admin}/remove-role', [AdminController::class, 'removeRole'])->name('remove-role');
        });

        Route::get('applications',[ApplicationController::class, 'index'])->name('applications.index');
        Route::get('applications/{application}', [ApplicationController::class, 'show'])->name('applications.show');
        Route::post('applications/{application}/review', [ApplicationController::class, 'review'])->name('applications.review');
        Route::get('applications/{application}/files/{file}', [ApplicationController::class, 'file'])->name('applications.file');
    });
});
