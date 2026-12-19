<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function show(): View
    {
        return view('dashboard.auth.login', [
            'countries' => Country::active()->orderBy('sort')->orderBy('name_ar')->get(),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'country_code' => ['nullable', 'string', 'max:6'],   // optional: without it the phone alone is matched
            'password' => ['required', 'string'],
        ]);

        $countryCode = Phone::countryCode($data['country_code'] ?? null);
        $user = User::where('phone', Phone::normalize($data['phone'], $countryCode))
            ->when($countryCode !== '', fn ($q) => $q->where('country_code', $countryCode))
            ->whereNull('student_number')->latest('id')->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->isActive() || ! $user->canUseDashboard()) {
            throw ValidationException::withMessages(['phone' => 'رقم الموبايل أو كلمة المرور غير صحيحة.']);
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard.home'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('dashboard.login');
    }
}
