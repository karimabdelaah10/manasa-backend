<?php

namespace App\Actions\Halaqas;

use App\Enums\BatchStatus;
use App\Enums\CouncilType;
use App\Enums\HalaqaStatus;
use App\Enums\NotHeldReason;
use App\Enums\PostponementStatus;
use App\Models\Alert;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\User;
use App\Support\Alerts;
use App\Support\HalaqaReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The report of a halaqa: held or not, and per student present / absent / excused + what was recited.
 * The guardian sees it as soon as it is saved (no waiting for approval).
 * The teacher may re-send it until it is approved. An admin who writes or edits it is audited (who, when, before/after).
 */
class ReportHalaqa
{
    /**
     * @param  array<int, array<string, mixed>>  $rows  one per council student when $held
     */
    public function __construct(private SyncMakeupHalaqa $makeup) {}

    /** @param  NotHeldReason|string|null  $reason  required when the halaqa was not held (brief 098) */
    public function __invoke(Halaqa $halaqa, User $by, bool $held, array $rows = [], NotHeldReason|string|null $reason = null): Halaqa
    {
        $reason = $held ? null : (is_string($reason) ? NotHeldReason::tryFrom($reason) : $reason);
        if (! $held && ! $reason) {
            throw ValidationException::withMessages(['not_held_reason' => 'اختار سبب إن الحلقة ماتعملتش.']);
        }

        return DB::transaction(function () use ($halaqa, $by, $held, $rows, $reason) {
            $halaqa = Halaqa::with('council.students', 'batch')->whereKey($halaqa->id)->lockForUpdate()->firstOrFail();
            $council = $halaqa->council;

            $this->guard($halaqa);

            $students = $council->students->keyBy('id');
            $accepted = $halaqa->postponementRequests()->where('status', PostponementStatus::Accepted->value)->pluck('student_id')->all();
            $clean = $held ? $this->rows($rows, $students->keys()->all(), $accepted, $council->type) : [];

            $before = HalaqaReport::snapshot($halaqa);
            $firstReport = ! $halaqa->isReported();

            $halaqa->attendances()->whereNotIn('student_id', array_keys($clean))->delete();
            foreach ($clean as $studentId => $row) {
                Attendance::updateOrCreate(['halaqa_id' => $halaqa->id, 'student_id' => $studentId], $row);
            }

            $beforeReason = $halaqa->not_held_reason;
            $halaqa->fill(['status' => $held ? HalaqaStatus::Held : HalaqaStatus::NotHeld, 'not_held_reason' => $reason]);
            if ($firstReport) {
                $halaqa->fill(['reported_by' => $by->id, 'reported_at' => now()]);
            }
            $halaqa->save();

            // teacher / academy: a make-up at the end of the batch; student (or held again): none, and a not-yet-held one is cancelled
            ($this->makeup)($halaqa, $by);

            // the first present attendance in a council makes the student billable
            $present = collect($clean)->where('status', 'present')->keys()->all();
            if ($present) {
                DB::table('council_student')->where('council_id', $council->id)->whereIn('student_id', $present)->whereNull('billable_since')
                    ->update(['billable_since' => now()->utc()->format('Y-m-d H:i:s'), 'updated_at' => now()]);
            }

            // the batch is used up when its last halaqa was held (and open again if an edit un-holds one)
            if ($halaqa->batch) {
                $left = $halaqa->batch->remaining();
                if ($left === 0 && $halaqa->batch->status === BatchStatus::Confirmed) {
                    $halaqa->batch->update(['status' => BatchStatus::Finished]);
                } elseif ($left > 0 && $halaqa->batch->status === BatchStatus::Finished) {
                    $halaqa->batch->update(['status' => BatchStatus::Confirmed]);
                }
            }

            Alerts::resolve('halaqa', $halaqa->id, [Alert::UNREPORTED]);

            // an admin writing or changing the teacher's report: who, when, before/after
            if ($by->id !== $council->teacher_id) {
                AuditLog::record($by, $firstReport ? 'halaqa.recorded' : 'halaqa.report_edited', $halaqa, $before, HalaqaReport::snapshot($halaqa->refresh()));
            } elseif ($reason && $reason !== $beforeReason) {
                // the teacher's own report is not audited, except the reason a halaqa was not held (it decides the make-up)
                AuditLog::record($by, 'halaqa.not_held_reported', $halaqa, ['not_held_reason' => $beforeReason?->value], ['not_held_reason' => $reason->value]);
            }

            return $halaqa->refresh();
        });
    }

    private function guard(Halaqa $halaqa): void
    {
        $halaqa->assertNotLocked();
        if ($halaqa->isApproved()) {
            throw ValidationException::withMessages(['halaqa' => 'الحلقة دي اتعتمدت ومينفعش تتعدل.']);
        }
        if (! in_array($halaqa->status, [HalaqaStatus::Scheduled, HalaqaStatus::Held, HalaqaStatus::NotHeld], true)) {
            throw ValidationException::withMessages(['halaqa' => 'الحلقة دي حالتها ('.$halaqa->status->label().') ومينفعش يتكتب ليها تقرير.']);
        }
        if ($halaqa->scheduled_at->isFuture()) {
            throw ValidationException::withMessages(['halaqa' => 'الحلقة لسه ماجاش معادها.']);
        }
    }

    /**
     * Checks the rows against the council and returns attendance attributes keyed by student id.
     * A student whose excuse was accepted is always "excused" (the report cannot say otherwise).
     */
    private function rows(array $rows, array $councilStudentIds, array $acceptedExcuse, CouncilType $type): array
    {
        $byStudent = [];
        foreach ($rows as $r) {
            $byStudent[(int) $r['student_id']] = $r;
        }
        if (array_diff($councilStudentIds, array_keys($byStudent)) || array_diff(array_keys($byStudent), $councilStudentIds)) {
            throw ValidationException::withMessages(['students' => 'التقرير لازم يغطي كل طلاب المجلس، ومفيهوش حد من برّه.']);
        }

        $out = [];
        foreach ($byStudent as $id => $r) {
            $status = in_array($id, $acceptedExcuse, true) ? 'excused' : $r['status'];
            if ($status === 'excused' && $type === CouncilType::Individual && ! in_array($id, $acceptedExcuse, true)) {
                throw ValidationException::withMessages(['students' => 'الاعتذار في المجلس الفردي بيتم بطلب تأجيل يتقبل، مش من التقرير.']);
            }

            $row = ['status' => $status, 'rating' => null, 'note' => null];
            foreach (array_merge(HalaqaReport::NEW, HalaqaReport::REVIEW) as $f) {
                $row[$f] = null;
            }
            if ($status === 'present') {
                foreach ([HalaqaReport::NEW, HalaqaReport::REVIEW] as $group) {
                    $given = collect($group)->filter(fn ($f) => isset($r[$f]) && $r[$f] !== '')->count();
                    if ($given !== 0 && $given !== 4) {
                        throw ValidationException::withMessages(['students' => 'اكتب البداية والنهاية (السورة والآية) كاملة، أو سيبهم فاضيين.']);
                    }
                    foreach ($group as $f) {
                        $row[$f] = $given === 4 ? (int) $r[$f] : null;
                    }
                }
                $row['rating'] = ($r['rating'] ?? '') !== '' ? $r['rating'] : null;
            }
            $row['note'] = ($r['note'] ?? '') !== '' ? $r['note'] : null;
            $out[$id] = $row;
        }

        return $out;
    }
}
