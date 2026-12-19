<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Halaqas\RequestPostponement;
use App\Enums\HalaqaStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RequestPostponementRequest;
use App\Http\Resources\CouncilResource;
use App\Http\Resources\HalaqaResource;
use App\Http\Resources\PostponementRequestResource;
use App\Models\Council;
use App\Models\Halaqa;
use App\Models\PostponementRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Student and guardian: a student sees his own councils; a guardian sees his children's (and his own, if he studies too).
 * Only the person's own kids are ever shown: other students of a group council do not appear.
 */
class StudentController extends Controller
{
    public function councils(Request $request)
    {
        $ids = $this->ids($request);
        $request->attributes->set('my_student_ids', $ids);

        $councils = Council::whereHas('students', fn ($s) => $s->whereIn('users.id', $ids))
            ->with(['teacher.country', 'students', 'batches' => fn ($b) => $b->withCount(['halaqas as done_count' => fn ($h) => $h->where('status', HalaqaStatus::Held->value)])])
            ->orderBy('id')->get();

        return CouncilResource::collection($councils);
    }

    /** ?upcoming=1 (scheduled, still to come) · ?student_id= (one child) */
    public function halaqas(Request $request)
    {
        $ids = $this->ids($request);
        $only = $this->only($request, $ids);

        $halaqas = $this->halaqaQuery($only)
            ->when($request->boolean('upcoming'), fn ($q) => $q->where('status', HalaqaStatus::Scheduled->value)->where('scheduled_at', '>=', now()->utc()->format('Y-m-d H:i:s')))
            ->orderBy('scheduled_at')->paginate(50);

        return HalaqaResource::collection($halaqas);
    }

    /** the halaqa, the report of my kids (visible as soon as the teacher saved it) and my postponement requests for it */
    public function halaqa(Request $request, int $halaqaId): JsonResponse
    {
        $ids = $this->ids($request);
        $halaqa = $this->halaqaQuery($ids)->findOrFail($halaqaId);
        $requests = $halaqa->postponementRequests()->whereIn('student_id', $ids)->with('student')->get();

        return response()->json(['data' => (new HalaqaResource($halaqa))->toArray($request) + [
            'postponement_requests' => PostponementRequestResource::collection($requests)->toArray($request),
            'can_request_postponement' => $halaqa->status === HalaqaStatus::Scheduled && $halaqa->scheduled_at->isFuture(),
        ]]);
    }

    /** reported halaqas (newest first) with my kids' attendance and report; `approved` says if the admin has approved yet */
    public function reports(Request $request)
    {
        $ids = $this->ids($request);
        $only = $this->only($request, $ids);

        $halaqas = $this->halaqaQuery($only)->whereNotNull('reported_at')
            ->whereIn('status', [HalaqaStatus::Held->value, HalaqaStatus::NotHeld->value])
            ->orderByDesc('scheduled_at')->paginate(30);

        return HalaqaResource::collection($halaqas);
    }

    public function requestPostponement(RequestPostponementRequest $request, int $halaqaId, RequestPostponement $action): JsonResponse
    {
        $user = $request->user('api');
        $ids = $this->ids($request);
        $halaqa = $this->halaqaQuery($ids)->findOrFail($halaqaId);
        abort_unless($user->can('attend', $halaqa), 404);      // HalaqaPolicy: a student of the council, or his guardian

        // a guardian acts for his own children only
        if ($request->filled('student_id')) {
            abort_unless(in_array((int) $request->input('student_id'), $ids, true), 403, 'تقدر تطلب لأولادك بس.');
            $studentId = (int) $request->input('student_id');
        } else {
            $candidates = $halaqa->council->students()->whereIn('users.id', $ids)->pluck('users.id');
            if ($candidates->count() !== 1) {
                throw ValidationException::withMessages(['student_id' => 'حدد الطالب.']);
            }
            $studentId = $candidates->first();
        }

        $pr = $action($halaqa, User::findOrFail($studentId), $user, $request->input('reason'));

        return (new PostponementRequestResource($pr->load('halaqa.council', 'student')))->response()->setStatusCode(201);
    }

    public function postponementRequests(Request $request)
    {
        $requests = PostponementRequest::with('halaqa.council', 'student')->whereIn('student_id', $this->ids($request))->orderByDesc('id')->paginate(50);

        return PostponementRequestResource::collection($requests);
    }

    /** @return array<int, int> the students this person may see: himself (if he studies) and his children */
    private function ids(Request $request): array
    {
        $user = $request->user('api');
        $ids = $user->children()->pluck('users.id');
        if ($user->hasRole(Role::Student->value)) {
            $ids->push($user->id);
        }

        return $ids->unique()->values()->map(fn ($i) => (int) $i)->all();
    }

    /** ?student_id= narrows to one of my kids; someone else's id is refused */
    private function only(Request $request, array $ids): array
    {
        if (! $request->filled('student_id')) {
            return $ids;
        }
        $one = (int) $request->query('student_id');
        abort_unless(in_array($one, $ids, true), 403, 'تقدر تشوف أولادك بس.');

        return [$one];
    }

    /** halaqas of the councils my kids are in; attendances loaded are my kids' only */
    private function halaqaQuery(array $ids)
    {
        return Halaqa::whereHas('council.students', fn ($s) => $s->whereIn('users.id', $ids))
            ->with(['council', 'attendances' => fn ($a) => $a->whereIn('student_id', $ids)->with('student')]);
    }
}
