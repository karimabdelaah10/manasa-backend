<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    /** my open alerts (not read, not resolved) */
    public function index(Request $request)
    {
        $alerts = Alert::openFor($request->user('api'))->latest('id')->paginate(50);

        return AlertResource::collection($alerts)->additional(['unread' => $alerts->total()]);
    }

    public function read(Request $request, int $alertId): JsonResponse
    {
        Alert::where('user_id', $request->user('api')->id)->findOrFail($alertId)->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
