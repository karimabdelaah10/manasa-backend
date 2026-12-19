<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Country;
use Illuminate\Http\JsonResponse;

class CountryController extends Controller
{
    /** public: fills the country dropdown on the registration forms */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Country::active()->orderBy('sort')->orderBy('name_ar')
                ->get(['id', 'name_ar', 'phone_code', 'currency_code']),
        ]);
    }
}
