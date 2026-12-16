<?php

namespace App\Http\Requests\Api;

use App\Support\HalaqaReport;
use Illuminate\Foundation\Http\FormRequest;

/** the teacher's report: held or not, and per student the attendance + what was recited */
class ReportHalaqaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;      // the role is checked by the route, ownership by the controller (404 for anyone else's halaqa)
    }

    public function rules(): array
    {
        return HalaqaReport::rules();
    }

    public function attributes(): array
    {
        return HalaqaReport::attributes();
    }
}
