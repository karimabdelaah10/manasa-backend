<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Admins\AssignTeachers;
use App\Actions\Admins\ChangeAdminRole;
use App\Actions\Admins\ReplaceAdmin;
use App\Actions\Users\CreateAccount;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\AdminActionRequest;
use App\Http\Requests\Dashboard\StoreAdminRequest;
use App\Models\AdminTeacherAssignment;
use App\Models\Country;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** super admin only: who the admins are and which teachers each one is responsible for */
class AdminController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manageAdmins', User::class);

        $admins = User::role(Role::Admin->value)
            ->with('country')
            ->withCount(['supervisedAssignments as teachers_count' => fn ($q) => $q->whereNull('ends_at')])
            ->orderBy('name')
            ->get();

        $countries = Country::active()->orderBy('sort')->orderBy('name_ar')->get();

        return view('dashboard.admins.index', compact('admins', 'countries'));
    }

    public function create(): View
    {
        Gate::authorize('manageAdmins', User::class);

        return view('dashboard.admins.create', [
            'countries' => Country::active()->orderBy('sort')->orderBy('name_ar')->get(),
        ]);
    }

    /** a new admin: the generated password is the response itself, shown once */
    public function store(StoreAdminRequest $request, CreateAccount $create)
    {
        [$admin, $password] = $create(Role::Admin, $request->validated(), $request->user());

        return response()->view('dashboard.credentials', [
            'title' => 'اتعمل حساب الأدمن',
            'accounts' => [['name' => $admin->name, 'phone' => $admin->country_code.' '.$admin->phone, 'role' => 'أدمن']],
            'password' => $password,
            'next' => route('dashboard.admins.show', $admin),
            'nextLabel' => 'فتح صفحة الأدمن',
        ])->header('Cache-Control', 'no-store, private');
    }

    /** an existing active user becomes an admin (found by country code + phone) */
    public function promote(AdminActionRequest $request, ChangeAdminRole $role): RedirectResponse
    {
        $countryCode = Phone::countryCode($request->validated('country_code'));
        $user = User::where('phone', Phone::normalize($request->validated('phone'), $countryCode))
            ->when($countryCode !== '', fn ($q) => $q->where('country_code', $countryCode))
            ->whereNull('student_number')->where('status', UserStatus::Active)->first();
        if (! $user) {
            throw ValidationException::withMessages(['phone' => 'مفيش مستخدم مفعّل بالرقم ده.']);
        }

        $role->promote($user, $request->user());

        return redirect()->route('dashboard.admins.show', $user)->with('status', 'اتحوّل لأدمن: '.$user->name);
    }

    public function show(User $admin): View
    {
        Gate::authorize('manageAdmins', User::class);

        $current = AdminTeacherAssignment::with('teacher.country')
            ->where('admin_id', $admin->id)->whereNull('ends_at')->orderByDesc('starts_at')->get();

        return view('dashboard.admins.show', [
            'admin' => $admin->load('country'),
            'current' => $current,
            // teachers that can still be added (the ones he already has are left out; the admin himself can never be his own)
            'candidates' => User::role(Role::Teacher->value)->where('status', UserStatus::Active)
                ->whereKeyNot($admin->id)->whereNotIn('id', $current->pluck('teacher_id'))
                ->with('currentAssignment.admin')->orderBy('name')->get(),
            'others' => User::role(Role::Admin->value)->where('status', UserStatus::Active)->whereKeyNot($admin->id)->orderBy('name')->get(),
            'canStatus' => Gate::allows('changeStatus', $admin),
            'canReset' => Gate::allows('resetPassword', $admin),
        ]);
    }

    public function assign(AdminActionRequest $request, User $admin, AssignTeachers $assign): RedirectResponse
    {
        $moved = $assign($admin, $request->validated('teachers'), $request->user());

        return redirect()->route('dashboard.admins.show', $admin)
            ->with('status', $moved ? "اتنقل $moved معلم لـ {$admin->name}." : 'المعلمين دول عند الأدمن ده بالفعل.');
    }

    public function replace(AdminActionRequest $request, User $admin, ReplaceAdmin $replace): RedirectResponse
    {
        $replacement = User::role(Role::Admin->value)->findOrFail($request->validated('replacement_id'));
        $moved = $replace($admin, $replacement, $request->user());

        return redirect()->route('dashboard.admins.show', $admin)
            ->with('status', "اتنقل $moved معلم من {$admin->name} إلى {$replacement->name}.");
    }

    public function removeRole(Request $request, User $admin, ChangeAdminRole $role): RedirectResponse
    {
        Gate::authorize('manageAdmins', User::class);
        $role->demote($admin, $request->user());

        return redirect()->route('dashboard.admins.index')->with('status', 'اتشالت صلاحية الأدمن من '.$admin->name);
    }
}
