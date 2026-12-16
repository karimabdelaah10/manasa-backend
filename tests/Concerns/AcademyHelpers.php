<?php

namespace Tests\Concerns;

use App\Models\AdminTeacherAssignment;
use App\Models\Council;
use App\Models\Country;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

/** people, councils and the seeded roles/countries that the council and halaqa tests share */
trait AcademyHelpers
{
    protected Country $egypt;

    protected function seedAcademy(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->egypt = Country::where('iso2', 'EG')->firstOrFail();
    }

    protected function superAdmin(): User
    {
        return User::role('super_admin')->firstOrFail();
    }

    protected function admin(string $name = 'أدمن'): User
    {
        $admin = User::factory()->create(['name' => $name]);
        $admin->assignRole('admin');

        return $admin;
    }

    protected function teacher(?User $admin = null, string $name = 'معلم', array $over = []): User
    {
        $t = User::factory()->create(array_replace(['name' => $name, 'country_id' => $this->egypt->id, 'hourly_rate' => 60], $over));
        $t->assignRole('teacher');
        if ($admin) {
            AdminTeacherAssignment::create(['admin_id' => $admin->id, 'teacher_id' => $t->id, 'starts_at' => now()->subDay()]);
        }

        return $t;
    }

    protected function student(string $name = 'طالب'): User
    {
        $s = User::factory()->create(['name' => $name, 'country_id' => $this->egypt->id]);
        $s->assignRole('student');

        return $s;
    }

    /** a guardian with children (each child is a student account) */
    protected function guardianWithChildren(int $kids = 1): array
    {
        $g = User::factory()->create(['name' => 'ولي أمر', 'country_id' => $this->egypt->id]);
        $g->assignRole('guardian');
        $children = [];
        for ($i = 1; $i <= $kids; $i++) {
            $c = User::factory()->create(['name' => 'ابن '.$i, 'phone' => $g->phone, 'student_number' => (string) random_int(100000, 999999), 'country_id' => $this->egypt->id]);
            $c->assignRole('student');
            $g->children()->attach($c->id);
            $children[] = $c;
        }

        return [$g, $children];
    }

    /** a council made directly (no batch yet) */
    protected function council(User $teacher, array $students, string $type = 'group', array $slots = null, string $startsAt = '2026-12-19'): Council
    {
        $c = Council::create([
            'name' => 'مجلس الاختبار', 'type' => $type, 'teacher_id' => $teacher->id, 'created_by' => $this->superAdmin()->id,
            'starts_at' => $startsAt, 'weekly_slots' => $slots ?? [['day' => 6, 'time' => '18:00', 'duration' => 60]],
        ]);
        $c->students()->attach(collect($students)->pluck('id')->all());

        return $c;
    }
}
