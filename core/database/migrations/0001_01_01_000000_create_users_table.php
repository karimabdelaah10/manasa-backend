<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // a family can share one phone: the guardian and the children sign in with it,
            // and each child is told apart by its student number
            $table->string('phone', 20)->index();
            $table->string('country_code', 6)->default('+20');
            $table->string('whatsapp', 20)->nullable();
            $table->string('student_number', 12)->nullable()->unique();
            $table->string('email')->nullable()->index();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('gender', 6)->nullable();          // male | female
            $table->date('birth_date')->nullable();
            $table->string('country', 60)->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending | active | suspended | rejected
            $table->decimal('hourly_rate', 8, 2)->nullable(); // teachers: each has their own rate
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('phone')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
