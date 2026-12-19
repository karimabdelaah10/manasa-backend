<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Registration\SubmitStudentApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\StoreStudentRequest;
use App\Models\AuditLog;
use App\Models\Country;
use App\Models\User;
use App\Support\GeneratedPassword;
use App\Support\Phone;
use App\Support\UserSnapshot;
use App\Support\Visibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewStudents', User::class);

        $actor = $request->user();
        $q = trim((string) $request->query('q'));
        $mine = Visibility::students($actor)->select('users.id');

        $families = Visibility::families($actor)
            ->with(['country', 'roles', 'children' => fn ($c) => $c->whereIn('users.id', clone $mine)->orderBy('users.id')])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('users.name', 'like', "%$q%")->orWhere('users.phone', 'like', '%'.Phone::searchTerm($q).'%')
                // a self-join: inside it the children's table is aliased, so use the relation's own qualified columns
                ->orWhereHas('children', fn ($c) => $c->where(fn ($k) => $k
                    ->where($c->qualifyColumn('name'), 'like', "%$q%")
                    ->orWhere($c->qualifyColumn('student_number'), 'like', "%$q%")))))
            ->orderBy('users.name')
            ->paginate(15)
            ->withQueryString();

        return view('dashboard.students.index', compact('families', 'q'));
    }

    public function create(): View
    {
        Gate::authorize('createStudent', User::class);

        return view('dashboard.students.create', [
            'countries' => Country::active()->orderBy('sort')->orderBy('name_ar')->get(),
        ]);
    }

    /** the same logic as the site's application, active at once; the password card is the POST response itself */
    public function store(StoreStudentRequest $request, SubmitStudentApplication $submit)
    {
        $actor = $request->user();
        $data = $request->validated();
        $password = GeneratedPassword::make();
        $data['owner']['password'] = $password;

        $application = $submit($data, $actor);
        $owner = $application->user()->first();
        $children = $owner->children()->orderBy('users.id')->get();

        AuditLog::record($actor, 'student.created', $owner, null, UserSnapshot::of($owner) + [
            'for' => $data['for'], 'reference' => $application->reference, 'children' => $children->pluck('student_number')->all(),
        ]);

        $accounts = [['name' => $owner->name, 'phone' => $owner->country_code.' '.$owner->phone, 'role' => $data['for'] === 'child' ? 'ولي أمر' : 'صاحب الحساب']];
        foreach ($children as $kid) {
            $accounts[] = ['name' => $kid->name, 'phone' => $owner->country_code.' '.$owner->phone, 'role' => 'طالب', 'number' => $kid->student_number];
        }

        return response()->view('dashboard.credentials', [
            'title' => 'اتعملت حسابات الأسرة',
            'accounts' => $accounts,
            'password' => $password,
            'family' => $children->isNotEmpty(),
            'next' => route('dashboard.students.show', $owner),
            'nextLabel' => 'فتح صفحة الأسرة',
        ])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, User $family): View
    {
        Gate::authorize('viewStudent', $family);
        $actor = $request->user();
        $family->load(['country', 'roles', 'creator']);

        return view('dashboard.students.show', [
            'owner' => $family,
            'children' => Visibility::visibleChildren($actor, $family),
            'canStatus' => $actor->can('changeStatus', $family),
            'canReset' => $actor->can('resetPassword', $family),
        ]);
    }
}
