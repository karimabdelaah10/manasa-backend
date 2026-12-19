<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Users\CreateAccount;
use App\Actions\Users\UpdateTeacher;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\StoreTeacherRequest;
use App\Http\Requests\Dashboard\UpdateTeacherRequest;
use App\Models\Country;
use App\Models\User;
use App\Support\Phone;
use App\Support\Visibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewTeachers', User::class);

        $status = $request->query('status', 'all');
        $q = trim((string) $request->query('q'));

        $teachers = Visibility::teachers($request->user())
            ->with(['country', 'currentAssignment.admin'])
            ->withCount('taughtCouncils')
            ->when(UserStatus::tryFrom($status), fn ($w, $s) => $w->where('users.status', $s->value))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('users.name', 'like', "%$q%")->orWhere('users.phone', 'like', '%'.Phone::searchTerm($q).'%')))
            ->orderBy('users.name')
            ->paginate(15)
            ->withQueryString();

        return view('dashboard.teachers.index', compact('teachers', 'status', 'q'));
    }

    public function create(): View
    {
        Gate::authorize('createTeacher', User::class);

        return view('dashboard.teachers.create', [
            'countries' => Country::active()->orderBy('sort')->orderBy('name_ar')->get(),
            'admins' => User::role(Role::Admin->value)->where('status', UserStatus::Active)->orderBy('name')->get(),
        ]);
    }

    /** the response is the one-time password card (a POST response, never a redirect: the password is not stored anywhere) */
    public function store(StoreTeacherRequest $request, CreateAccount $create)
    {
        $actor = $request->user();
        $data = $request->validated();

        // an admin who creates a teacher becomes responsible for him (or he would not see his own teacher)
        $responsible = null;
        if (! $actor->isSuperAdmin()) {
            $responsible = $actor;
        } elseif (! empty($data['responsible_admin_id'])) {
            $responsible = User::role(Role::Admin->value)->where('status', UserStatus::Active)->find($data['responsible_admin_id']);
            if (! $responsible) {
                throw ValidationException::withMessages(['responsible_admin_id' => 'اختار أدمن مفعّل.']);
            }
        }

        [$teacher, $password] = $create(Role::Teacher, $data, $actor, $responsible);

        return response()->view('dashboard.credentials', [
            'title' => 'اتعمل حساب المعلم',
            'accounts' => [['name' => $teacher->name, 'phone' => $teacher->country_code.' '.$teacher->phone, 'role' => 'معلم']],
            'password' => $password,
            'next' => route('dashboard.teachers.show', $teacher),
            'nextLabel' => 'فتح صفحة المعلم',
        ])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, User $teacher): View
    {
        Gate::authorize('viewTeacher', $teacher);
        $teacher->load('country')->loadCount('taughtCouncils');

        return view('dashboard.teachers.show', [
            'teacher' => $teacher,
            'admin' => $teacher->currentAdmin(),
            'countries' => Country::active()->orderBy('sort')->orderBy('name_ar')->get(),
            'canEdit' => $request->user()->can('updateTeacher', $teacher),
            'canStatus' => $request->user()->can('changeStatus', $teacher),
            'canReset' => $request->user()->can('resetPassword', $teacher),
        ]);
    }

    /** country and/or hourly rate (super admin or the responsible admin) */
    public function update(UpdateTeacherRequest $request, User $teacher, UpdateTeacher $update): RedirectResponse
    {
        $update($teacher, $request->user(), $request->validated());

        return redirect()->route('dashboard.teachers.show', $teacher)->with('status', 'اتحفظت بيانات المعلم.');
    }
}
