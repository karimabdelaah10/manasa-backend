<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Halaqas\ApproveHalaqa;
use App\Actions\Halaqas\ChangeNotHeldReason;
use App\Actions\Halaqas\MarkTeacherAbsent;
use App\Actions\Halaqas\RecordHalaqaByAdmin;
use App\Actions\Halaqas\ReportHalaqa;
use App\Enums\HalaqaStatus;
use App\Enums\NotHeldReason;
use App\Enums\PostponementStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\RecordHalaqaRequest;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\PostponementRequest;
use App\Support\HalaqaReport;
use App\Support\Visibility;
use App\Support\Zone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** «الحلقات»: what needs the admin — reports to approve, halaqas nobody reported, postponement requests */
class HalaqaController extends Controller
{
    public const TABS = ['review' => 'مستنية الاعتماد', 'unreported' => 'ماتقدمش عنها تقرير', 'requests' => 'طلبات التأجيل'];

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', \App\Models\Council::class);
        $actor = $request->user();
        $visible = Visibility::councils($actor)->select('councils.id');
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'review';

        $counts = [
            'review' => $this->review($visible)->count(),
            'unreported' => $this->unreported($visible)->count(),
            'requests' => $this->requests($visible)->count(),
        ];

        $items = match ($tab) {
            'review' => $this->review($visible)->with('council.teacher', 'attendances')->withCount(['postponementRequests as pending_count' => fn ($q) => $q->where('status', 'pending')])
                ->orderBy('reported_at')->paginate(20),
            'unreported' => $this->unreported($visible)->with('council.teacher')->orderBy('scheduled_at')->paginate(20),
            'requests' => $this->requests($visible)->with('halaqa.council.teacher', 'student')->orderByRaw('escalated_at is null')->orderBy('id')->paginate(20),
        };

        return view('dashboard.halaqas.index', ['tab' => $tab, 'tabs' => self::TABS, 'counts' => $counts, 'items' => $items->withQueryString(), 'viewer' => $actor,
            'approver' => app(ApproveHalaqa::class)]);
    }

    public function approve(Request $request, Halaqa $halaqa, ApproveHalaqa $approve): RedirectResponse
    {
        Gate::authorize('manage', $halaqa);
        $approve($halaqa, $request->user());

        return back()->with('status', 'اتعتمدت الحلقة.');
    }

    /** approve many; the ones that cannot be approved are reported, not failed together */
    public function approveMany(Request $request, ApproveHalaqa $approve): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']], [], ['ids' => 'الحلقات']);
        $halaqas = Halaqa::with('council.teacher')->whereIn('council_id', Visibility::councils($request->user())->select('councils.id'))->whereIn('id', $data['ids'])->get();

        $done = 0;
        $skipped = [];
        foreach ($halaqas as $halaqa) {
            try {
                $done += $approve($halaqa, $request->user()) ? 1 : 0;
            } catch (ValidationException $e) {
                $skipped[] = $halaqa->council->displayName().': '.$e->validator->errors()->first();
            }
        }

        $back = back()->with('status', "اتعتمد $done حلقة.");

        return $skipped ? $back->withErrors(['halaqa' => 'مااتعتمدش: '.implode(' | ', $skipped)]) : $back;
    }

    public function record(Request $request, Halaqa $halaqa): View
    {
        Gate::authorize('manage', $halaqa);
        abort_if($halaqa->isApproved(), 403);
        abort_unless(in_array($halaqa->status, [HalaqaStatus::Scheduled, HalaqaStatus::Held, HalaqaStatus::NotHeld], true), 403);

        $halaqa->load('council.teacher', 'council.students', 'attendances');
        $existing = $halaqa->attendances->keyBy('student_id');

        return view('dashboard.halaqas.record', [
            'halaqa' => $halaqa,
            'existing' => $existing,
            'stops' => $halaqa->council->students->mapWithKeys(fn ($s) => [$s->id => HalaqaReport::lastStop($s, $halaqa)]),
            'viewer' => $request->user(),
        ]);
    }

    public function storeRecord(RecordHalaqaRequest $request, Halaqa $halaqa, ReportHalaqa $report, RecordHalaqaByAdmin $record): RedirectResponse
    {
        $held = $request->boolean('held');
        $rows = $request->input('students', []);

        $reason = $request->input('not_held_reason');

        if ($request->boolean('approve')) {
            $record($halaqa, $request->user(), $held, $rows, $reason);
            $msg = 'اتسجلت الحلقة واتعتمدت.';
        } else {
            $report($halaqa, $request->user(), $held, $rows, $reason);
            $msg = 'اتحفظ التقرير. لسه محتاج اعتماد.';
        }

        return redirect()->route('dashboard.halaqas.index')->with('status', $msg);
    }

    /** one halaqa: its state, why it was not held, its make-up, and what was done to it (audit log) */
    public function show(Request $request, Halaqa $halaqa): View
    {
        Gate::authorize('manage', $halaqa);
        $halaqa->load('council.teacher', 'attendances.student', 'makeup', 'makeupOf', 'batch');

        return view('dashboard.halaqas.show', [
            'halaqa' => $halaqa,
            'viewer' => $request->user(),
            'logs' => AuditLog::with('actor')->where('subject_type', Halaqa::class)->where('subject_id', $halaqa->id)->orderByDesc('id')->get(),
        ]);
    }

    public function changeReason(Request $request, Halaqa $halaqa, ChangeNotHeldReason $change): RedirectResponse
    {
        Gate::authorize('manage', $halaqa);
        $data = $request->validate(['not_held_reason' => ['required', Rule::in(array_column(NotHeldReason::cases(), 'value'))]], [], ['not_held_reason' => 'السبب']);

        $change($halaqa, $request->user(), NotHeldReason::from($data['not_held_reason']));

        return redirect()->route('dashboard.halaqas.show', $halaqa)->with('status', 'اتغيّر السبب.');
    }

    public function teacherAbsentForm(Request $request, Halaqa $halaqa): View
    {
        Gate::authorize('manage', $halaqa);
        abort_unless($halaqa->status === HalaqaStatus::Scheduled && ! $halaqa->isReported(), 403);

        return view('dashboard.halaqas.teacher-absent', ['halaqa' => $halaqa->load('council.teacher'), 'viewer' => $request->user()]);
    }

    public function teacherAbsent(Request $request, Halaqa $halaqa, MarkTeacherAbsent $mark): RedirectResponse
    {
        Gate::authorize('manage', $halaqa);
        $data = $request->validate(['makeup_at' => ['required', 'date_format:Y-m-d\TH:i']], [], ['makeup_at' => 'موعد التعويض']);

        // typed in the admin's own zone
        $mark($halaqa, $request->user(), Carbon::parse($data['makeup_at'], Zone::of($request->user()))->utc());

        return redirect()->route('dashboard.halaqas.index', ['tab' => 'unreported'])->with('status', 'اتسجل غياب المعلم واتحدد موعد تعويض.');
    }

    private function review($visible)
    {
        // reported, and the halaqa or a student's row (one that waited for a postponement answer) is still not approved
        return Halaqa::query()->whereIn('council_id', $visible)->awaitingApproval();
    }

    private function unreported($visible)
    {
        return Halaqa::query()->whereIn('council_id', $visible)
            ->where('status', HalaqaStatus::Scheduled->value)->whereNull('reported_at')->where('scheduled_at', '<', now()->utc()->format('Y-m-d H:i:s'));
    }

    private function requests($visible)
    {
        return PostponementRequest::query()->where('status', PostponementStatus::Pending->value)
            ->whereHas('halaqa', fn ($h) => $h->whereIn('council_id', $visible));
    }
}
