<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Users\ChangeStatus;
use App\Actions\Users\ResetPassword;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** suspend / reactivate an account and reset its password (the route's {account} is already limited to what the user can see) */
class AccountController extends Controller
{
    public function suspend(Request $request, User $account, ChangeStatus $change): RedirectResponse
    {
        Gate::authorize('changeStatus', $account);
        $change($account, $request->user(), UserStatus::Suspended);

        return back()->with('status', 'اتوقف الحساب: '.$account->name);
    }

    public function reactivate(Request $request, User $account, ChangeStatus $change): RedirectResponse
    {
        Gate::authorize('changeStatus', $account);
        $change($account, $request->user(), UserStatus::Active);

        return back()->with('status', 'اتفعّل الحساب: '.$account->name);
    }

    /** the new password is the response itself (no redirect, no session, no URL) and is never shown again */
    public function resetPassword(Request $request, User $account, ResetPassword $reset)
    {
        Gate::authorize('resetPassword', $account);
        $password = $reset($account, $request->user());

        $accounts = [['name' => $account->name, 'phone' => $account->country_code.' '.$account->phone, 'role' => 'الحساب']];
        foreach ($account->children()->orderBy('users.id')->get() as $kid) {
            $accounts[] = ['name' => $kid->name, 'phone' => $account->country_code.' '.$account->phone, 'role' => 'طالب', 'number' => $kid->student_number];
        }

        return response()->view('dashboard.credentials', [
            'title' => 'كلمة المرور اتغيّرت',
            'accounts' => $accounts,
            'password' => $password,
            'family' => count($accounts) > 1,
            'next' => url()->previous(route('dashboard.home')),
            'nextLabel' => 'رجوع',
        ])->header('Cache-Control', 'no-store, private');
    }
}
