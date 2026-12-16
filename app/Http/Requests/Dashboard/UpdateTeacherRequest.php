<?php

namespace App\Http\Requests\Dashboard;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The teacher's country (country_id) or hourly rate (hourly_rate): the super admin or the
 * responsible admin. The route's {teacher} is already limited to the teachers the user can see.
 */
class UpdateTeacherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('updateTeacher', $this->route('teacher'));
    }

    public function rules(): array
    {
        return [
            'country_id' => ['sometimes', 'required', 'integer', Rule::exists('countries', 'id')->where('is_active', true)],
            'hourly_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999.99'],
        ];
    }

    /** the rate is in the currency of the teacher's country, so a teacher with no country cannot get one */
    public function after(): array
    {
        return [function (Validator $v) {
            $teacher = $this->route('teacher');
            $rate = $this->input('hourly_rate');
            $country = $this->input('country_id', $teacher->country_id);
            if ($this->has('hourly_rate') && $rate !== null && $rate !== '' && ! $country) {
                $v->errors()->add('hourly_rate', 'اختار دولة المعلم الأول، علشان سعر الساعة بيتحسب بعملة دولته.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['country_id' => 'الدولة', 'hourly_rate' => 'سعر الساعة'];
    }
}
