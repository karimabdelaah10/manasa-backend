<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * In-app alerts (brief 097, part B): an unreported halaqa, an escalated postponement request, a batch to renew.
 * Nothing suitable existed. `dedupe_key` makes every scheduled job idempotent (one alert per recipient per event);
 * `resolved_at` closes an alert when its cause is dealt with (the halaqa gets reported, the request decided, a new batch made).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();   // the recipient
            $table->string('type', 40);            // unreported_halaqa | postponement_requested | postponement_escalated | renewal_needed
            $table->string('subject');             // the text shown to the person
            $table->string('subject_type', 40)->nullable();   // halaqa | postponement | council
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('council_id')->nullable();
            $table->string('dedupe_key', 80);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'dedupe_key']);
            $table->index(['user_id', 'read_at', 'resolved_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
