<?php

namespace Tests\Feature\Api;

use App\Models\Country;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** brief 105: login by country code + number, a number typed with its code, Arabic digits in validation messages */
class Brief105Test extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
    }

    private function loginBody(array $over = []): array
    {
        return array_merge(['role' => 'student', 'phone' => '01011112222', 'password' => 'password'], $over);
    }

    /* ---------- 1. login by country code + number ---------- */

    public function test_login_without_a_country_code_keeps_working(): void
    {
        $this->student()->update(['phone' => '01011112222', 'country_code' => '+966']);

        $this->postJson('/api/v1/auth/login', $this->loginBody())->assertOk();
    }

    public function test_login_with_the_right_country_code_works(): void
    {
        $this->student()->update(['phone' => '01011112222', 'country_code' => '+966']);

        $this->postJson('/api/v1/auth/login', $this->loginBody(['country_code' => '+966']))->assertOk();
    }

    public function test_login_with_another_country_code_is_refused(): void
    {
        $this->student()->update(['phone' => '01011112222', 'country_code' => '+966']);

        $this->postJson('/api/v1/auth/login', $this->loginBody(['country_code' => '+20']))->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_same_number_in_two_countries_are_two_people(): void
    {
        $eg = $this->student('مصري');
        $eg->update(['phone' => '1011112222', 'country_code' => '+20']);
        $sa = $this->student('سعودي');
        $sa->update(['phone' => '1011112222', 'country_code' => '+966']);

        $this->postJson('/api/v1/auth/login', $this->loginBody(['country_code' => '+966']))->assertOk()->assertJsonPath('user.name', 'سعودي');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', $this->loginBody(['country_code' => '+20']))->assertOk()->assertJsonPath('user.name', 'مصري');
    }

    public function test_login_with_a_number_typed_with_its_code(): void
    {
        $this->student()->update(['phone' => '1011112222', 'country_code' => '+20']);

        foreach (['+201011112222', '00201011112222', '201011112222'] as $typed) {
            $this->app['auth']->forgetGuards();
            $this->postJson('/api/v1/auth/login', $this->loginBody(['phone' => $typed, 'country_code' => '+20']))->assertOk();
        }
    }

    public function test_dashboard_login_follows_the_same_rule(): void
    {
        $super = $this->superAdmin();
        $super->update(['phone' => '01055556666', 'country_code' => '+20', 'password' => 'secret123']);

        $this->post('/dashboard/login', ['phone' => '01055556666', 'password' => 'secret123'])->assertRedirect();
        $this->assertAuthenticatedAs($super);
        auth('web')->logout();

        $this->post('/dashboard/login', ['phone' => '01055556666', 'country_code' => '+966', 'password' => 'secret123'])->assertSessionHasErrors('phone');
        $this->assertGuest();

        $this->post('/dashboard/login', ['phone' => '+201055556666', 'country_code' => '+20', 'password' => 'secret123'])->assertRedirect();
        $this->assertAuthenticatedAs($super);
    }

    public function test_the_free_check_uses_country_code_and_number(): void
    {
        $super = $this->superAdmin();
        $this->student()->update(['phone' => '1011112222', 'country_code' => '+20']);
        $saudi = Country::updateOrCreate(['iso2' => 'SA'], [
            'name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia', 'phone_code' => '+966',
            'currency_code' => 'SAR', 'currency_name_ar' => 'ريال سعودي', 'currency_symbol' => 'SR',
            'timezone' => 'Asia/Riyadh', 'is_active' => true, 'sort' => 2,
        ]);

        // same number, another country: free
        $this->actingAs($super)->post('/dashboard/teachers', [
            'name' => 'معلم سعودي', 'gender' => 'male', 'country_id' => $saudi->id, 'phone' => '1011112222',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, User::where('phone', '1011112222')->where('country_code', '+966')->count());

        // same number, same country, typed with its code: taken
        $this->actingAs($super)->post('/dashboard/teachers', [
            'name' => 'معلم مكرر', 'gender' => 'male', 'country_id' => $this->egypt->id, 'phone' => '+201011112222',
        ])->assertSessionHasErrors('phone');
    }

    /* ---------- 2. a number typed with its country code ---------- */

    public function test_normalize_strips_the_chosen_code(): void
    {
        foreach (['+201011112222', '00201011112222', '201011112222', '٠٠٢٠١٠١١١١٢٢٢٢', '+20 101 111 2222', '01011112222', '1011112222'] as $typed) {
            $this->assertSame('1011112222', Phone::normalize($typed, '+20'), $typed);
        }
        $this->assertSame('501234567', Phone::normalize('+966501234567', '+966'));
    }

    public function test_normalize_does_not_guess_a_code(): void
    {
        $this->assertSame('201011112222', Phone::normalize('+201011112222'));
        $this->assertSame('201011112222', Phone::normalize('201011112222', null));
        $this->assertSame('201011112222', Phone::normalize('201011112222', ''));
        // another country's code is not stripped
        $this->assertSame('966501234567', Phone::normalize('966501234567', '+20'));
        // nothing left after the code: kept as typed
        $this->assertSame('20', Phone::normalize('20', '+20'));
    }

    public function test_an_application_typed_with_the_code_is_saved_as_the_national_number(): void
    {
        $this->post('/api/v1/applications/teacher', [
            'name' => 'محمد علي', 'gender' => 'male', 'phone' => '+201011119999', 'country_code' => '+20', 'country_id' => $this->egypt->id,
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'memorized_juz' => 30,
            'has_ijazah' => '0', 'years_experience' => 5, 'teaches' => ['kids'], 'availability' => ['6' => ['e']],
            'hours_per_week' => 12, 'recitation' => UploadedFile::fake()->create('r.webm', 100, 'audio/webm'), 'agree' => '1',
        ], ['Accept' => 'application/json'])->assertSuccessful();

        $this->assertSame('1011119999', User::where('name', 'محمد علي')->value('phone'));
    }

    /* ---------- 3. Arabic digits in validation messages ---------- */

    public function test_lang_messages_show_arabic_indic_digits(): void
    {
        $v = Validator::make(['name' => 'اب'], ['name' => 'min:3']);
        $this->assertTrue($v->fails());
        $this->assertSame('الاسم لازم يكون ٣ حروف على الأقل.', $v->errors()->first('name'));

        $v = Validator::make(['x' => '12345'], ['x' => 'digits:10']);
        $this->assertTrue($v->fails());
        $this->assertStringContainsString('١٠', $v->errors()->first('x'));
        $this->assertDoesNotMatchRegularExpression('/[0-9]/', $v->errors()->first('x'));
    }

    public function test_inline_messages_and_the_input_are_not_touched(): void
    {
        $v = Validator::make(['x' => 'a'], ['x' => 'min:3'], ['x.min' => 'اكتب 3 حروف']);
        $this->assertTrue($v->fails());
        $this->assertSame('اكتب 3 حروف', $v->errors()->first('x'));

        $v = Validator::make(['x' => 'abc123'], ['x' => 'max:3']);
        $this->assertTrue($v->fails());
        $this->assertSame('abc123', $v->getData()['x']);
    }

    public function test_an_api_error_has_arabic_digits_in_the_message_only(): void
    {
        $res = $this->postJson('/api/v1/auth/login', ['role' => 'student', 'phone' => str_repeat('1', 25), 'password' => 'x'])->assertUnprocessable();

        $this->assertStringContainsString('٢٠', $res->json('errors.phone.0'));
        $this->assertDoesNotMatchRegularExpression('/[0-9]/', $res->json('errors.phone.0'));
    }
}
