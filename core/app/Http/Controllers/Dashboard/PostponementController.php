<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Halaqas\DecidePostponement;
use App\Http\Controllers\Controller;
use App\Models\PostponementRequest;
use App\Support\Zone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class PostponementController extends Controller
{
    /** the admin decides (any time, also when the halaqa already started) */
    public function decide(Request $request, PostponementRequest $postponement, DecidePostponement $decide): RedirectResponse
    {
        Gate::authorize('manage', $postponement->halaqa);
        $data = $request->validate([
            'decision' => ['required', 'in:accept,reject'],
            'new_scheduled_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ], [], ['decision' => 'القرار', 'new_scheduled_at' => 'الموعد الجديد']);

        // the new date is typed in the admin's own zone
        $date = ($data['new_scheduled_at'] ?? null) ? Carbon::parse($data['new_scheduled_at'], Zone::of($request->user()))->utc() : null;

        $decide($postponement, $request->user(), $data['decision'] === 'accept', $date);

        return back()->with('status', $data['decision'] === 'accept' ? 'اتقبل طلب التأجيل.' : 'اترفض طلب التأجيل.');
    }
}
