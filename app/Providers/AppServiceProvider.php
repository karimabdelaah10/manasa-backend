<?php

namespace App\Providers;

use App\Support\ArabicDigitsValidator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Arabic dates in the dashboard ("منذ دقيقتين", "١٦ ديسمبر")
        \Carbon\Carbon::setLocale(config('app.locale'));
        // numbers inside lang/ar/validation.php messages as Arabic-Indic digits
        Validator::resolver(fn ($translator, $data, $rules, $messages, $attributes) => new ArabicDigitsValidator($translator, $data, $rules, $messages, $attributes));
    }
}
