<?php

namespace Database\Seeders;

use App\Models\Country;
use Illuminate\Database\Seeder;

class CountriesSeeder extends Seeder
{
    public function run(): void
    {
        // Egypt only for now; the super admin adds the rest from the dashboard
        Country::updateOrCreate(['iso2' => 'EG'], [
            'name_ar' => 'مصر', 'name_en' => 'Egypt', 'phone_code' => '+20', 'phone_length' => 10,
            'currency_code' => 'EGP', 'currency_name_ar' => 'جنيه مصري', 'currency_symbol' => 'ج.م',
            'timezone' => 'Africa/Cairo', 'is_active' => true, 'sort' => 1,
        ]);
    }
}
