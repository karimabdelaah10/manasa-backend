<?php

namespace Tests\Feature\Api;

use App\Enums\BatchStatus;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Council;
use App\Models\Halaqa;
use App\Models\RegistrationRequest;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** brief 103: Arabic validation messages, the teacher profile in /auth/me, halaqa flags, refresh, one phone rule */
class Brief103Test extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** the test app lives across requests: forget the cached guard user so each call re-reads the token */
    private function call103(string $method, string $uri, ?string $token = null, array $data = [])
    {
        $this->freshProcess();
        $this->flushHeaders();

        return ($token ? $this->withToken($token) : $this)->json($method, $uri, $data);
    }

    /** one request = one process in real life: forget the guard and the JWT objects that remember the last token / refresh flow */
    private function freshProcess(): void
    {
        $this->app['auth']->forgetGuards();
        foreach (['tymon.jwt', 'tymon.jwt.auth', 'tymon.jwt.manager', 'tymon.jwt.payload.factory'] as $name) {
            $this->app->forgetInstance($name);
        }
    }

    private function login(string $phone, string $role = 'student'): string
    {
        $this->freshProcess();

        return $this->postJson('/api/v1/auth/login', ['role' => $role, 'phone' => $phone, 'password' => 'password'])->assertOk()->json('access_token');
    }

    /* ---------- 1. Arabic messages ---------- */

    public function test_the_default_locale_is_arabic_and_messages_read_naturally(): void
    {
        $this->assertSame('ar', app()->getLocale());
        $this->assertSame('en', config('app.fallback_locale'));

        $v = Validator::make(['name' => 'اب'], ['name' => 'min:3']);
        $this->assertTrue($v->fails());
        $this->assertSame('الاسم لازم يكون 3 حروف على الأقل.', $v->errors()->first('name'));
    }

    public function test_an_api_validation_error_is_in_arabic_with_the_field_name(): void
    {
        $res = $this->postJson('/api/v1/applications/teacher', [])->assertUnprocessable();

        $this->assertSame('الاسم مطلوب.', $res->json('errors.name.0'));
        $this->assertSame('رقم الموبايل مطلوب.', $res->json('errors.phone.0'));
    }

    public function test_a_custom_arabic_message_stays_as_written(): void
    {
        $res = $this->postJson('/api/v1/applications/teacher', ['country_id' => $this->egypt->id, 'country_code' => '+966'])->assertUnprocessable();

        $this->assertSame('كود الدولة لازم يطابق الدولة المختارة (+20).', $res->json('errors.country_code.0'));
    }

    /* ---------- 2. profile ---------- */

    private function approvedTeacher(): User
    {
        $admin = $this->admin('خالد سالم');
        $t = $this->teacher($admin, 'محمود', ['email' => 'mahmoud@example.com']);
        $request = RegistrationRequest::create([
            'reference' => 'T-10001', 'type' => RequestType::Teacher, 'user_id' => $t->id, 'status' => RequestStatus::Approved,
            'payload' => ['bio' => 'نبذة', 'riwayat' => ['حفص', 'شعبة'], 'years_experience' => 9, 'memorized_juz' => 30,
                'teaches' => ['kids', 'adults'], 'availability' => ['6' => ['e']]],
        ]);
        $request->files()->create(['kind' => 'ijazah', 'disk' => 'local', 'path' => 'x/ijazah.pdf', 'original_name' => 'ijazah.pdf', 'mime' => 'application/pdf', 'size' => 10]);
        $request->files()->create(['kind' => 'recitation', 'disk' => 'local', 'path' => 'x/r.webm', 'original_name' => 'r.webm', 'mime' => 'audio/webm', 'size' => 10]);

        return $t;
    }

    public function test_a_teachers_me_has_the_profile_from_his_approved_application(): void
    {
        $t = $this->approvedTeacher();
        $token = $this->login($t->phone, 'teacher');

        $me = $this->call103('GET', '/api/v1/auth/me', $token)->assertOk()->json('data');

        $this->assertSame('mahmoud@example.com', $me['email']);
        $this->assertSame(['id' => $this->egypt->id, 'name' => $this->egypt->name_ar, 'code' => 'EG'], $me['country']);
        $this->assertNotNull($me['joined_at']);
        $this->assertSame('نبذة', $me['teacher']['bio']);
        $this->assertSame(['حفص', 'شعبة'], $me['teacher']['riwayat']);
        $this->assertTrue($me['teacher']['has_ijazah']);
        $this->assertSame(9, $me['teacher']['years_experience']);
        $this->assertSame(30, $me['teacher']['memorized_juz']);
        $this->assertSame(['name' => 'خالد سالم'], $me['teacher']['responsible_admin']);
        $this->assertArrayNotHasKey('ijazah_url', $me['teacher']);
        $this->assertArrayNotHasKey('age', $me);
    }

    public function test_a_teacher_made_in_the_dashboard_has_empty_application_fields(): void
    {
        $t = $this->teacher($this->admin());
        $me = $this->call103('GET', '/api/v1/auth/me', $this->login($t->phone, 'teacher'))->assertOk()->json('data');

        $this->assertNull($me['teacher']['bio']);
        $this->assertNull($me['teacher']['has_ijazah']);
    }

    public function test_a_pending_application_does_not_feed_the_profile(): void
    {
        $t = $this->teacher($this->admin());
        RegistrationRequest::create(['reference' => 'T-10002', 'type' => RequestType::Teacher, 'user_id' => $t->id, 'status' => RequestStatus::Pending, 'payload' => ['bio' => 'سرّي']]);

        $me = $this->call103('GET', '/api/v1/auth/me', $this->login($t->phone, 'teacher'))->json('data');
        $this->assertNull($me['teacher']['bio']);
    }

    public function test_a_guardian_me_has_country_is_child_and_the_childs_age_only_with_a_birth_date(): void
    {
        [$g, $kids] = $this->guardianWithChildren(2);
        $kids[0]->update(['birth_date' => now()->subYears(9)->startOfYear()]);

        $me = $this->call103('GET', '/api/v1/auth/me', $this->login($g->phone))->assertOk()->json('data');

        $this->assertFalse($me['is_child']);
        $this->assertSame('EG', $me['country']['code']);
        $this->assertArrayNotHasKey('teacher', $me);
        $this->assertArrayNotHasKey('age', $me);
        $this->assertTrue($me['children'][0]['is_child']);
        $this->assertSame(9, $me['children'][0]['age']);
        $this->assertArrayNotHasKey('age', $me['children'][1]);
    }

    /* ---------- 3a. halaqa flags ---------- */

    private function halaqaFor(User $teacher, string $utc): Halaqa
    {
        $c = $this->council($teacher, [$this->student()]);
        $c->batches()->create(['sessions_count' => 8, 'status' => BatchStatus::Confirmed]);

        return Halaqa::create(['council_id' => $c->id, 'batch_id' => $c->batches()->value('id'), 'scheduled_at' => Carbon::parse($utc, 'UTC'), 'duration_minutes' => 60, 'status' => 'scheduled']);
    }

    public function test_the_halaqa_says_if_it_is_locked_and_if_this_teacher_can_report_it(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00', 'UTC'));
        $t = $this->teacher($this->admin());
        $past = $this->halaqaFor($t, '2026-12-19 16:00:00');
        $future = $this->halaqaFor($t, '2026-12-22 16:00:00');
        $locked = $this->halaqaFor($t, '2026-12-18 16:00:00');
        $locked->forceFill(['locked' => true])->save();
        $other = $this->teacher($this->admin('تاني'), 'معلم تاني');

        $this->actingAs($t, 'api');
        $this->assertTrue($this->getJson("/api/v1/teacher/halaqas/$past->id")->assertOk()->json('data.can_report'));
        $this->assertFalse($this->getJson("/api/v1/teacher/halaqas/$past->id")->json('data.locked'));
        $this->assertFalse($this->getJson("/api/v1/teacher/halaqas/$future->id")->json('data.can_report'));
        $this->assertTrue($this->getJson("/api/v1/teacher/halaqas/$locked->id")->json('data.locked'));
        $this->assertFalse($this->getJson("/api/v1/teacher/halaqas/$locked->id")->json('data.can_report'));

        $list = $this->getJson('/api/v1/teacher/councils/'.$past->council_id.'/halaqas')->assertOk()->json('data.0');
        $this->assertTrue($list['can_report']);
        $this->assertArrayHasKey('locked', $list);

        // the report itself gives the flag back, false once approved
        $past->forceFill(['approved_at' => now()])->save();
        $this->assertFalse($this->getJson("/api/v1/teacher/halaqas/$past->id")->json('data.can_report'));

        $this->assertNotSame($other->id, $t->id);
    }

    /* ---------- 3b. refresh ---------- */

    public function test_refresh_works_with_an_expired_token_inside_the_refresh_window(): void
    {
        $s = $this->student();
        $token = $this->login($s->phone);

        Carbon::setTestNow(now()->addMinutes(config('jwt.ttl') + 30));
        $this->call103('GET', '/api/v1/auth/me', $token)->assertUnauthorized();   // expired for normal calls

        $res = $this->call103('POST', '/api/v1/auth/refresh', $token)->assertOk();
        $this->assertNotSame($token, $res->json('access_token'));
        $this->assertSame($s->id, $res->json('user.id'));

        $this->call103('GET', '/api/v1/auth/me', $res->json('access_token'))->assertOk();
        // the old one is blacklisted now
        $this->call103('POST', '/api/v1/auth/refresh', $token)->assertUnauthorized();
    }

    public function test_refresh_fails_past_the_refresh_window_and_without_a_token(): void
    {
        $token = $this->login($this->student()->phone);

        $this->call103('POST', '/api/v1/auth/refresh')->assertUnauthorized();

        Carbon::setTestNow(now()->addMinutes(config('jwt.refresh_ttl') + 5));
        $this->call103('POST', '/api/v1/auth/refresh', $token)->assertUnauthorized();
    }

    public function test_a_logged_out_token_cannot_be_refreshed(): void
    {
        $token = $this->login($this->student()->phone);

        $this->call103('POST', '/api/v1/auth/logout', $token)->assertOk();
        $this->call103('POST', '/api/v1/auth/refresh', $token)->assertUnauthorized();
    }

    public function test_a_suspended_account_cannot_refresh(): void
    {
        $s = $this->student();
        $token = $this->login($s->phone);
        $s->update(['status' => 'suspended']);

        $this->call103('POST', '/api/v1/auth/refresh', $token)->assertForbidden()->assertJsonPath('code', 'suspended');
    }

    /* ---------- 3c. one phone rule ---------- */

    public function test_the_phone_rule(): void
    {
        $this->assertSame('1011112222', Phone::normalize('01011112222'));
        $this->assertSame('1011112222', Phone::normalize('1011112222'));
        $this->assertSame('1011112222', Phone::normalize('٠١٠١١١١٢٢٢٢'));
        $this->assertSame('1011112222', Phone::normalize(' 010-1111 2222 '));
    }

    public function test_the_model_normalizes_on_save(): void
    {
        $u = User::factory()->create(['phone' => '01011112222', 'whatsapp' => '01099998888']);

        $this->assertSame('1011112222', $u->fresh()->phone);
        $this->assertSame('1099998888', $u->fresh()->whatsapp);
        $this->assertSame('+20', $u->fresh()->country_code);
    }

    public function test_login_finds_the_same_person_with_or_without_the_zero(): void
    {
        $s = $this->student();
        $s->update(['phone' => '01011112222']);

        $this->login('01011112222');
        $this->login('1011112222');
        $this->login('٠١٠١١١١٢٢٢٢');
    }

    public function test_an_application_with_the_other_spelling_of_a_taken_phone_is_refused(): void
    {
        $s = $this->student();
        $s->update(['phone' => '01011112222']);

        $res = $this->post('/api/v1/applications/teacher', [
            'name' => 'محمد علي', 'gender' => 'male', 'phone' => '1011112222', 'country_code' => '+20', 'country_id' => $this->egypt->id,
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'memorized_juz' => 30,
            'has_ijazah' => '0', 'years_experience' => 5, 'teaches' => ['kids'], 'availability' => ['6' => ['e']],
            'hours_per_week' => 12, 'recitation' => \Illuminate\Http\UploadedFile::fake()->create('r.webm', 100, 'audio/webm'), 'agree' => '1',
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $res->assertJsonValidationErrors('phone');
        $this->assertSame(1, User::where('phone', '1011112222')->count());
    }

    public function test_the_dashboard_create_and_the_free_check_use_the_same_rule(): void
    {
        $super = $this->superAdmin();
        $s = $this->student();
        $s->update(['phone' => '01011112222']);

        $this->actingAs($super)->post('/dashboard/teachers', [
            'name' => 'معلم جديد', 'gender' => 'male', 'country_id' => $this->egypt->id, 'phone' => '1011112222',
        ])->assertSessionHasErrors('phone');

        $this->actingAs($super)->post('/dashboard/teachers', [
            'name' => 'معلم جديد', 'gender' => 'male', 'country_id' => $this->egypt->id, 'phone' => '01055556666',
        ]);
        $this->assertSame('1055556666', User::where('name', 'معلم جديد')->firstOrFail()->phone);
    }

    public function test_the_dashboard_login_and_search_accept_both_spellings(): void
    {
        $super = $this->superAdmin();
        $this->post('/dashboard/login', ['phone' => '01000000000', 'password' => 'change-me'])->assertRedirect('/dashboard');
        $this->post('/dashboard/logout');
        $this->post('/dashboard/login', ['phone' => '1000000000', 'password' => 'change-me'])->assertRedirect('/dashboard');

        $t = $this->teacher($this->admin('م'), 'الشيخ الباحث');
        $t->update(['phone' => '01234500000']);
        $this->actingAs($super)->get('/dashboard/teachers?q=01234500000')->assertOk()->assertSee('الشيخ الباحث');
    }

    public function test_the_migration_normalizes_old_phones_and_stops_on_a_duplicate(): void
    {
        $migration = require base_path('database/migrations/2026_12_22_100000_normalize_user_phones.php');

        // rows the old way: written straight to the table, with the zero
        $a = User::factory()->create();
        $b = User::factory()->create();
        DB::table('users')->where('id', $a->id)->update(['phone' => '01500000001', 'whatsapp' => '01500000002']);
        DB::table('users')->where('id', $b->id)->update(['phone' => '1500000003']);

        $migration->up();
        $this->assertSame('1500000001', $a->fresh()->phone);
        $this->assertSame('1500000002', $a->fresh()->whatsapp);
        $this->assertSame('1500000003', $b->fresh()->phone);

        // two live owners that would meet: nothing changes
        DB::table('users')->where('id', $a->id)->update(['phone' => '01500000009']);
        DB::table('users')->where('id', $b->id)->update(['phone' => '1500000009']);
        try {
            $migration->up();
            $this->fail('should stop on a duplicate');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('1500000009', $e->getMessage());
        }
        $this->assertSame('01500000009', DB::table('users')->where('id', $a->id)->value('phone'));

        // a rejected one does not count
        DB::table('users')->where('id', $b->id)->update(['status' => 'rejected']);
        $migration->up();
        $this->assertSame('1500000009', DB::table('users')->where('id', $a->id)->value('phone'));
    }
}
