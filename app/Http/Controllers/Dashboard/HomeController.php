<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\RegistrationRequest;
use App\Models\User;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $open = RegistrationRequest::whereIn('status', [RequestStatus::Pending, RequestStatus::NeedsInfo]);

        return view('dashboard.home', [
            'stats' => [
                'pending_students' => (clone $open)->where('type', RequestType::Student)->count(),
                'pending_teachers' => (clone $open)->where('type', RequestType::Teacher)->count(),
                'students' => User::role(Role::Student->value)->where('status', UserStatus::Active)->count(),
                'teachers' => User::role(Role::Teacher->value)->where('status', UserStatus::Active)->count(),
            ],
            'latest' => (clone $open)->with('user')->latest()->limit(6)->get(),
        ]);
    }
}
