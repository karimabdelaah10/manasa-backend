<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Users\ChangeOwnPassword;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;

class AuthController extends Controller
{
    /**
     * Phone + password, the same way the site's login page asks.
     * role=student: a shared family phone with no student number signs in the account owner
     * (guardian); with a student number it signs in that child.
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['student', 'teacher'])],
            'phone' => ['required', 'string', 'max:20'],
            'country_code' => ['nullable', 'string', 'max:6'],   // optional for old clients
            'student_number' => ['nullable', 'string', 'max:12'],
            'password' => ['required', 'string'],
        ]);

        $countryCode = Phone::countryCode($data['country_code'] ?? null);
        $phone = Phone::normalize($data['phone'], $countryCode);
        $number = Phone::digits($data['student_number'] ?? '') ?: null;

        $query = User::where('phone', $phone)
            ->when($countryCode !== '', fn ($q) => $q->where('country_code', $countryCode));
        $number ? $query->where('student_number', $number) : $query->whereNull('student_number');
        $user = $query->where('status', '!=', UserStatus::Rejected)->latest('id')->first();

        $roles = $data['role'] === 'teacher'
            ? [Role::Teacher->value]
            : [Role::Student->value, Role::Guardian->value];

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->hasAnyRole($roles)) {
            throw ValidationException::withMessages(['phone' => 'رقم الموبايل أو كلمة المرور غير صحيحة.']);
        }

        if ($refusal = $user->status->apiRefusal()) {
            return response()->json($refusal, 403);
        }

        return $this->tokenResponse(auth('api')->login($user), $user);
    }

    public function me(): UserResource
    {
        return new UserResource(auth('api')->user()->load('country', 'children.country'));
    }

    /**
     * Outside auth:api on purpose: an access token that has expired but is still inside JWT_REFRESH_TTL may be
     * swapped for a new one. A token past that window, a logged-out one and a blacklisted one all fail with 401.
     * The account check the other routes get from EnsureActiveAccount is done here, on the user the token names.
     */
    public function refresh(): JsonResponse
    {
        $guard = auth('api');

        try {
            $token = $guard->refresh();
            $user = $guard->setToken($token)->user();
        } catch (JWTException) {
            return response()->json(['message' => 'الجلسة انتهت. سجّل دخول من جديد.'], 401);
        }

        if (! $user) {
            return response()->json(['message' => 'الجلسة انتهت. سجّل دخول من جديد.'], 401);
        }

        // a refresh keeps the original iat, so a token from before a password change cannot be renewed
        if ($user->tokenIsStale((int) $guard->payload()->get('iat'))) {
            $guard->invalidate();

            return response()->json(['message' => 'الجلسة انتهت. سجّل دخول من جديد.'], 401);
        }

        if ($refusal = $user->status->apiRefusal()) {
            $guard->invalidate();   // the fresh token is of no use to a not-active account

            return response()->json($refusal, 403);
        }

        return $this->tokenResponse($token, $user);
    }

    /**
     * One password per family: the guardian and the children change together. Every token issued before now
     * stops working (see User::tokenIsStale); the caller gets a fresh one and stays signed in.
     */
    public function changePassword(Request $request, ChangeOwnPassword $change): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user('api');
        $accounts = $change($user, $data['current_password'], $data['password']);

        $guard = auth('api');
        $guard->invalidate();   // the token that made this call
        $token = $guard->login($user->fresh());

        return response()->json([
            'message' => 'كلمة السر اتغيّرت.',
            'accounts_changed' => $accounts,
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => $guard->factory()->getTTL() * 60,
        ]);
    }

    public function logout(): JsonResponse
    {
        auth('api')->logout();

        return response()->json(['message' => 'تم تسجيل الخروج.']);
    }

    private function tokenResponse(string $token, User $user): JsonResponse
    {
        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
            'user' => new UserResource($user->load('country', 'children.country')),
        ]);
    }
}
