<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Registration\SubmitStudentApplication;
use App\Actions\Registration\SubmitTeacherApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StudentApplicationRequest;
use App\Http\Requests\Api\TeacherApplicationRequest;
use App\Models\RegistrationRequest;
use Illuminate\Http\JsonResponse;

class ApplicationController extends Controller
{
    public function student(StudentApplicationRequest $request, SubmitStudentApplication $submit): JsonResponse
    {
        return $this->received($submit($request->validated()));
    }

    public function teacher(TeacherApplicationRequest $request, SubmitTeacherApplication $submit): JsonResponse
    {
        return $this->received($submit(
            $request->safe()->except(['recitation', 'ijazah_file']),
            $request->only(['recitation', 'ijazah_file']),
        ));
    }

    private function received(RegistrationRequest $r): JsonResponse
    {
        return response()->json([
            'message' => 'تم استلام طلبك، وهيتراجع ونتواصل معاك.',
            'reference' => $r->reference,
            'status' => $r->status->value,
            // children's numbers: each child types it with the family phone to sign in
            'students' => collect($r->payload['children'] ?? [])
                ->map(fn ($c) => ['name' => $c['name'], 'student_number' => $c['student_number']])->values(),
        ], 201);
    }
}
