<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** brief 108: a user changes his own password (API + dashboard) */
class Brief108Test extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
    }

    /** the app is reused between calls in a test: drop the cached guard user and the token JWTAuth remembers */
    private function resetAuth(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->make('tymon.jwt')->unsetToken();   // the JWT object the api guard holds (not tymon.jwt.auth)
    }

    private function tokenFor(User $user): string
    {
        $token = auth('api')->login($user);
        $this->resetAuth();

        return $token;
    }

    private function change(string $token, array $over = [])
    {
        $this->resetAuth();

        return $this->withToken($token)->postJson('/api/v1/auth/password', $over + [
            'current_password' => 'password', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
        ]);
    }

    private function me(string $token)
    {
        $this->resetAuth();

        return $this->withToken($token)->getJson('/api/v1/auth/me');
    }

    public function test_a_teacher_changes_the_password_and_keeps_working(): void
    {
        $teacher = $this->teacher();
        $old = $this->tokenFor($teacher);

        $this->travel(5)->seconds();
        $res = $this->change($old)->assertOk()->assertJsonPath('accounts_changed', 1)->assertJsonStructure(['access_token', 'token_type', 'expires_in']);

        $this->assertTrue(Hash::check('new-secret-1', $teacher->fresh()->password));
        $this->me($res->json('access_token'))->assertOk();
        $this->me($old)->assertUnauthorized();   // the token that made the call is retired
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $teacher->id, 'action' => 'account.password_changed']);
        $this->assertSame(1, AuditLog::where('action', 'account.password_changed')->first()->after['accounts']);
    }

    public function test_a_wrong_current_password_is_a_422_on_current_password(): void
    {
        $teacher = $this->teacher();

        $this->change($this->tokenFor($teacher), ['current_password' => 'nope-nope'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('password', $teacher->fresh()->password));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'account.password_changed']);
    }

    public function test_the_new_password_needs_8_chars_and_a_matching_confirmation(): void
    {
        $token = $this->tokenFor($this->teacher());

        $this->change($token, ['password' => 'short', 'password_confirmation' => 'short'])->assertJsonValidationErrors('password');
        $this->change($token, ['password_confirmation' => 'different-1'])->assertJsonValidationErrors('password');
    }

    public function test_a_child_changes_the_password_for_the_whole_family_and_other_tokens_die(): void
    {
        [$guardian, $kids] = $this->guardianWithChildren(2);
        $other = $this->student('غريب');   // not in the family: untouched
        $guardianToken = $this->tokenFor($guardian);
        $kidToken = $this->tokenFor($kids[0]);
        $siblingToken = $this->tokenFor($kids[1]);
        $strangerToken = $this->tokenFor($other);

        $this->travel(5)->seconds();
        $res = $this->change($kidToken)->assertOk()->assertJsonPath('accounts_changed', 3);

        foreach ([$guardian, $kids[0], $kids[1]] as $member) {
            $this->assertTrue(Hash::check('new-secret-1', $member->fresh()->password));
        }
        $this->assertTrue(Hash::check('password', $other->fresh()->password));

        $this->me($guardianToken)->assertUnauthorized();
        $this->me($siblingToken)->assertUnauthorized();
        $this->me($strangerToken)->assertOk();
        $this->me($res->json('access_token'))->assertOk();
        $this->assertSame(3, AuditLog::where('action', 'account.password_changed')->firstOrFail()->after['accounts']);
    }

    public function test_a_guardian_changes_the_password_for_the_children_too(): void
    {
        [$guardian, $kids] = $this->guardianWithChildren(1);
        $kidToken = $this->tokenFor($kids[0]);

        $this->travel(5)->seconds();
        $this->change($this->tokenFor($guardian))->assertOk()->assertJsonPath('accounts_changed', 2);

        $this->assertTrue(Hash::check('new-secret-1', $kids[0]->fresh()->password));
        $this->me($kidToken)->assertUnauthorized();
    }

    public function test_an_old_token_cannot_be_refreshed_after_the_change(): void
    {
        [$guardian, $kids] = $this->guardianWithChildren(1);
        $kidToken = $this->tokenFor($kids[0]);

        $this->travel(5)->seconds();
        $this->change($this->tokenFor($guardian))->assertOk();

        $this->resetAuth();
        $this->withToken($kidToken)->postJson('/api/v1/auth/refresh')->assertUnauthorized();
    }

    public function test_the_password_endpoint_is_throttled_to_5_a_minute(): void
    {
        $token = $this->tokenFor($this->teacher());

        for ($i = 0; $i < 5; $i++) {
            $this->change($token, ['current_password' => 'wrong-one'])->assertUnprocessable();
        }
        $this->change($token, ['current_password' => 'wrong-one'])->assertStatus(429);
    }

    public function test_it_needs_a_token(): void
    {
        $this->postJson('/api/v1/auth/password', [])->assertUnauthorized();
    }

    /* ---- dashboard ---- */

    public function test_the_admin_page_shows_and_is_linked_from_the_layout(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/dashboard/password')->assertOk()->assertSee('تغيير كلمة السر')->assertSee('current_password');
        $this->actingAs($admin)->get('/dashboard')->assertSee(route('dashboard.password.edit'), false);
    }

    public function test_the_admin_changes_the_password(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/dashboard/password', [
            'current_password' => 'password', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
        ])->assertRedirect(route('dashboard.password.edit'))->assertSessionHas('status');

        $this->assertTrue(Hash::check('new-secret-1', $admin->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'account.password_changed']);
        $this->assertAuthenticatedAs($admin);   // this session stays
    }

    public function test_another_dashboard_session_of_the_admin_is_closed_after_the_change(): void
    {
        $admin = $this->admin();
        $oldHash = Auth::guard('web')->hashPasswordForCookie($admin->password);   // what the other browser's session holds

        $this->actingAs($admin)->put('/dashboard/password', [
            'current_password' => 'password', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
        ])->assertSessionHasNoErrors();

        // the browser that changed it stays in
        $this->get('/dashboard')->assertOk();

        // the other browser carries the old hash and is sent to the login
        $this->flushSession();
        $this->actingAs($admin->fresh())->withSession(['password_hash_web' => $oldHash])->get('/dashboard')->assertRedirect(route('dashboard.login'));
    }

    public function test_the_admin_with_a_wrong_current_password_gets_an_error(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/dashboard/password', [
            'current_password' => 'nope-nope', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $admin->fresh()->password));
    }
}
