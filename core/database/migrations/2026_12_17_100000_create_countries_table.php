<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 80);
            $table->string('name_en', 80);
            $table->char('iso2', 2)->unique();
            $table->string('phone_code', 8);                 // +20
            $table->char('currency_code', 3);                // ISO 4217
            $table->string('currency_name_ar', 60);
            $table->string('currency_symbol', 12);
            $table->string('timezone', 64);                  // IANA
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('countries');
    }
};
