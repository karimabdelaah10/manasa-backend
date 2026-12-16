<?php

namespace App\Http\Requests\Api;

use App\Support\CountryPhoneCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The student / guardian application.
 * for: self (the account owner studies), child (the owner registers children), both.
 */
class StudentApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $for = $this->input('for');
        $prefs = fn (string $p) => [
            "$p.type" => ['required', Rule::in(['individual', 'group', 'any'])],
            "$p.teacher_gender" => ['required', Rule::in(['male', 'female', 'any'])],
            "$p.days" => ['required', 'array', 'min:1'],
            "$p.days.*" => ['integer', 'between:0,6'],          // 0 = Sunday … 6 = Saturday
            "$p.times" => ['required', 'array', 'min:1'],
            "$p.times.*" => [Rule::in(['morning', 'noon', 'afternoon', 'evening', 'night'])],
        ];

        $rules = [
            'for' => ['required', Rule::in(['self', 'child', 'both'])],

            'owner.name' => ['required', 'string', 'min:3', 'max:120'],
            'owner.phone' => ['required', 'string', 'min:7', 'max:20'],
            'owner.country_code' => ['required', 'string', 'max:6'],
            'owner.whatsapp' => ['nullable', 'string', 'max:20'],
            'owner.country_id' => ['nullable', 'integer', Rule::exists('countries', 'id')->where('is_active', true)],
            'owner.email' => ['nullable', 'email', 'max:150'],
            'owner.password' => ['required', 'string', 'min:8', 'confirmed'],

            'agree' => ['accepted'],
        ];

        if (in_array($for, ['self', 'both'], true)) {
            $rules += [
                'self.age_range' => ['required', Rule::in(['u18', '18-30', '30-50', '50+'])],
                'self.gender' => ['required', Rule::in(['male', 'female'])],
                'self.memorized_juz' => ['required', 'integer', 'between:0,30'],
                'self.goals' => ['nullable', 'array'],
                'self.goals.*' => ['string', 'max:40'],
            ] + $prefs('self.preferences');
        }

        if (in_array($for, ['child', 'both'], true)) {
            $rules += [
                'children' => ['required', 'array', 'min:1', 'max:8'],
                'children.*.name' => ['required', 'string', 'min:2', 'max:120'],
                'children.*.age' => ['required', 'integer', 'between:4,17'],
                'children.*.gender' => ['required', Rule::in(['male', 'female'])],
                'children.*.memorized_juz' => ['required', 'integer', 'between:0,30'],
            ] + $prefs('children.*.preferences');
        }

        return $rules;
    }

    /** the phone code must be the chosen country's */
    public function after(): array
    {
        return [fn ($v) => CountryPhoneCode::check($v, 'owner.country_id', 'owner.country_code', $this->input('owner.country_id'), $this->input('owner.country_code'))];
    }

    public function attributes(): array
    {
        return [
            'owner.name' => 'الاسم',
            'owner.phone' => 'رقم الموبايل',
            'owner.password' => 'كلمة المرور',
            'children' => 'الأطفال',
            'children.*.name' => 'اسم الطفل',
        ];
    }
}
