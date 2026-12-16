<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** users whose free-text country says Egypt get Egypt's id; anything else stays null (and is counted in the output) */
    public function up(): void
    {
        $now = now();
        DB::table('countries')->insertOrIgnore([
            'name_ar' => 'مصر', 'name_en' => 'Egypt', 'iso2' => 'EG', 'phone_code' => '+20',
            'currency_code' => 'EGP', 'currency_name_ar' => 'جنيه مصري', 'currency_symbol' => 'ج.م',
            'timezone' => 'Africa/Cairo', 'is_active' => true, 'sort' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $egypt = DB::table('countries')->where('iso2', 'EG')->value('id');

        $moved = 0;
        $left = 0;
        DB::table('users')->whereNotNull('country')->where('country', '!=', '')->select('id', 'country')
            ->orderBy('id')->each(function ($u) use ($egypt, &$moved, &$left) {
                if (in_array(mb_strtolower(trim($u->country)), ['مصر', 'egypt', 'eg'], true)) {
                    DB::table('users')->where('id', $u->id)->update(['country_id' => $egypt]);
                    $moved++;
                } else {
                    $left++;
                }
            });

        if ($moved || $left) {
            fwrite(STDOUT, "users.country -> country_id: $moved moved to Egypt, $left left null\n");
        }
    }

    public function down(): void
    {
        // the text column comes back in the next migration's down(); nothing to undo here
    }
};
