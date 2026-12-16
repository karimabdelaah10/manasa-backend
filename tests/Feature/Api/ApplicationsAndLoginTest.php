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
                'name' => 'أحمد محمود', 'phone' => '٠١٢٣٤٥٦٧٨٩٠', 'country_code' => '+20',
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
