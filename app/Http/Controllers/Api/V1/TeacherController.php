<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Halaqas\DecidePostponement;
use App\Actions\Halaqas\ReportHalaqa;
use App\Enums\HalaqaStatus;
use App\Enums\PostponementStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DecidePostponementRequest;
use App\Http\Requests\Api\ReportHalaqaRequest;
use App\Http\Resources\CouncilResource;
use App\Http\Resources\HalaqaResource;
use App\Http\Resources\PostponementRequestResource;
use App\Models\Council;
use App\Models\Halaqa;
use App\Models\PostponementRequest;
use App\Support\HalaqaReport;
use App\Support\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** the teacher's side: his councils, their halaqas, the report, and the postponement requests sent to him */
class TeacherController extends Controller
{
    public function councils(Request $request)
    {
        $councils = Council::where('teacher_id', $request->user('api')->id)
            ->with(['teacher.country', 'students', 'batches' => fn ($b) => $b->withCount(['halaqas as done_count' => fn ($h) => $h->where('status', HalaqaStatus::Held->value)])])
            ->orderBy('id')->get();
        $request->attributes->set('council_students', true);

        return CouncilResource::collection($councils);
    }

    /** ?status=scheduled|held|… · ?upcoming=1 · ?from=&to= (ISO dates) */
    public function halaqas(Request $request, int $councilId)
    {
        $council = Council::where('teacher_id', $request->user('api')->id)->findOrFail($councilId);
        $request->validate(['status' => ['nullable', 'string'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $halaqas = $council->halaqas()->with('attendances.student')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->boolean('upcoming'), fn ($q) => $q->where('scheduled_at', '>=', now()->utc()->format('Y-m-d H:i:s')))
            ->when($request->query('from'), fn ($q, $d) => $q->where('scheduled_at', '>=', Carbon::parse($d)->utc()->format('Y-m-d H:i:s')))
            ->when($request->query('to'), fn ($q, $d) => $q->where('scheduled_at', '<=', Carbon::parse($d)->utc()->format('Y-m-d H:i:s')))
            ->orderBy('scheduled_at')->paginate(50);

        return HalaqaResource::collection($halaqas);
    }

    /** one halaqa, with the form data: each student, his current attendance and where he last stopped (pre-fills "from") */
    public function halaqa(Request $request, int $halaqaId): JsonResponse
    {
        $halaqa = $this->mine($request, $halaqaId)->load('council.students', 'attendances.student');

        return response()->json([
            'data' => (new HalaqaResource($halaqa))->toArray($request) + [
                'students' => $halaqa->council->students->map(fn ($s) => [
                    'id' => $s->id, 'name' => $s->name, 'last_stop' => HalaqaReport::lastStop($s, $halaqa),
                ])->values(),
                'can_report' => ! $halaqa->isApproved() && ! $halaqa->scheduled_at->isFuture()
                    && in_array($halaqa->status, [HalaqaStatus::Scheduled, HalaqaStatus::Held, HalaqaStatus::NotHeld], true),
            ],
        ]);
    }

    public function report(ReportHalaqaRequest $request, int $halaqaId, ReportHalaqa $report): HalaqaResource
    {
        $halaqa = $this->mine($request, $halaqaId);

        $halaqa = $report($halaqa, $request->user('api'), $request->boolean('held'), $request->input('students', []), $request->input('not_held_reason'));

        return new HalaqaResource($halaqa->load('council', 'attendances.student'));
    }

    /** ?status=pending (default) | accepted | rejected | all */
    public function postponementRequests(Request $request)
    {
        $status = $request->query('status', 'pending');

        $requests = PostponementRequest::with('halaqa.council', 'student')
            ->whereHas('halaqa.council', fn ($c) => $c->where('teacher_id', $request->user('api')->id))
            ->when(PostponementStatus::tryFrom((string) $status), fn ($q, $s) => $q->where('status', $s->value))
            ->orderByDesc('id')->paginate(50);

        return PostponementRequestResource::collection($requests);
    }

    public function accept(DecidePostponementRequest $request, int $requestId, DecidePostponement $decide): PostponementRequestResource
    {
        return $this->decide($request, $requestId, $decide, true);
    }

    public function reject(DecidePostponementRequest $request, int $requestId, DecidePostponement $decide): PostponementRequestResource
    {
        return $this->decide($request, $requestId, $decide, false);
    }

    private function decide(DecidePostponementRequest $request, int $requestId, DecidePostponement $decide, bool $accept): PostponementRequestResource
    {
        $teacher = $request->user('api');
        $pr = PostponementRequest::whereHas('halaqa.council', fn ($c) => $c->where('teacher_id', $teacher->id))->findOrFail($requestId);

        $date = $request->filled('new_scheduled_at') ? Carbon::parse($request->input('new_scheduled_at'), Zone::of($teacher->loadMissing('country')))->utc() : null;

        return new PostponementRequestResource($decide($pr, $teacher, $accept, $date)->load('halaqa.council', 'student'));
    }

    private function mine(Request $request, int $halaqaId): Halaqa
    {
        $halaqa = Halaqa::with('council')->whereHas('council', fn ($c) => $c->where('teacher_id', $request->user('api')->id))->findOrFail($halaqaId);
        abort_unless($request->user('api')->can('teach', $halaqa), 404);      // HalaqaPolicy: the council's own teacher

        return $halaqa;
    }
}
