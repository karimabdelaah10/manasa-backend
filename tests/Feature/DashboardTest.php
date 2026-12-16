<?php

namespace Tests\Feature;

use App\Models\RegistrationRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function apply(): RegistrationRequest
    {
        $this->postJson('/api/v1/applications/student', [
            'for' => 'child',
            'owner' => ['name' => 'سارة', 'phone' => '01222222222', 'country_code' => '+20', 'country_id' => \App\Models\Country::where('iso2', 'EG')->value('id'), 'password' => 'secret123', 'password_confirmation' => 'secret123'],
            'children' => [['name' => 'عمر', 'age' => 9, 'gender' => 'male', 'memorized_juz' => 2,
                'preferences' => ['type' => 'individual', 'teacher_gender' => 'male', 'days' => [0], 'times' => ['noon']]]],
            'agree' => true,
        ])->assertCreated();

        return RegistrationRequest::firstOrFail();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/dashboard/login');
    }

    public function test_the_super_admin_signs_in_with_phone_and_password(): void
    {
        $this->post('/dashboard/login', ['phone' => '01000000000', 'password' => 'change-me'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertSee('طلبات طلاب مستنية');
    }

    public function test_students_cannot_get_into_the_dashboard(): void
    {
        $student = User::factory()->create(['password' => 'secret123']);
        $student->assignRole('student');
        $this->post('/dashboard/login', ['phone' => $student->phone, 'password' => 'secret123'])->assertSessionHasErrors('phone');
        $this->actingAs($student)->get('/dashboard')->assertRedirect('/dashboard/login');
    }

    public function test_an_admin_approves_an_application_and_the_family_becomes_active(): void
    {
        $r = $this->apply();
        $admin = User::role('super_admin')->first();

        $this->actingAs($admin)->get('/dashboard/applications')->assertOk()->assertSee($r->reference);
        $this->actingAs($admin)->get("/dashboard/applications/{$r->id}")->assertOk()->assertSee('عمر');

        $this->actingAs($admin)->post("/dashboard/applications/{$r->id}/review", ['decision' => 'approved'])
            ->assertRedirect("/dashboard/applications/{$r->id}");

        $this->assertSame('approved', $r->fresh()->status->value);
        $this->assertSame(0, User::where('phone', '01222222222')->where('status', '!=', 'active')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'application.approved', 'actor_id' => $admin->id]);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $r = $this->apply();
        $this->actingAs(User::role('super_admin')->first())
            ->post("/dashboard/applications/{$r->id}/review", ['decision' => 'rejected'])
            ->assertSessionHasErrors('note');
        $this->assertSame('pending', $r->fresh()->status->value);
    }
}
