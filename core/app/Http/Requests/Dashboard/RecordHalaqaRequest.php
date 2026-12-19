<?php

namespace App\Http\Requests\Dashboard;

use App\Support\HalaqaReport;
use Illuminate\Foundation\Http\FormRequest;

/** the admin's form to record / edit a halaqa report */
class RecordHalaqaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('halaqa'));
    }

    public function rules(): array
    {
        return HalaqaReport::rules() + ['approve' => ['nullable', 'boolean']];
    }

    public function attributes(): array
    {
        return HalaqaReport::attributes();
    }
}
