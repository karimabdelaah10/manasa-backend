<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('halaqas', function (Blueprint $table) {
            $table->string('not_held_reason', 10)->nullable()->after('status');          // teacher | academy | student
            $table->foreignId('makeup_of_id')->nullable()->after('rescheduled_from_id')->constrained('halaqas')->nullOnDelete();
        });

        // approval is per student row: a student with a pending postponement request waits alone
        Schema::table('attendances', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', fn (Blueprint $table) => $table->dropColumn('approved_at'));
        Schema::table('halaqas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('makeup_of_id');
            $table->dropColumn('not_held_reason');
        });
    }
};
