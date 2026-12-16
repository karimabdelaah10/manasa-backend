<?php

namespace Tests\Feature;

use App\Actions\Councils\ConfirmBatch;
use App\Actions\Halaqas\ApproveHalaqa;
use App\Actions\Halaqas\AutoApproveReported;
use App\Actions\Halaqas\ChangeNotHeldReason;
use App\Actions\Halaqas\DecidePostponement;
use App\Actions\Halaqas\ReportHalaqa;
use App\Actions\Halaqas\RequestPostponement;
use App\Enums\BatchStatus;
use App\Enums\HalaqaStatus;
use App\Enums\NotHeldReason;
use App\Models\Alert;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Council;
use App\Models\Halaqa;
use App\Models\TeacherLedgerEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** brief 098: why a halaqa was not held, the make-up it may create, and approval per student */
class NotHeldReasonTest extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    private User $admin;

    private User $super;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00', 'UTC'));      // Sunday; the first halaqa (Sat 19 Dec) is behind us
        $this->super = $this->superAdmin();
        $this->admin = $this->admin('أدمن المعلم');
        $this->teacher = $this->teacher($this->admin, 'المعلم');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** a council with a confirmed batch of 4 weekly Saturday 18:00 Cairo halaqas: 19 Dec, 26 Dec, 2 Jan, 9 Jan (16:00 UTC) */
    private function world(string $type = 'group', int $students = 2, ?string $endsAt = null): array
    {
        $kids = array_map(fn ($i) => $this->student("طالب $i"), range(1, $students));
        $council = $this->council($this->teacher, $kids, $type);
        if ($endsAt) {
            $council->update(['ends_at' => $endsAt]);
        }
        $batch = $council->batches()->create(['sessions_count' => 4, 'status' => BatchStatus::Pending]);
        app(ConfirmBatch::class)($batch, $this->admin);

        return [$council, $batch->fresh(), $kids, $council->halaqas()->orderBy('scheduled_at')->get()];
    }

    private function notHeld(Halaqa $h, string $reason, ?User $by = null): Halaqa
    {
        return app(ReportHalaqa::class)($h, $by ?? $this->teacher, false, [], $reason);
    }

    private function stored(Halaqa $h): string
    {
        return DB::table('halaqas')->where('id', $h->id)->value('scheduled_at');
    }

    public function test_reason_teacher_creates_one_makeup_at_the_end_of_the_batch_with_the_same_weekday_and_time(): void
    {
        [$c, $b, $kids, $hs] = $this->world();
        $this->assertSame('2026-12-19 16:00:00', $this->stored($hs[0]));

        $this->notHeld($hs[0], 'teacher');

        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $this->assertSame('2027-01-16 16:00:00', $this->stored($makeup), 'the week after the last halaqa (9 Jan), Saturday 18:00 Cairo');
        $this->assertTrue($makeup->is_makeup);
        $this->assertSame($b->id, $makeup->batch_id);
        $this->assertSame($c->id, $makeup->council_id);       // same teacher, same students
        $this->assertSame(60, $makeup->duration_minutes);
        $this->assertSame(HalaqaStatus::Scheduled, $makeup->status);
        $this->assertSame(NotHeldReason::Teacher, $hs[0]->fresh()->not_held_reason);

        // the student keeps his full count: nothing was deducted
        $this->assertSame(0, $b->fresh()->doneCount());
        $this->assertSame(4, $b->fresh()->remaining());
        // and the report again changes nothing twice
        $this->notHeld($hs[0], 'teacher');
        $this->assertSame(1, Halaqa::where('makeup_of_id', $hs[0]->id)->count());

        $log = AuditLog::where('action', 'halaqa.makeup_created')->sole();
        $this->assertSame('teacher', $log->after['not_held_reason']);
        $this->assertSame($makeup->id, $log->after['makeup_halaqa_id']);
        $this->assertSame('halaqa.not_held_reported', AuditLog::where('subject_id', $hs[0]->id)->where('action', 'halaqa.not_held_reported')->value('action'));

        // a halaqa not held never pays the teacher
        app(ApproveHalaqa::class)($hs[0], $this->admin);
        $this->assertSame(0, TeacherLedgerEntry::count());
    }

    public function test_reason_academy_also_creates_a_makeup(): void
    {
        [, , , $hs] = $this->world();

        $this->notHeld($hs[0], 'academy');

        $this->assertSame(1, Halaqa::where('makeup_of_id', $hs[0]->id)->count());
        $this->assertSame(NotHeldReason::Academy, $hs[0]->fresh()->not_held_reason);
    }

    public function test_reason_student_loses_the_halaqa_with_no_makeup_in_individual_and_group_councils(): void
    {
        foreach (['individual' => 1, 'group' => 3] as $type => $students) {
            [, $b, , $hs] = $this->world($type, $students);

            $this->notHeld($hs[0], 'student');

            $this->assertSame(0, Halaqa::where('is_makeup', true)->count(), $type);
            $this->assertSame(4, $b->halaqas()->count(), $type);
            $this->assertSame(NotHeldReason::Student, $hs[0]->fresh()->not_held_reason);
        }
    }

    public function test_the_reason_is_required_when_not_held(): void
    {
        [, , , $hs] = $this->world();

        try {
            app(ReportHalaqa::class)($hs[0], $this->teacher, false, [], null);
            $this->fail('a reason is required');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('not_held_reason', $e->errors());
        }
        $this->assertSame(HalaqaStatus::Scheduled, $hs[0]->fresh()->status);
    }

    public function test_a_makeup_that_falls_after_the_council_ends_is_not_created_and_the_responsible_admin_is_alerted(): void
    {
        [$c, , , $hs] = $this->world('group', 2, '2027-01-15');      // the make-up would be 16 Jan

        $this->notHeld($hs[0], 'teacher');

        $this->assertSame(0, Halaqa::where('is_makeup', true)->count());
        $alert = Alert::where('type', Alert::MAKEUP_BLOCKED)->sole();
        $this->assertSame($this->admin->id, $alert->user_id, 'the responsible admin, not the super admin');
        $this->assertSame($hs[0]->id, $alert->subject_id);
        $this->assertSame($c->id, $alert->council_id);
        $this->assertTrue(AuditLog::where('action', 'halaqa.makeup_blocked')->exists());

        // the same report again does not alert twice
        $this->notHeld($hs[0], 'teacher');
        $this->assertSame(1, Alert::where('type', Alert::MAKEUP_BLOCKED)->count());

        // the end date itself is still allowed
        $c->update(['ends_at' => '2027-01-16']);
        $this->notHeld($hs[0], 'academy');
        $this->assertSame(1, Halaqa::where('is_makeup', true)->count());
        $this->assertNotNull(Alert::where('type', Alert::MAKEUP_BLOCKED)->value('resolved_at'), 'the alert is closed once the make-up exists');
    }

    public function test_changing_the_reason_creates_and_cancels_the_makeup_and_is_audited(): void
    {
        [, , , $hs] = $this->world();
        $this->notHeld($hs[0], 'student');
        $change = app(ChangeNotHeldReason::class);

        // student -> academy: a make-up appears
        $change($hs[0], $this->admin, NotHeldReason::Academy);
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();

        // academy -> teacher: the same make-up stays
        $change($hs[0], $this->admin, NotHeldReason::Teacher);
        $this->assertSame($makeup->id, Halaqa::where('makeup_of_id', $hs[0]->id)->sole()->id);

        // teacher -> student: it is cancelled
        $change($hs[0], $this->admin, NotHeldReason::Student);
        $this->assertSame(HalaqaStatus::Cancelled, $makeup->fresh()->status);

        $log = AuditLog::where('action', 'halaqa.not_held_reason_changed')->orderByDesc('id')->first();
        $this->assertSame($this->admin->id, $log->actor_id);
        $this->assertSame('teacher', $log->before['not_held_reason']);
        $this->assertSame('student', $log->after['not_held_reason']);
        $this->assertSame(3, AuditLog::where('action', 'halaqa.not_held_reason_changed')->count());
        $this->assertSame(1, AuditLog::where('action', 'halaqa.makeup_cancelled')->count());
    }

    public function test_a_reason_cannot_be_changed_once_the_makeup_was_already_held(): void
    {
        [, , $kids, $hs] = $this->world();
        $this->notHeld($hs[0], 'teacher');
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();

        Carbon::setTestNow(Carbon::parse('2027-01-17 09:00:00', 'UTC'));
        app(ReportHalaqa::class)($makeup, $this->teacher, true, collect($kids)->map(fn ($k) => ['student_id' => $k->id, 'status' => 'present'])->all());

        try {
            app(ChangeNotHeldReason::class)($hs[0], $this->admin, NotHeldReason::Student);
            $this->fail('the make-up was held');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('اتسجلت', $e->errors()['not_held_reason'][0]);
        }
        $this->assertSame(NotHeldReason::Teacher, $hs[0]->fresh()->not_held_reason, 'rolled back');
        $this->assertSame(HalaqaStatus::Held, $makeup->fresh()->status);
    }

    public function test_the_admin_changes_the_reason_from_the_dashboard_and_the_halaqa_page_shows_it(): void
    {
        [, , , $hs] = $this->world();
        $this->notHeld($hs[0], 'student');

        $this->actingAs($this->admin)->get("/dashboard/halaqas/{$hs[0]->id}")->assertOk()->assertSee(NotHeldReason::Student->label());
        $this->actingAs($this->admin)->post("/dashboard/halaqas/{$hs[0]->id}/reason", ['not_held_reason' => 'academy'])->assertRedirect("/dashboard/halaqas/{$hs[0]->id}");
        $this->actingAs($this->admin)->post("/dashboard/halaqas/{$hs[0]->id}/reason", ['not_held_reason' => 'nonsense'])->assertSessionHasErrors('not_held_reason');

        $this->assertSame(NotHeldReason::Academy, $hs[0]->fresh()->not_held_reason);
        $this->assertSame(1, Halaqa::where('is_makeup', true)->count());
        $this->actingAs($this->admin)->get("/dashboard/halaqas/{$hs[0]->id}")->assertOk()->assertSee('halaqa.not_held_reason_changed');

        $other = $this->admin('أدمن تاني');
        $this->actingAs($other)->post("/dashboard/halaqas/{$hs[0]->id}/reason", ['not_held_reason' => 'student'])->assertStatus(404);
    }

    public function test_in_a_group_halaqa_a_pending_request_blocks_only_that_student_and_the_teacher_is_paid_once(): void
    {
        [$c, , [$s1, $s2, $s3], $hs] = $this->world('group', 3);
        $h = $hs[0];
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'UTC'));
        $request = app(RequestPostponement::class)($h, $s1, $s1, 'ظرف');

        Carbon::setTestNow(Carbon::parse('2026-12-19 17:30:00', 'UTC'));       // the halaqa is over, the request is still unanswered
        app(ReportHalaqa::class)($h, $this->teacher, true, [
            ['student_id' => $s1->id, 'status' => 'absent'], ['student_id' => $s2->id, 'status' => 'present'], ['student_id' => $s3->id, 'status' => 'present'],
        ]);

        // 48 hours later the job approves the other two rows only
        Carbon::setTestNow(Carbon::parse('2026-12-21 18:00:00', 'UTC'));
        $this->assertSame(1, app(AutoApproveReported::class)());
        $rows = Attendance::where('halaqa_id', $h->id)->pluck('approved_at', 'student_id');
        $this->assertNull($rows[$s1->id]);
        $this->assertNotNull($rows[$s2->id]);
        $this->assertNotNull($rows[$s3->id]);
        $this->assertTrue($h->fresh()->isApproved(), 'approved for at least one student');
        $this->assertFalse($h->fresh()->isFullyApproved());

        // pay: scheduled duration x rate, once, at the first approval
        $this->assertSame(1, TeacherLedgerEntry::count());
        $this->assertSame('60.00', (string) TeacherLedgerEntry::sole()->amount);

        // the job and the admin leave his row alone while the request waits
        $this->assertSame(0, app(AutoApproveReported::class)());
        try {
            app(ApproveHalaqa::class)($h, $this->admin);
            $this->fail('only his row is left and it waits');
        } catch (ValidationException) {
        }

        // the answer comes: his row follows the normal rules (the admin approves it), the teacher is not paid again
        app(DecidePostponement::class)($request, $this->admin, false);
        $this->assertTrue(app(ApproveHalaqa::class)($h, $this->admin));
        $this->assertNotNull(Attendance::where('halaqa_id', $h->id)->where('student_id', $s1->id)->value('approved_at'));
        $this->assertTrue($h->fresh()->isFullyApproved());
        $this->assertSame(1, TeacherLedgerEntry::count());
    }

    public function test_in_an_individual_council_a_pending_request_blocks_the_only_student_so_nothing_is_approved_or_paid(): void
    {
        [, , [$s], $hs] = $this->world('individual', 1);
        $h = $hs[0];
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'UTC'));
        app(RequestPostponement::class)($h, $s, $s, 'ظرف');
        Carbon::setTestNow(Carbon::parse('2026-12-19 17:30:00', 'UTC'));
        app(ReportHalaqa::class)($h, $this->teacher, true, [['student_id' => $s->id, 'status' => 'absent']]);

        Carbon::setTestNow(Carbon::parse('2026-12-22 09:00:00', 'UTC'));
        $this->assertSame(0, app(AutoApproveReported::class)());
        $this->assertFalse($h->fresh()->isApproved());
        $this->assertSame(0, TeacherLedgerEntry::count());
    }
}
