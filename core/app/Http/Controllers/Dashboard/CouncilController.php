<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Councils\AddCouncilStudent;
use App\Actions\Councils\ConfirmBatch;
use App\Actions\Councils\CreateBatch;
use App\Actions\Councils\CreateCouncil;
use App\Actions\Councils\UpdateCouncilSlots;
use App\Enums\BatchStatus;
use App\Enums\CouncilStatus;
use App\Enums\CouncilType;
use App\Enums\HalaqaStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\StoreCouncilRequest;
use App\Http\Requests\Dashboard\UpdateSlotsRequest;
use App\Models\Council;
use App\Models\User;
use App\Support\Visibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CouncilController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Council::class);
        $actor = $request->user();

        $teacherId = $request->integer('teacher') ?: null;
        $type = CouncilType::tryFrom((string) $request->query('type'));

        $councils = Visibility::councils($actor)
            ->with(['teacher.country', 'batches' => fn ($b) => $b->withCount(['halaqas as done_count' => fn ($h) => $h->where('status', HalaqaStatus::Held->value)])])
            ->withCount('students')
            ->withMin(['halaqas as next_at' => fn ($h) => $h->where('status', HalaqaStatus::Scheduled->value)->where('scheduled_at', '>=', now()->utc())], 'scheduled_at')
            ->when($teacherId, fn ($q) => $q->where('councils.teacher_id', $teacherId))
            ->when($type, fn ($q, $t) => $q->where('councils.type', $t->value))
            ->latest('councils.id')
            ->paginate(15)
            ->withQueryString();

        return view('dashboard.councils.index', [
            'councils' => $councils,
            'teachers' => Visibility::teachers($actor)->orderBy('users.name')->get(['users.id', 'users.name']),
            'teacherId' => $teacherId,
            'type' => $type?->value,
            'viewer' => $actor,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('viewAny', Council::class);
        $actor = $request->user();

        return view('dashboard.councils.create', [
            'teachers' => $this->manageableTeachers($actor),
            'students' => $this->pickableStudents($actor),
            'preTeacher' => $request->integer('teacher') ?: null,
        ]);
    }

    public function store(StoreCouncilRequest $request, CreateCouncil $create): RedirectResponse
    {
        $council = $create($request->teacher, $request->user(), $request->safe()->only(['name', 'type', 'starts_at']) + ['slots' => $request->slots()], $request->studentIds);

        return redirect()->route('dashboard.councils.show', $council)->with('status', 'اتعمل المجلس. اعمل دفعة وأكدها عشان الحلقات تتجدول.');
    }

    public function show(Request $request, Council $council): View
    {
        Gate::authorize('view', $council);
        $actor = $request->user();
        $council->load(['teacher.country', 'creator', 'students.country']);

        $batches = $council->batches()
            ->withCount(['halaqas as done_count' => fn ($h) => $h->where('status', HalaqaStatus::Held->value)])
            ->orderBy('id')->get();
        $council->setRelation('batches', $batches);

        $canManage = $actor->can('manage', $council);

        return view('dashboard.councils.show', [
            'council' => $council,
            'batches' => $batches,
            'current' => $council->currentBatch(),
            'halaqas' => $council->halaqas()->with('batch')->orderBy('scheduled_at')->get(),
            'viewer' => $actor,
            'canManage' => $canManage,
            'pendingRequests' => \App\Models\PostponementRequest::where('status', 'pending')->whereHas('halaqa', fn ($h) => $h->where('council_id', $council->id))->count(),
            'addable' => $canManage && ($council->type !== CouncilType::Individual || $council->students->isEmpty())
                ? $this->pickableStudents($actor)->reject(fn ($s) => $council->students->contains('id', $s->id))->values()
                : collect(),
        ]);
    }

    public function addStudent(Request $request, Council $council, AddCouncilStudent $add): RedirectResponse
    {
        Gate::authorize('manage', $council);
        $data = $request->validate(['student_id' => ['required', 'integer']], [], ['student_id' => 'الطالب']);

        $student = Visibility::students($request->user())->where('users.status', UserStatus::Active->value)->find($data['student_id']);
        abort_unless($student, 404);

        $add($council, $student, $request->user());

        return back()->with('status', 'اتضاف الطالب للمجلس.');
    }

    public function updateSlots(UpdateSlotsRequest $request, Council $council, UpdateCouncilSlots $update): RedirectResponse
    {
        $update($council, $request->user(), $request->slots());

        return back()->with('status', 'اتحفظت المواعيد. هتسري على الدفعات الجاية بس.');
    }

    public function storeBatch(Request $request, Council $council, CreateBatch $create): RedirectResponse
    {
        Gate::authorize('manage', $council);
        abort_unless($council->status === CouncilStatus::Active, 403);
        $data = $request->validate(['sessions_count' => ['required', 'integer', 'between:1,200']], [], ['sessions_count' => 'عدد الحلقات']);

        $create($council, $request->user(), (int) $data['sessions_count']);

        return back()->with('status', 'اتعملت الدفعة. أكّدها عشان الحلقات تتجدول.');
    }

    public function confirmBatch(Request $request, Council $council, int $batch, ConfirmBatch $confirm): RedirectResponse
    {
        Gate::authorize('manage', $council);
        $batch = $council->batches()->where('status', BatchStatus::Pending->value)->findOrFail($batch);

        $confirm($batch, $request->user());

        return back()->with('status', 'اتأكدت الدفعة واتجدولت حلقاتها.');
    }

    /** teachers the user can create a council for: active ones he manages */
    private function manageableTeachers(User $actor)
    {
        return Visibility::teachers($actor)->where('users.status', UserStatus::Active->value)->with('country')->orderBy('users.name')->get()
            ->filter(fn (User $t) => $actor->can('createFor', [Council::class, $t]))->values();
    }

    private function pickableStudents(User $actor)
    {
        return Visibility::students($actor)->where('users.status', UserStatus::Active->value)->orderBy('users.name')->get(['users.id', 'users.name', 'users.phone', 'users.student_number']);
    }
}
