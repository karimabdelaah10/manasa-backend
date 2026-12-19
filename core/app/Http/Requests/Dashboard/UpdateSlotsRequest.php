<?php

namespace App\Http\Requests\Dashboard;

use App\Support\Slots;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSlotsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('council'));
    }

    public function rules(): array
    {
        return Slots::rules();
    }

    public function attributes(): array
    {
        return ['slots' => 'المواعيد'] + Slots::attributes();
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isEmpty() && Slots::normalize($this->input('slots')) === null) {
                $v->errors()->add('slots', 'في موعدين في نفس اليوم والساعة.');
            }
        }];
    }

    public function slots(): array
    {
        return Slots::normalize($this->input('slots'));
    }
}
