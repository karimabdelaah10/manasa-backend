<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\User;
use Database\Seeders\CountriesSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CountriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function superAdmin(): User
    {
        return User::role('super_admin')->firstOrFail();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia', 'iso2' => 'SA', 'phone_code' => '+966',
            'currency_code' => 'SAR', 'currency_name_ar' => 'ريال سعودي', 'currency_symbol' => 'ر.س',
            'timezone' => 'Asia/Riyadh', 'sort' => 2, 'is_active' => '1',
        ], $over);
    }

    public function test_the_super_admin_creates_edits_and_deactivates_a_country(): void
    {
        $sa = $this->superAdmin();

        $this->actingAs($sa)->post('/dashboard/countries', $this->payload())->assertRedirect('/dashboard/countries');
        $country = Country::where('iso2', 'SA')->firstOrFail();
        $this->assertTrue($country->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'country.created', 'actor_id' => $sa->id, 'subject_id' => $country->id]);

        $this->actingAs($sa)->get('/dashboard/countries')->assertOk()->assertSee('السعودية')->assertSee('+966');
        $this->actingAs($sa)->get("/dashboard/countries/{$country->id}/edit")->assertOk();

        $this->actingAs($sa)->put("/dashboard/countries/{$country->id}", $this->payload(['currency_symbol' => 'SR', 'is_active' => '1']))
            ->assertRedirect('/dashboard/countries');
        $this->assertSame('SR', $country->fresh()->currency_symbol);
        $this->assertDatabaseHas('audit_logs', ['action' => 'country.updated', 'subject_id' => $country->id]);

        $this->actingAs($sa)->post("/dashboard/countries/{$country->id}/deactivate")->assertRedirect('/dashboard/countries');
        $this->assertFalse($country->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'country.deactivated', 'subject_id' => $country->id]);

        $this->actingAs($sa)->post("/dashboard/countries/{$country->id}/activate");
        $this->assertTrue($country->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'country.activated', 'subject_id' => $country->id]);
    }

    public function test_unchecking_active_on_a_country_with_users_goes_to_the_warning_with_the_count(): void
    {
        $egypt = Country::where('iso2', 'EG')->firstOrFail();
        User::factory()->count(3)->create(['country_id' => $egypt->id]);

        $this->actingAs($this->superAdmin())
            ->put("/dashboard/countries/{$egypt->id}", $this->payload(['iso2' => 'EG', 'is_active' => null]))
            ->assertRedirect("/dashboard/countries/{$egypt->id}/deactivate");
        $this->assertTrue($egypt->fresh()->is_active, 'still active until confirmed');

        $this->actingAs($this->superAdmin())->get("/dashboard/countries/{$egypt->id}/deactivate")
            ->assertOk()->assertSee('<b class="num">3</b> مستخدم', false);
    }

    public function test_admins_get_403_and_do_not_see_the_nav_item(): void
    {
        $admin = $this->admin();
        $egypt = Country::where('iso2', 'EG')->firstOrFail();

        $this->actingAs($admin)->get('/dashboard/countries')->assertForbidden();
        $this->actingAs($admin)->get('/dashboard/countries/create')->assertForbidden();
        $this->actingAs($admin)->post('/dashboard/countries', $this->payload())->assertForbidden();
        $this->actingAs($admin)->put("/dashboard/countries/{$egypt->id}", $this->payload())->assertForbidden();
        $this->actingAs($admin)->post("/dashboard/countries/{$egypt->id}/deactivate")->assertForbidden();
        $this->assertDatabaseMissing('countries', ['iso2' => 'SA']);

        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertDontSee('/dashboard/countries');
        $this->actingAs($this->superAdmin())->get('/dashboard')->assertOk()->assertSee('/dashboard/countries');
    }

    public function test_guests_are_redirected(): void
    {
        $this->get('/dashboard/countries')->assertRedirect('/dashboard/login');
    }

    public function test_a_bad_timezone_or_currency_code_is_rejected(): void
    {
        $sa = $this->superAdmin();

        $this->actingAs($sa)->post('/dashboard/countries', $this->payload(['timezone' => 'Mars/Olympus']))->assertSessionHasErrors('timezone');
        $this->actingAs($sa)->post('/dashboard/countries', $this->payload(['currency_code' => 'sar']))->assertSessionHasErrors('currency_code');
        $this->actingAs($sa)->post('/dashboard/countries', $this->payload(['currency_code' => 'SARR']))->assertSessionHasErrors('currency_code');
        $this->actingAs($sa)->post('/dashboard/countries', $this->payload(['iso2' => 'EG']))->assertSessionHasErrors('iso2');
        $this->assertDatabaseMissing('countries', ['iso2' => 'SA']);
    }

    public function test_the_seeder_is_idempotent(): void
    {
        $this->seed(CountriesSeeder::class);
        $this->seed(CountriesSeeder::class);

        $this->assertSame(1, Country::where('iso2', 'EG')->count());
        $this->assertSame(1, Country::count());
    }

    public function test_money_is_formatted_in_the_country_currency(): void
    {
        $egypt = Country::where('iso2', 'EG')->firstOrFail();
        $this->assertSame('150 ج.م', $egypt->money(150));
        $this->assertSame('12.50 ج.م', $egypt->money('12.50'));

        $teacher = User::factory()->create(['country_id' => $egypt->id, 'hourly_rate' => '150.00']);
        $this->assertSame('150 ج.م', $teacher->formattedRate());
    }

    public function test_the_public_endpoint_lists_only_active_countries(): void
    {
        Country::create($this->payload(['is_active' => false]));

        $res = $this->getJson('/api/v1/countries')->assertOk();
        $res->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.phone_code', '+20')
            ->assertJsonPath('data.0.currency_code', 'EGP')
            ->assertJsonStructure(['data' => [['id', 'name_ar', 'phone_code', 'currency_code']]]);
    }

    private function teacherBody(array $over = []): array
    {
        return array_merge([
            'name' => 'محمد علي', 'gender' => 'male', 'phone' => '01111111119', 'country_code' => '+20',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
            'memorized_juz' => 30, 'has_ijazah' => '0', 'years_experience' => 5, 'teaches' => ['kids'],
            'availability' => ['0' => ['m']], 'hours_per_week' => 10,
            'recitation' => \Illuminate\Http\UploadedFile::fake()->create('r.mp3', 100, 'audio/mpeg'),
            'agree' => '1',
        ], $over);
    }

    private function studentBody(array $owner = []): array
    {
        return [
            'for' => 'child',
            'owner' => array_merge(['name' => 'سارة', 'phone' => '01222222229', 'country_code' => '+20', 'password' => 'secret123', 'password_confirmation' => 'secret123'], $owner),
            'children' => [['name' => 'عمر', 'age' => 9, 'gender' => 'male', 'memorized_juz' => 2,
                'preferences' => ['type' => 'individual', 'teacher_gender' => 'male', 'days' => [0], 'times' => ['noon']]]],
            'agree' => true,
        ];
    }

    public function test_the_student_application_takes_country_id(): void
    {
        $egypt = Country::where('iso2', 'EG')->firstOrFail();

        $this->postJson('/api/v1/applications/student', $this->studentBody(['country_id' => $egypt->id]))->assertCreated();
        $this->assertSame($egypt->id, User::where('phone', '01222222229')->whereNull('student_number')->firstOrFail()->country_id);
    }

    public function test_the_student_application_refuses_unknown_inactive_or_mismatched_countries(): void
    {
        $inactive = Country::create($this->payload(['is_active' => false]));

        $this->postJson('/api/v1/applications/student', $this->studentBody(['country_id' => 9999]))->assertJsonValidationErrors('owner.country_id');
        $this->postJson('/api/v1/applications/student', $this->studentBody(['country_id' => $inactive->id, 'country_code' => '+966']))->assertJsonValidationErrors('owner.country_id');

        $egypt = Country::where('iso2', 'EG')->firstOrFail();
        $this->postJson('/api/v1/applications/student', $this->studentBody(['country_id' => $egypt->id, 'country_code' => '+966']))->assertJsonValidationErrors('owner.country_code');
        $this->assertSame(0, User::where('phone', '01222222229')->count());
    }

    public function test_the_teacher_application_needs_a_country(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $this->post('/api/v1/applications/teacher', $this->teacherBody(), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('country_id');
        $this->assertSame(0, User::where('phone', '01111111119')->count());
    }

    public function test_the_teacher_application_takes_country_id_and_refuses_bad_ones(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $egypt = Country::where('iso2', 'EG')->firstOrFail();
        $inactive = Country::create($this->payload(['is_active' => false]));

        $this->post('/api/v1/applications/teacher', $this->teacherBody(['country_id' => $inactive->id]), ['Accept' => 'application/json'])->assertJsonValidationErrors('country_id');
        $this->post('/api/v1/applications/teacher', $this->teacherBody(['country_id' => 9999]), ['Accept' => 'application/json'])->assertJsonValidationErrors('country_id');
        $this->post('/api/v1/applications/teacher', $this->teacherBody(['country_id' => $egypt->id, 'country_code' => '+966']), ['Accept' => 'application/json'])->assertJsonValidationErrors('country_code');

        $this->post('/api/v1/applications/teacher', $this->teacherBody(['country_id' => $egypt->id]), ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame($egypt->id, User::where('phone', '01111111119')->firstOrFail()->country_id);
    }
}
