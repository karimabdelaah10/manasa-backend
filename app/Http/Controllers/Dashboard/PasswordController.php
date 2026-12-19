<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Users\ChangeOwnPassword;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** the signed-in admin / super admin changes his own password */
class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('dashboard.password');
    }

    public function update(Request $request, ChangeOwnPassword $change): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $change($request->user(), $data['current_password'], $data['password']);
        $request->user()->refresh();   // logoutOtherDevices checks the new password against the stored hash

        // every other browser session of this admin is signed out; this one stays
        Auth::guard('web')->logoutOtherDevices($data['password']);

        return redirect()->route('dashboard.password.edit')->with('status', 'كلمة السر اتغيّرت. باقي الجلسات التانية اتقفلت.');
    }
}
