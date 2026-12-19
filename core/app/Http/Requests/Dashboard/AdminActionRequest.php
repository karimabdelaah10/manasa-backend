<?php

namespace App\Http\Requests\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The super admin's actions on admins: promote a user (phone), assign teachers (teachers[]),
 * replace a leaving admin (replacement_id). Which fields apply depends on the route.
 */
class AdminActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageAdmins', User::class);
    }

    public function rules(): array
    {
        return match ($this->route()->getName()) {
            'dashboard.admins.promote' => [
                'phone' => ['required', 'string', 'min:7', 'max:20'],
                'country_code' => ['nullable', 'string', 'max:6'],   // optional: without it the phone alone is matched
            ],
            'dashboard.admins.assign' => [
                'teachers' => ['required', 'array', 'min:1'],
                'teachers.*' => ['integer', 'exists:users,id'],
            ],
            'dashboard.admins.replace' => ['replacement_id' => ['required', 'integer', 'exists:users,id']],
            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'teachers.required' => 'اختار معلم واحد على الأقل.',
            'replacement_id.required' => 'اختار الأدمن البديل.',
            'phone.required' => 'اكتب رقم موبايل المستخدم.',
        ];
    }
}
