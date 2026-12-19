<?php

namespace Database\Seeders;

use App\Actions\Councils\ConfirmBatch;
use App\Actions\Councils\CreateBatch;
use App\Actions\Councils\CreateCouncil;
use App\Actions\Halaqas\ApproveHalaqa;
use App\Actions\Halaqas\ReportHalaqa;
use App\Actions\Halaqas\RequestPostponement;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\Role;
use App\Models\Country;
use App\Models\Halaqa;
use App\Models\RegistrationRequest;
use App\Models\User;
use App\Support\Codes;
use App\Support\Phone;
use Illuminate\Database\Seeder;

/**
 * Demo data to try the whole platform: a teacher, a guardian with two children (a boy and a girl),
 * one group council with a confirmed batch, past halaqas reported (most approved, the last one waiting),
 * the teacher's current account, and a postponement request on the next halaqa.
 *
 * php artisan db:seed --class=DemoSeeder   (needs DatabaseSeeder first; safe to run twice: it stops if the demo teacher exists)
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Ratel@2026';

    public const TEACHER_PHONE = '01011110001';

    public const GUARDIAN_PHONE = '01011110002';

    public function run(): void
    {
        $egypt = Country::where('iso2', 'EG')->firstOrFail();
        $admin = User::role(Role::SuperAdmin->value)->firstOrFail();

        if (User::where('phone', Phone::normalize(self::TEACHER_PHONE, '+20'))->exists()) {
            $this->command?->warn('Demo data already exists (teacher '.self::TEACHER_PHONE.'). Nothing done.');

            return;
        }

        // ---------- teacher (with an approved application, so his profile is complete) ----------
        $teacher = User::create([
            'name' => 'أحمد عبد الرحمن', 'gender' => 'male',
            'phone' => Phone::normalize(self::TEACHER_PHONE, '+20'), 'country_code' => '+20',
            'whatsapp' => Phone::normalize(self::TEACHER_PHONE, '+20'), 'email' => 'teacher.demo@ratel.test',
            'country_id' => $egypt->id, 'hourly_rate' => 80, 'status' => 'active', 'password' => self::PASSWORD,
        ]);
        $teacher->assignRole(Role::Teacher->value);
        RegistrationRequest::create([
            'reference' => Codes::reference(RequestType::Teacher), 'type' => RequestType::Teacher, 'user_id' => $teacher->id,
            'status' => RequestStatus::Approved, 'reviewed_by' => $admin->id, 'reviewed_at' => now()->subMonth(),
            'payload' => [
                'name' => $teacher->name, 'gender' => 'male', 'country_id' => $egypt->id, 'country_code' => '+20',
                'memorized_juz' => 30, 'has_ijazah' => true, 'riwayat' => ['حفص عن عاصم', 'ورش عن نافع'],
                'years_experience' => 8, 'teaches' => ['kids', 'adults'], 'hours_per_week' => 20,
                'bio' => 'حافظ للقرآن الكريم بإجازة متصلة السند برواية حفص عن عاصم، وبدرّس الأطفال والكبار من ٨ سنين بأسلوب هادي ومتدرّج.',
                // Sunday = 0 … Saturday = 6; m morning, n noon, a afternoon, e evening, l late
                'availability' => ['0' => ['e', 'l'], '2' => ['e'], '4' => ['a', 'e'], '6' => ['e', 'l']],
            ],
        ]);

        // ---------- guardian + two children (one family password) ----------
        $phone = Phone::normalize(self::GUARDIAN_PHONE, '+20');
        $guardian = User::create([
            'name' => 'محمد علي', 'gender' => 'male', 'phone' => $phone, 'country_code' => '+20', 'whatsapp' => $phone,
            'email' => 'guardian.demo@ratel.test', 'country_id' => $egypt->id, 'status' => 'active', 'password' => self::PASSWORD,
        ]);
        $guardian->assignRole(Role::Guardian->value);

        $kids = [];
        foreach ([['يوسف محمد', 'male', '2016-04-12'], ['مريم محمد', 'female', '2018-09-03']] as [$name, $gender, $birth]) {
            $kid = User::create([
                'name' => $name, 'gender' => $gender, 'birth_date' => $birth, 'phone' => $phone, 'country_code' => '+20',
                'student_number' => Codes::studentNumber(), 'country_id' => $egypt->id, 'status' => 'active', 'password' => self::PASSWORD,
            ]);
            $kid->assignRole(Role::Student->value);
            $guardian->children()->attach($kid->id);
            $kids[] = $kid;
        }
        [$yusuf, $maryam] = $kids;

        // ---------- a group council: Saturday and Tuesday 6 pm Cairo, started three weeks ago ----------
        $council = app(CreateCouncil::class)($teacher, $admin, [
            'name' => 'مجلس الفجر', 'type' => 'group', 'starts_at' => now('Africa/Cairo')->subWeeks(3)->toDateString(), 'ends_at' => null,
            'slots' => [['day' => 6, 'time' => '18:00', 'duration' => 60], ['day' => 2, 'time' => '18:00', 'duration' => 60]],
        ], [$yusuf->id, $maryam->id]);

        $batch = app(CreateBatch::class)($council, $admin, 12);
        app(ConfirmBatch::class)($batch, $admin);

        // ---------- past halaqas: reports (memorising Juz' Amma from the end), all approved but the last ----------
        $past = Halaqa::where('council_id', $council->id)->where('scheduled_at', '<', now()->subHours(2))->orderBy('scheduled_at')->get();
        $plan = [ // [surah, from ayah, to ayah] for the new part
            [114, 1, 6], [113, 1, 5], [112, 1, 4], [111, 1, 5], [110, 1, 3], [109, 1, 6], [108, 1, 3], [107, 1, 7],
        ];
        $notes = ['حفظ ممتاز وتجويد مضبوط.', 'محتاج يراجع مخارج الحروف شوية.', 'ما شاء الله، تقدّم واضح.', 'راجع اللي فات قبل الجديد.'];
        $ratings = ['excellent', 'very_good', 'good', 'very_good'];

        foreach ($past as $i => $halaqa) {
            [$surah, $from, $to] = $plan[$i % count($plan)];
            $review = $i > 0 ? $plan[($i - 1) % count($plan)] : null;
            $row = fn (User $s, int $k) => [
                'student_id' => $s->id, 'status' => 'present',
                'new_from_surah' => $surah, 'new_from_ayah' => $from, 'new_to_surah' => $surah, 'new_to_ayah' => $to,
                'review_from_surah' => $review[0] ?? null, 'review_from_ayah' => $review[1] ?? null,
                'review_to_surah' => $review[0] ?? null, 'review_to_ayah' => $review[2] ?? null,
                'rating' => $ratings[($i + $k) % count($ratings)], 'note' => $notes[($i + $k) % count($notes)],
            ];
            $rows = [$row($yusuf, 0), $row($maryam, 1)];
            if ($i === 2) { // Maryam was absent once
                $rows[1] = ['student_id' => $maryam->id, 'status' => 'absent', 'note' => 'غابت من غير اعتذار.'];
            }

            app(ReportHalaqa::class)($halaqa, $teacher, true, $rows);
            if ($i < $past->count() - 1) {
                app(ApproveHalaqa::class)($halaqa->refresh(), $admin);
            }
        }

        // ---------- the next halaqa: Yusuf asks to postpone (pending) ----------
        $next = Halaqa::where('council_id', $council->id)->where('scheduled_at', '>', now()->addHours(3))->orderBy('scheduled_at')->first();
        if ($next) {
            app(RequestPostponement::class)($next, $yusuf, $guardian, 'عنده امتحان في المدرسة تاني يوم.');
        }

        $this->command?->info('Demo data ready (password for everyone: '.self::PASSWORD.'):');
        $this->command?->table(['who', 'login'], [
            ['المعلم: '.$teacher->name, self::TEACHER_PHONE.' (role: teacher)'],
            ['ولي الأمر: '.$guardian->name, self::GUARDIAN_PHONE.' (no student number)'],
            ['الابن: '.$yusuf->name, self::GUARDIAN_PHONE.' + student number '.$yusuf->student_number],
            ['البنت: '.$maryam->name, self::GUARDIAN_PHONE.' + student number '.$maryam->student_number],
        ]);
    }
}
