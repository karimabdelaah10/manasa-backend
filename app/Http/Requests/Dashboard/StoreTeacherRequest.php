<?php

namespace App\Http\Requests\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('createTeacher', User::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')->where('is_active', true)],
            'phone' => ['required', 'string', 'min:7', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
            // only the super admin picks who is responsible; an admin who creates a teacher becomes responsible himself
            'responsible_admin_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'الاسم', 'gender' => 'النوع', 'country_id' => 'الدولة', 'phone' => 'رقم الموبايل',
            'email' => 'الإيميل', 'hourly_rate' => 'سعر الساعة', 'responsible_admin_id' => 'الأدمن المسؤول',
        ];
    }
}
