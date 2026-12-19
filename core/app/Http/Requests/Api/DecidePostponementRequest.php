<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class DecidePostponementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** `new_scheduled_at`: ISO-8601 (with an offset or Z). Without an offset it is read in the teacher's own zone. */
    public function rules(): array
    {
        return ['new_scheduled_at' => ['nullable', 'date']];
    }

    public function attributes(): array
    {
        return ['new_scheduled_at' => 'الموعد الجديد'];
    }
}
