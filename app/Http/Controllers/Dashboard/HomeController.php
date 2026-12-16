<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\RegistrationRequest;
use App\Support\Visibility;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $actor = $request->user();

        $open = RegistrationRequest::whereIn('status', [RequestStatus::Pending, RequestStatus::NeedsInfo]);

        return view('dashboard.home', [
            'stats' => [
                'pending_students' => (clone $open)->where('type', RequestType::Student)->count(),
                'pending_teachers' => (clone $open)->where('type', RequestType::Teacher)->count(),
                // scoped: an admin counts only his own teachers and the students he can see
                'students' => Visibility::students($actor)->where('users.status', UserStatus::Active)->count(),
                'teachers' => Visibility::teachers($actor)->where('users.status', UserStatus::Active)->count(),
            ],
            'latest' => (clone $open)->with('user')->latest()->limit(6)->get(),
            // «محتاج انتباهك»: unreported halaqas, escalated postponements, renewals
            'alerts' => Alert::openFor($actor)->latest('id')->limit(15)->get(),
            'alertTotal' => Alert::openFor($actor)->count(),
        ]);
    }
}
