<?php

namespace App\Http\Requests\Api;

use App\Support\CountryPhoneCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The teacher application; sent as multipart because of the recitation and the ijazah file. */
class TeacherApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'phone' => ['required', 'string', 'min:7', 'max:20'],
            'country_code' => ['required', 'string', 'max:6'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')->where('is_active', true)],
            'email' => ['nullable', 'email', 'max:150'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],

            'memorized_juz' => ['required', 'integer', 'between:1,30'],
            'has_ijazah' => ['required', 'boolean'],
            'riwayat' => ['nullable', 'array'],
            'riwayat.*' => ['string', 'max:40'],
            'years_experience' => ['required', 'integer', 'between:0,60'],
            'teaches' => ['required', 'array', 'min:1'],
            'teaches.*' => [Rule::in(['kids', 'adults'])],
            'bio' => ['nullable', 'string', 'max:2000'],

            // { "0": ["m","e"], "5": ["a"] } — day (0 = Sunday) → slots
            'availability' => ['required', 'array', 'min:1'],
            'availability.*' => ['array'],
            'availability.*.*' => [Rule::in(['m', 'n', 'a', 'e', 'l'])],
            'hours_per_week' => ['required', 'integer', 'between:1,60'],

            'recitation' => ['required', 'file', 'max:25600', 'mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,audio/wav,audio/x-wav,audio/ogg,audio/webm,video/webm,audio/aac'],
            'ijazah_file' => ['nullable', 'required_if:has_ijazah,1,true', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],

            'agree' => ['accepted'],
        ];
    }

    /** the phone code must be the chosen country's */
    public function after(): array
    {
        return [fn ($v) => CountryPhoneCode::check($v, 'country_id', 'country_code', $this->input('country_id'), $this->input('country_code'))];
    }

    public function attributes(): array
    {
        return [
            'recitation' => 'تسجيل التلاوة',
            'ijazah_file' => 'ملف الإجازة',
            'phone' => 'رقم الموبايل',
        ];
    }
}
