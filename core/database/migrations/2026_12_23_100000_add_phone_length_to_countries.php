<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** the normal national number length per country (digits, no leading zero); empty = not set */
    public function up(): void
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->unsignedTinyInteger('phone_length')->nullable()->after('phone_code');
        });

        DB::table('countries')->where('iso2', 'EG')->update(['phone_length' => 10]);
    }

    public function down(): void
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->dropColumn('phone_length');
        });
    }
};
