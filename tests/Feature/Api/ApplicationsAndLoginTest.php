<?php

namespace Tests\Feature\Api;

use App\Actions\Registration\ReviewApplication;
use App\Enums\RequestStatus;
use App\Models\RegistrationRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicationsAndLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function egyptId(): int
    {
        return \App\Models\Country::where('iso2', 'EG')->firstOrFail()->id;
    }

    private function prefs(): array
    {
        return ['type' => 'group', 'teacher_gender' => 'any', 'days' => [6, 1], 'times' => ['evening']];
    }

    private function familyApplication(array $over = []): array
    {
        return array_replace_recursive([
            'for' => 'both',
            'owner' => [
                'name' => 'أحمد محمود', 'phone' => '٠١٢٣٤٥٦٧٨٩٠', 'country_code' => '+20', 'country_id' => $this->egyptId(),
                'password' => 'secret123', 'password_confirmation' => 'secret123',
            ],
            'self' => ['age_range' => '30-50', 'gender' => 'male', 'memorized_juz' => 3, 'goals' => ['حفظ جديد'], 'preferences' => $this->prefs()],
            'children' => [
                ['name' => 'يوسف', 'age' => 8, 'gender' => 'male', 'memorized_juz' => 1, 'preferences' => $this->prefs()],
                ['name' => 'مريم', 'age' => 6, 'gender' => 'female', 'memorized_juz' => 0, 'preferences' => $this->prefs()],
            ],
            'agree' => true,
        ], $over);
    }

    public function test_a_family_application_creates_pending_accounts_and_a_reference(): void
    {
        $res = $this->postJson('/api/v1/applications/student', $this->familyApplication())
            ->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonCount(2, 'students');

        $this->assertMatchesRegularExpression('/^S-\d{5}$/', $res->json('reference'));

        $owner = User::where('phone', '01234567890')->whereNull('student_number')->firstOrFail();
        $this->assertTrue($owner->hasRole('student') && $owner->hasRole('guardian'));
        $this->assertCount(2, $owner->children);
        $this->assertSame('pending', $owner->status->value);
        $this->assertArrayNotHasKey('password', RegistrationRequest::first()->payload['owner']);
    }

    public function test_the_same_phone_cannot_apply_twice(): void
    {
        $this->postJson('/api/v1/applications/student', $this->familyApplication())->assertCreated();
        $this->postJson('/api/v1/applications/student', $this->familyApplication())
            ->assertUnprocessable()->assertJsonValidationErrors('owner.phone');
    }

    public function test_children_are_required_when_registering_children(): void
    {
        $data = $this->familyApplication(['for' => 'child']);
        unset($data['children']);
        $this->postJson('/api/v1/applications/student', $data)
            ->assertUnprocessable()->assertJsonValidationErrors('children');
    }

    public function test_pending_accounts_cannot_sign_in_and_approved_ones_can(): void
    {
        $numbers = $this->postJson('/api/v1/applications/student', $this->familyApplication())->json('students');

        $login = fn (array $extra = []) => $this->postJson('/api/v1/auth/login', [
            'role' => 'student', 'phone' => '01234567890', 'password' => 'secret123',
        ] + $extra);

        $login()->assertForbidden()->assertJsonPath('code', 'pending_review');

        (new ReviewApplication)(RegistrationRequest::first(), User::role('super_admin')->first(), RequestStatus::Approved);

        // no student number → the account owner (guardian), who sees their children
        $login()->assertOk()->assertJsonPath('user.name', 'أحمد محمود')->assertJsonCount(2, 'user.children');

        // the family phone + a child's number → that child, same password
        $token = $login(['student_number' => $numbers[1]['student_number']])
            ->assertOk()->assertJsonPath('user.name', 'مريم')->json('access_token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.name', null)->assertJsonPath('data.name', 'مريم');
    }

    /* ---------- the student's country is required (096) ---------- */

    public function test_the_student_application_needs_the_owners_country(): void
    {
        $data = $this->familyApplication();
        unset($data['owner']['country_id']);

        $this->postJson('/api/v1/applications/student', $data)
            ->assertUnprocessable()->assertJsonValidationErrors('owner.country_id');
        $this->assertSame(0, User::where('phone', '01234567890')->count());
    }

    public function test_an_inactive_country_is_refused_for_the_student_application(): void
    {
        $inactive = \App\Models\Country::create([
            'name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia', 'iso2' => 'SA', 'phone_code' => '+966',
            'currency_code' => 'SAR', 'currency_name_ar' => 'ريال سعودي', 'currency_symbol' => 'ر.س',
            'timezone' => 'Asia/Riyadh', 'sort' => 2, 'is_active' => false,
        ]);

        $this->postJson('/api/v1/applications/student', $this->familyApplication(['owner' => ['country_id' => $inactive->id, 'country_code' => '+966']]))
            ->assertUnprocessable()->assertJsonValidationErrors('owner.country_id');
    }

    public function test_the_children_take_the_owners_country(): void
    {
        $this->postJson('/api/v1/applications/student', $this->familyApplication())->assertCreated();

        $owner = User::where('phone', '01234567890')->whereNull('student_number')->firstOrFail();
        $this->assertSame($this->egyptId(), $owner->country_id);
        $this->assertCount(2, $owner->children);
        foreach ($owner->children as $kid) {
            $this->assertSame($owner->country_id, $kid->country_id);
        }
    }

    /* ---------- a not-active account is refused on every call (096) ---------- */

    /** a student with a token, the way the login gives it */
    private function activeStudentToken(): array
    {
        $student = User::factory()->create(['phone' => '01011112222', 'country_id' => $this->egyptId()]);
        $student->assignRole('student');

        $token = $this->postJson('/api/v1/auth/login', ['role' => 'student', 'phone' => '01011112222', 'password' => 'password'])
            ->assertOk()->json('access_token');

        return [$student, $token];
    }

    /** the test app lives across requests, so forget the cached guard user: each call re-reads the account */
    private function api(string $method, string $uri, string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($method, $uri);
    }

    public function test_a_suspended_students_old_token_is_refused_and_a_fresh_login_works_after_reactivation(): void
    {
        [$student, $token] = $this->activeStudentToken();
        $admin = User::role('super_admin')->firstOrFail();

        $this->api('GET', '/api/v1/auth/me', $token)->assertOk();

        $this->actingAs($admin)->post("/dashboard/accounts/$student->id/suspend")->assertRedirect();
        $this->assertSame('suspended', $student->fresh()->status->value);

        $this->api('GET', '/api/v1/auth/me', $token)->assertForbidden()->assertJsonPath('code', 'suspended');
        // the first refusal invalidated the token, so it is simply unauthorized from now on
        $this->api('POST', '/api/v1/auth/refresh', $token)->assertUnauthorized();

        // reactivated: the old token was invalidated, it does not come back
        $this->actingAs($admin)->post("/dashboard/accounts/$student->id/reactivate")->assertRedirect();
        $this->api('GET', '/api/v1/auth/me', $token)->assertUnauthorized();

        $fresh = $this->postJson('/api/v1/auth/login', ['role' => 'student', 'phone' => '01011112222', 'password' => 'password'])
            ->assertOk()->json('access_token');
        $this->api('GET', '/api/v1/auth/me', $fresh)->assertOk();
    }

    public function test_a_suspended_user_can_still_log_out_while_the_token_is_valid(): void
    {
        [$student, $token] = $this->activeStudentToken();
        $student->update(['status' => 'suspended']);

        $this->api('POST', '/api/v1/auth/logout', $token)->assertOk();
        $this->api('GET', '/api/v1/auth/me', $token)->assertUnauthorized();
    }

    public function test_a_pending_accounts_token_is_refused_with_pending_review(): void
    {
        $pending = User::factory()->create(['status' => 'pending']);
        $token = auth('api')->login($pending);

        $this->api('GET', '/api/v1/auth/me', $token)->assertForbidden()->assertJsonPath('code', 'pending_review');
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/login', ['role' => 'teacher', 'phone' => '01000000000', 'password' => 'nope'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_a_teacher_application_stores_the_recitation_privately(): void
    {
        Storage::fake('local');

        $res = $this->post('/api/v1/applications/teacher', [
            'name' => 'محمد علي', 'gender' => 'male', 'phone' => '01111111111', 'country_code' => '+20', 'country_id' => $this->egyptId(),
            'password' => 'secret123', 'password_confirmation' => 'secret123',
            'memorized_juz' => 30, 'has_ijazah' => '1', 'riwayat' => ['حفص'], 'years_experience' => 5,
            'teaches' => ['kids', 'adults'], 'availability' => ['6' => ['e'], '1' => ['m', 'e']], 'hours_per_week' => 12,
            'recitation' => UploadedFile::fake()->create('maryam.webm', 800, 'audio/webm'),
            'ijazah_file' => UploadedFile::fake()->create('ijazah.pdf', 300, 'application/pdf'),
            'agree' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertMatchesRegularExpression('/^T-\d{5}$/', $res->json('reference'));
        $request = RegistrationRequest::where('reference', $res->json('reference'))->firstOrFail();
        $this->assertCount(2, $request->files);
        foreach ($request->files as $file) {
            Storage::disk('local')->assertExists($file->path);
        }
        $this->assertTrue($request->user->hasRole('teacher'));
    }

    public function test_an_ijazah_file_is_required_when_the_teacher_says_they_have_one(): void
    {
        Storage::fake('local');
        $this->post('/api/v1/applications/teacher', [
            'name' => 'محمد علي', 'gender' => 'male', 'phone' => '01111111112', 'country_code' => '+20', 'country_id' => $this->egyptId(),
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'memorized_juz' => 30,
            'has_ijazah' => '1', 'years_experience' => 5, 'teaches' => ['kids'], 'availability' => ['6' => ['e']],
            'hours_per_week' => 12, 'recitation' => UploadedFile::fake()->create('r.webm', 100, 'audio/webm'), 'agree' => '1',
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('ijazah_file');
    }
}
