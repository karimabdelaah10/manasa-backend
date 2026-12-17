<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesSeeder::class);
        $this->call(CountriesSeeder::class);

        // the first super admin, from .env
        $admin = User::firstOrCreate(
            ['phone' => Phone::normalize(env('SUPER_ADMIN_PHONE', '01000000000')), 'student_number' => null],
            [
                'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
                'password' => env('SUPER_ADMIN_PASSWORD', 'change-me'),
                'status' => 'active',
            ],
        );
        $admin->assignRole(Role::SuperAdmin->value);
    }
}
