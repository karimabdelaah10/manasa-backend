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
            // the rate keeps its number in the new currency (no conversion): the admin must confirm it
            // ("accepted" is an implicit rule — it fails on a missing field — so it is only added when needed)
            'confirm_currency_change' => $this->changesCurrencyOfARate() ? ['required', 'accepted'] : ['nullable'],
        ];
    }

    /** the country changes to another one while a rate exists (the submitted one, or the stored one when the field is not sent) */
    private function changesCurrencyOfARate(): bool
    {
        $teacher = $this->route('teacher');
        // no stored country = no old currency, so nothing changes currency
        if (! $teacher->country_id || ! $this->has('country_id') || (int) $this->input('country_id') === (int) $teacher->country_id) {
            return false;
        }
        $rate = $this->has('hourly_rate') ? $this->input('hourly_rate') : $teacher->hourly_rate;

        return $rate !== null && $rate !== '';
    }

    public function messages(): array
    {
        return [
            'confirm_currency_change.required' => 'أكّد إنك فاهم إن السعر مش هيتحوّل للعملة الجديدة.',
            'confirm_currency_change.accepted' => 'أكّد إنك فاهم إن السعر مش هيتحوّل للعملة الجديدة.',
            'country_id.required' => 'لازم تحدد دولة المعلم.',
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
        return ['country_id' => 'الدولة', 'hourly_rate' => 'سعر الساعة', 'confirm_currency_change' => 'تأكيد تغيير العملة'];
    }
}
