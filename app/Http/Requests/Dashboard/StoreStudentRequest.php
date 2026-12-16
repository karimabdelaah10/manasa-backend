<?php

namespace App\Http\Requests\Dashboard;

use App\Http\Requests\Api\StudentApplicationRequest;
use App\Models\Country;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * The site's student application, filled in by an admin: same fields and rules, except that
 * there is no password (the system generates one) and no agreement tick, and the country is required
 * (it gives the phone code).
 */
class StoreStudentRequest extends StudentApplicationRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('createStudent', User::class);
    }

    protected function prepareForValidation(): void
    {
        $owner = (array) $this->input('owner', []);
        $country = Country::find($owner['country_id'] ?? null);
        if ($country) {
            $owner['country_code'] = $country->phone_code;
            $this->merge(['owner' => $owner]);
        }
    }

    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['owner.password'], $rules['agree']);
        $rules['owner.country_id'] = ['required', 'integer', Rule::exists('countries', 'id')->where('is_active', true)];

        return $rules;
    }

    public function attributes(): array
    {
        return parent::attributes() + ['owner.country_id' => 'الدولة'];
    }
}
