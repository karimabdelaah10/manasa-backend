<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher accounts (brief 099): a settlement groups the "current" ledger entries of one teacher.
 * Ledger states keep their old names: current -> settled (= مستحق للصرف, due) -> paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users');
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3);
            $table->unsignedInteger('entries_count');
            $table->decimal('minutes', 10, 2)->default(0);
            $table->foreignId('settled_by')->constrained('users');
            $table->timestamp('settled_at');
            $table->text('notes')->nullable();
            // payout: null until the teacher received the amount (full payout only)
            $table->foreignId('paid_by')->nullable()->constrained('users');
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_method', 100)->nullable();
            $table->string('payment_reference', 190)->nullable();
            $table->timestamps();
            $table->index(['teacher_id', 'paid_at']);
        });

        Schema::table('teacher_ledger', function (Blueprint $table) {
            $table->string('currency', 3)->nullable()->after('amount');      // the teacher's country currency at the time of the entry
            $table->foreignId('settlement_id')->nullable()->after('state')->constrained('teacher_settlements')->nullOnDelete();
        });

        // entries written before this brief get the currency of the teacher's country
        DB::table('teacher_ledger')->whereNull('currency')->orderBy('id')->each(function ($row) {
            $code = DB::table('users')->join('countries', 'countries.id', '=', 'users.country_id')->where('users.id', $row->teacher_id)->value('countries.currency_code');
            if ($code) {
                DB::table('teacher_ledger')->where('id', $row->id)->update(['currency' => $code]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('teacher_ledger', function (Blueprint $table) {
            $table->dropConstrainedForeignId('settlement_id');
            $table->dropColumn('currency');
        });
        Schema::dropIfExists('teacher_settlements');
    }
};
