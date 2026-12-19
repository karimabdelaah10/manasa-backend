<?php

namespace App\Http\Requests\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** a brand-new admin (super admin only) */
class StoreAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageAdmins', User::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')->where('is_active', true)],
            'phone' => ['required', 'string', 'min:7', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'الاسم', 'gender' => 'النوع', 'country_id' => 'الدولة', 'phone' => 'رقم الموبايل', 'email' => 'الإيميل'];
    }
}
