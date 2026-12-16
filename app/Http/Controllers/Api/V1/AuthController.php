<?php

namespace App\Http\Controllers\Api\V1;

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
            'student_number' => ['nullable', 'string', 'max:12'],
            'password' => ['required', 'string'],
        ]);

        $phone = Phone::normalize($data['phone']);
        $number = Phone::normalize($data['student_number'] ?? '') ?: null;

        $query = User::where('phone', $phone);
        $number ? $query->where('student_number', $number) : $query->whereNull('student_number');
        $user = $query->where('status', '!=', UserStatus::Rejected)->latest('id')->first();

        $roles = $data['role'] === 'teacher'
            ? [Role::Teacher->value]
            : [Role::Student->value, Role::Guardian->value];

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->hasAnyRole($roles)) {
            throw ValidationException::withMessages(['phone' => 'رقم الموبايل أو كلمة المرور غير صحيحة.']);
        }

        if ($user->status === UserStatus::Pending) {
            return response()->json(['message' => 'طلبك لسه قيد المراجعة، وهنبلّغك أول ما يتقبل.', 'code' => 'pending_review'], 403);
        }
        if ($user->status !== UserStatus::Active) {
            return response()->json(['message' => 'الحساب ده موقوف. تواصل مع الأكاديمية.', 'code' => 'suspended'], 403);
        }

        return $this->tokenResponse(auth('api')->login($user), $user);
    }

    public function me(): UserResource
    {
        return new UserResource(auth('api')->user()->load('children'));
    }

    public function refresh(): JsonResponse
    {
        return $this->tokenResponse(auth('api')->refresh(), auth('api')->user());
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
            'user' => new UserResource($user->load('children')),
        ]);
    }
}
