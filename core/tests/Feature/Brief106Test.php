<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** brief 106: country code on the dashboard login and "promote to admin", length guard when stripping a typed code */
class Brief106Test extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
    }

    private function saudi(?int $length = null): Country
    {
        return Country::create([
            'name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia', 'iso2' => 'SA', 'phone_code' => '+966', 'phone_length' => $length,
            'currency_code' => 'SAR', 'currency_name_ar' => 'ريال', 'currency_symbol' => 'ر.س', 'timezone' => 'Asia/Riyadh', 'is_active' => true, 'sort' => 2,
        ]);
    }

    /* ---------- length guard ---------- */

    public function test_egypt_has_a_national_length_of_ten(): void
    {
        $this->assertSame(10, $this->egypt->phone_length);
    }

    public function test_a_national_number_that_starts_like_the_code_is_not_stripped(): void
    {
        $this->assertSame('2012345678', Phone::normalize('2012345678', '+20'));
        $this->assertSame('2012345678', Phone::normalize('02012345678', '+20'));
    }

    public function test_the_code_is_stripped_when_the_rest_is_a_full_national_number(): void
    {
        foreach (['201011112222', '+201011112222', '00201011112222', '2001011112222'] as $typed) {
            $this->assertSame('1011112222', Phone::normalize($typed, '+20'), $typed);
        }
    }

    public function test_without_a_length_the_code_is_stripped_as_before(): void
    {
        $this->saudi(null);
        $this->assertSame('501234567', Phone::normalize('966501234567', '+966'));
        $this->assertSame('12345', Phone::normalize('96612345', '+966'));
    }

    public function test_a_length_set_on_another_country_is_used(): void
    {
        $this->saudi(9);
        $this->assertSame('501234567', Phone::normalize('966501234567', '+966'));
        $this->assertSame('966123', Phone::normalize('966123', '+966'));
    }

    public function test_the_super_admin_edits_the_length_on_the_country_form(): void
    {
        $sa = $this->superAdmin();
        $sa->update(['phone' => '1000000000']);
        $payload = [
            'name_ar' => 'مصر', 'name_en' => 'Egypt', 'iso2' => 'EG', 'phone_code' => '+20', 'phone_length' => '11',
            'currency_code' => 'EGP', 'currency_name_ar' => 'جنيه مصري', 'currency_symbol' => 'ج.م', 'timezone' => 'Africa/Cairo', 'is_active' => '1', 'sort' => 1,
        ];
        $this->actingAs($sa)->put("/dashboard/countries/{$this->egypt->id}", $payload)->assertRedirect('/dashboard/countries');
        $this->assertSame(11, $this->egypt->fresh()->phone_length);

        $this->actingAs($sa)->put("/dashboard/countries/{$this->egypt->id}", ['phone_length' => ''] + $payload)->assertRedirect('/dashboard/countries');
        $this->assertNull($this->egypt->fresh()->phone_length);

        $this->actingAs($sa)->put("/dashboard/countries/{$this->egypt->id}", ['phone_length' => 'abc'] + $payload)->assertSessionHasErrors('phone_length');
        $this->actingAs($sa)->get("/dashboard/countries/{$this->egypt->id}/edit")->assertOk()->assertSee('name="phone_length"', false);
    }

    /* ---------- dashboard login ---------- */

    public function test_the_login_page_has_the_country_select_with_egypt_selected(): void
    {
        $this->saudi();

        $html = $this->get('/dashboard/login')->assertOk()->getContent();
        $this->assertStringContainsString('name="country_code"', $html);
        $this->assertMatchesRegularExpression('/<option value="\+20" selected>/', $html);
        $this->assertStringContainsString('<option value="+966"', $html);
    }

    public function test_the_dashboard_login_uses_the_country_code(): void
    {
        $admin = $this->admin();
        $admin->update(['phone' => '1011112222', 'country_code' => '+966', 'password' => 'secret123']);

        $this->post('/dashboard/login', ['phone' => '01011112222', 'country_code' => '+20', 'password' => 'secret123'])->assertSessionHasErrors('phone');
        $this->post('/dashboard/login', ['phone' => '01011112222', 'country_code' => '+966', 'password' => 'secret123'])->assertRedirect();
    }

    /* ---------- promote to admin ---------- */

    public function test_the_promote_form_has_the_country_select(): void
    {
        $this->actingAs($this->superAdmin())->get('/dashboard/admins')->assertOk()
            ->assertSee('name="country_code"', false);
    }

    public function test_promote_finds_the_user_by_country_code_and_number(): void
    {
        $sa = $this->superAdmin();
        $eg = $this->teacher(null, 'مصري');
        $eg->update(['phone' => '1011112222', 'country_code' => '+20']);
        $sd = $this->teacher(null, 'سعودي');
        $sd->update(['phone' => '1011112222', 'country_code' => '+966']);

        $this->actingAs($sa)->post('/dashboard/admins/promote', ['phone' => '01011112222', 'country_code' => '+966'])->assertRedirect("/dashboard/admins/{$sd->id}");
        $this->assertTrue($sd->fresh()->hasRole('admin'));
        $this->assertFalse($eg->fresh()->hasRole('admin'));

        $this->actingAs($sa)->post('/dashboard/admins/promote', ['phone' => '01011112222', 'country_code' => '+971'])->assertSessionHasErrors('phone');
    }
}
