<?php

namespace Tests\Feature;

use App\Actions\Halaqas\AlertUnreported;
use App\Actions\Halaqas\ApproveHalaqa;
use App\Actions\Halaqas\AutoApproveReported;
use App\Actions\Halaqas\DecidePostponement;
use App\Actions\Halaqas\EscalatePostponements;
use App\Actions\Halaqas\MarkTeacherAbsent;
use App\Actions\Halaqas\RecordHalaqaByAdmin;
use App\Actions\Halaqas\RenewalAlerts;
use App\Actions\Halaqas\ReportHalaqa;
use App\Actions\Halaqas\RequestPostponement;
use App\Enums\BatchStatus;
use App\Models\Alert;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Council;
use App\Models\Country;
use App\Models\Halaqa;
use App\Models\PostponementRequest;
use App\Models\TeacherLedgerEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** halaqas: report, approval, absence, postponement, jobs (brief 097, part B) */
class HalaqasTest extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    private User $admin;

    private User $super;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
        $this->now('2026-12-20 09:00:00');
        $this->super = $this->superAdmin();
        $this->admin = $this->admin('أدمن المعلم');
        $this->teacher = $this->teacher($this->admin, 'المعلم');     // Egypt, 60 per hour
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** "now" is a UTC wall time */
    private function now(string $utc): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
    }

    private function setup2(string $type = 'group', int $students = 2): array
    {
        $kids = array_map(fn ($i) => $this->student("طالب $i"), range(1, $students));
        $council = $this->council($this->teacher, $kids, $type);
        $batch = $council->batches()->create(['sessions_count' => 8, 'status' => BatchStatus::Confirmed]);

        return [$council, $batch, $kids];
    }

    private function halaqa(Council $c, string $utc, ?Batch $b = null, int $minutes = 60, string $status = 'scheduled'): Halaqa
    {
        return Halaqa::create(['council_id' => $c->id, 'batch_id' => $b?->id, 'scheduled_at' => Carbon::parse($utc, 'UTC'), 'duration_minutes' => $minutes, 'status' => $status]);
    }

    private function rows(array ...$pairs): array
    {
        return array_map(fn ($p) => ['student_id' => $p[0]->id, 'status' => $p[1]] + ($p[2] ?? []), $pairs);
    }

    private function report(Halaqa $h, array $rows, bool $held = true, ?User $by = null, string $reason = 'student'): Halaqa
    {
        return app(ReportHalaqa::class)($h, $by ?? $this->teacher, $held, $rows, $held ? null : $reason);
    }

    /* ---------- approval ---------- */

    public function test_a_report_is_approved_after_48_hours_and_never_before_and_never_without_a_report(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $reported = $this->halaqa($c, '2026-12-20 06:00:00', $b);
        $unreported = $this->halaqa($c, '2026-12-19 06:00:00', $b);
        $this->report($reported, $this->rows([$s1, 'present'], [$s2, 'present']));      // reported at 09:00 UTC on the 20th

        $this->now('2026-12-22 08:59:00');   // 47h59m after the report
        $this->assertSame(0, app(AutoApproveReported::class)());
        $this->assertFalse($reported->fresh()->isApproved());

        $this->now('2026-12-22 09:01:00');
        $this->assertSame(1, app(AutoApproveReported::class)());
        $fresh = $reported->fresh();
        $this->assertTrue($fresh->isApproved());
        $this->assertTrue($fresh->auto_approved);
        $this->assertNull($fresh->approved_by);

        // the unreported one stays unapproved, however old it is
        $this->now('2026-12-30 09:00:00');
        $this->assertSame(0, app(AutoApproveReported::class)());
        $this->assertFalse($unreported->fresh()->isApproved());
    }

    public function test_the_auto_approval_job_is_idempotent_and_pays_once(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b, 45);
        $this->report($h, $this->rows([$s1, 'present'], [$s2, 'present']));

        $this->now('2026-12-23 09:00:00');
        $this->assertSame(1, app(AutoApproveReported::class)());
        $this->assertSame(0, app(AutoApproveReported::class)());
        $this->assertSame(0, app(AutoApproveReported::class)());
        $this->assertSame(1, TeacherLedgerEntry::count());
        $this->assertFalse((bool) app(ApproveHalaqa::class)($h->fresh(), $this->admin), 'a second manual approval changes nothing');
        $this->assertSame(1, TeacherLedgerEntry::count());
        $this->assertSame(1, AuditLog::where('action', 'halaqa.auto_approved')->count());
    }

    public function test_a_halaqa_nobody_reported_alerts_at_midnight_of_its_day_and_is_not_approved(): void
    {
        [$c, $b] = $this->setup2();
        // 18:00 Cairo on 20 Dec (16:00 UTC); the day ends at 00:00 Cairo = 22:00 UTC
        $h = $this->halaqa($c, '2026-12-20 16:00:00', $b);

        $this->now('2026-12-20 21:59:00');
        $this->assertSame(0, app(AlertUnreported::class)());
        $this->assertSame(0, Alert::count());

        $this->now('2026-12-20 22:01:00');
        $this->assertSame(1, app(AlertUnreported::class)());
        $this->assertEqualsCanonicalizing([$this->admin->id, $this->super->id], Alert::where('type', Alert::UNREPORTED)->pluck('user_id')->all());
        $this->assertNotNull($h->fresh()->unreported_alerted_at);
        $this->assertFalse($h->fresh()->isApproved());

        // later runs (and the 48h job) do nothing more
        $this->now('2026-12-25 10:00:00');
        $this->assertSame(0, app(AlertUnreported::class)());
        $this->assertSame(0, app(AutoApproveReported::class)());
        $this->assertSame(2, Alert::count());
        $this->assertFalse($h->fresh()->isApproved());
        $this->assertSame(0, TeacherLedgerEntry::count());
    }

    public function test_reporting_a_late_halaqa_closes_its_unreported_alert(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $h = $this->halaqa($c, '2026-12-19 10:00:00', $b);
        app(AlertUnreported::class)();
        $this->assertSame(2, Alert::openFor($this->admin)->count() + Alert::openFor($this->super)->count());

        $this->report($h, $this->rows([$s1, 'present'], [$s2, 'absent']));
        $this->assertSame(0, Alert::openFor($this->admin)->count());
    }

    public function test_the_admin_can_record_a_halaqa_and_it_is_approved_at_once(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b, 60);

        $done = app(RecordHalaqaByAdmin::class)($h, $this->admin, true, $this->rows([$s1, 'present'], [$s2, 'present']));

        $this->assertTrue($done->isApproved());
        $this->assertSame($this->admin->id, $done->approved_by);
        $this->assertFalse($done->auto_approved);
        $this->assertSame(1, TeacherLedgerEntry::count());
        $this->assertSame('halaqa.recorded', AuditLog::where('subject_type', Halaqa::class)->orderBy('id')->first()->action);
    }

    public function test_the_ledger_is_duration_times_rate_in_the_teachers_currency_even_when_students_were_absent(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b, 45);
        $this->report($h, $this->rows([$s1, 'absent'], [$s2, 'absent']));       // nobody came: still held, still paid
        app(ApproveHalaqa::class)($h, $this->admin);

        $row = TeacherLedgerEntry::firstOrFail();
        $this->assertSame('45.00', (string) $row->amount);                       // 45 min x 60 / hour
        $this->assertSame('halaqa', $row->type->value);
        $this->assertSame('current', $row->state->value);
        $this->assertSame($this->teacher->id, $row->teacher_id);
        $this->assertSame($h->id, $row->halaqa_id);
        $this->assertSame('EGP', $this->teacher->fresh()->country->currency_code);

        // a teacher in another currency: the number is not converted
        $saudi = Country::create(['name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia', 'iso2' => 'SA', 'phone_code' => '+966',
            'currency_code' => 'SAR', 'currency_name_ar' => 'ريال', 'currency_symbol' => 'ر.س', 'timezone' => 'Asia/Riyadh', 'is_active' => true, 'sort' => 2]);
        $t2 = $this->teacher($this->admin, 'معلم سعودي', ['country_id' => $saudi->id, 'hourly_rate' => 100]);
        $kid = $this->student();
        $c2 = $this->council($t2, [$kid], 'individual');
        $h2 = $this->halaqa($c2, '2026-12-20 06:00:00', null, 90);
        $this->report($h2, $this->rows([$kid, 'present']), true, $t2);
        app(ApproveHalaqa::class)($h2, $this->admin);
        $this->assertSame('150.00', (string) TeacherLedgerEntry::where('teacher_id', $t2->id)->firstOrFail()->amount);
    }

    public function test_a_halaqa_that_was_not_held_pays_nothing_and_is_not_deducted(): void
    {
        [$c, $b] = $this->setup2();
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b);
        $this->report($h, [], false);
        app(ApproveHalaqa::class)($h, $this->admin);

        $this->assertSame(0, TeacherLedgerEntry::count());
        $this->assertSame(0, $b->fresh()->doneCount());
        $this->assertSame('not_held', $h->fresh()->status->value);
    }

    public function test_approval_is_refused_without_an_hourly_rate_and_auto_approval_skips_it(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $this->teacher->update(['hourly_rate' => null]);
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b);
        $this->report($h, $this->rows([$s1, 'present'], [$s2, 'present']));

        try {
            app(ApproveHalaqa::class)($h, $this->admin);
            $this->fail('should refuse');
        } catch (ValidationException) {
            $this->assertFalse($h->fresh()->isApproved());
        }
        $this->now('2026-12-25 09:00:00');
        $this->assertSame(0, app(AutoApproveReported::class)());
    }

    /* ---------- the count table ---------- */

    public function test_present_and_absent_students_are_both_deducted_from_the_batch(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $this->report($this->halaqa($c, '2026-12-20 06:00:00', $b), $this->rows([$s1, 'present'], [$s2, 'absent']));

        $this->assertSame(1, $b->fresh()->doneCount());
        $this->assertSame(7, $b->fresh()->remaining());
    }

    public function test_the_teacher_absent_has_no_pay_no_deduction_and_a_makeup_is_scheduled(): void
    {
        [$c, $b] = $this->setup2();
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b, 60);

        $makeup = app(MarkTeacherAbsent::class)($h, $this->admin);

        $fresh = $h->fresh();
        $this->assertSame('not_held', $fresh->status->value);
        $this->assertSame('teacher', $fresh->not_held_reason->value);
        $this->assertNotNull($fresh->reported_at);
        $this->assertSame(0, TeacherLedgerEntry::count());
        $this->assertSame(0, $b->fresh()->doneCount());
        $this->assertSame(2, Halaqa::count(), 'the halaqa and one make-up, nothing else');
        $this->assertTrue($makeup->is_makeup);
        $this->assertSame($h->id, $makeup->makeup_of_id);
        $this->assertSame($b->id, $makeup->batch_id);
        $this->assertSame(60, $makeup->duration_minutes);
        $this->assertSame('scheduled', $makeup->status->value);
        $this->assertTrue(AuditLog::where('action', 'halaqa.teacher_absent')->exists());

        // it cannot be done twice
        $this->expectException(ValidationException::class);
        app(MarkTeacherAbsent::class)($h->fresh(), $this->admin);
    }

    public function test_an_accepted_excuse_in_an_individual_council_postpones_the_halaqa_to_a_new_date_with_no_deduction(): void
    {
        [$c, $b, [$kid]] = $this->setup2('individual', 1);
        $h = $this->halaqa($c, '2026-12-20 15:00:00', $b);      // 6 hours from now

        $request = app(RequestPostponement::class)($h, $kid, $kid, 'عندي ظرف');
        $this->assertSame('pending', $request->status->value);
        $this->assertSame(1, Alert::where('user_id', $this->teacher->id)->where('type', Alert::POSTPONEMENT_REQUESTED)->count());

        // the teacher must give the new date
        try {
            app(DecidePostponement::class)($request, $this->teacher, true, null);
            $this->fail('a new date is required');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('new_scheduled_at', $e->errors());
        }

        $done = app(DecidePostponement::class)($request, $this->teacher, true, Carbon::parse('2026-12-23 15:00:00', 'UTC'));

        $this->assertSame('accepted', $done->status->value);
        $this->assertSame('postponed', $h->fresh()->status->value);
        $new = Halaqa::findOrFail($done->new_halaqa_id);
        $this->assertSame($h->id, $new->rescheduled_from_id);
        $this->assertSame($b->id, $new->batch_id);
        $this->assertSame('scheduled', $new->status->value);
        $this->assertSame('2026-12-23 15:00:00', DB::table('halaqas')->where('id', $new->id)->value('scheduled_at'));
        $this->assertSame(0, $b->fresh()->doneCount());
        $this->assertSame(0, TeacherLedgerEntry::count());
    }

    public function test_an_accepted_excuse_in_a_group_council_excuses_the_student_and_counts_for_the_others(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2('group', 2);
        $h = $this->halaqa($c, '2026-12-20 15:00:00', $b);
        $request = app(RequestPostponement::class)($h, $s1, $s1, 'مريض');

        app(DecidePostponement::class)($request, $this->teacher, true, null);
        $this->assertSame('scheduled', $h->fresh()->status->value, 'the halaqa goes on for the others');
        $this->assertSame(1, Halaqa::count(), 'no make-up');
        $this->assertSame('excused', Attendance::where('student_id', $s1->id)->firstOrFail()->status->value);

        // the teacher's report cannot turn the excused student into present / absent
        $this->now('2026-12-20 17:00:00');
        $this->report($h, $this->rows([$s1, 'absent'], [$s2, 'present']));
        app(ApproveHalaqa::class)($h, $this->admin);

        $this->assertSame('excused', Attendance::where('student_id', $s1->id)->firstOrFail()->status->value);
        $this->assertSame(1, TeacherLedgerEntry::count(), 'the halaqa was held for the others');
        $this->assertNull(DB::table('council_student')->where('student_id', $s1->id)->value('billable_since'));
        $this->assertNotNull(DB::table('council_student')->where('student_id', $s2->id)->value('billable_since'));
    }

    public function test_an_excused_student_cannot_be_reported_in_an_individual_council_by_hand(): void
    {
        [$c, $b, [$kid]] = $this->setup2('individual', 1);
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b);

        $this->expectException(ValidationException::class);
        $this->report($h, $this->rows([$kid, 'excused']));
    }

    public function test_a_postponement_request_after_the_start_is_refused(): void
    {
        [$c, $b, [$s1]] = $this->setup2('group', 1);
        $h = $this->halaqa($c, '2026-12-20 08:00:00', $b);        // started an hour ago

        $this->expectException(ValidationException::class);
        app(RequestPostponement::class)($h, $s1, $s1, 'متأخر');
    }

    public function test_the_same_student_cannot_ask_twice_for_one_halaqa(): void
    {
        [$c, $b, [$s1]] = $this->setup2('group', 1);
        $h = $this->halaqa($c, '2026-12-20 15:00:00', $b);
        app(RequestPostponement::class)($h, $s1, $s1, 'السبب');

        $this->expectException(ValidationException::class);
        app(RequestPostponement::class)($h, $s1, $s1, 'السبب تاني');
    }

    public function test_an_unanswered_request_is_escalated_two_hours_before_the_start_once(): void
    {
        [$c, $b, [$s1]] = $this->setup2('group', 1);
        $h = $this->halaqa($c, '2026-12-20 12:00:00', $b);        // 3 hours away
        $request = app(RequestPostponement::class)($h, $s1, $s1, 'عندي امتحان');

        $this->assertSame(0, app(EscalatePostponements::class)());
        $this->now('2026-12-20 09:59:00');                         // 2h01m before
        $this->assertSame(0, app(EscalatePostponements::class)());

        $this->now('2026-12-20 10:00:00');                         // exactly 2h before
        $this->assertSame(1, app(EscalatePostponements::class)());
        $this->assertNotNull($request->fresh()->escalated_at);
        $this->assertEqualsCanonicalizing([$this->admin->id, $this->super->id],
            Alert::where('type', Alert::POSTPONEMENT_ESCALATED)->pluck('user_id')->all());

        $this->assertSame(0, app(EscalatePostponements::class)());
        $this->assertSame(2, Alert::where('type', Alert::POSTPONEMENT_ESCALATED)->count());

        // the decision closes the alerts
        app(DecidePostponement::class)($request, $this->admin, false);
        $this->assertSame(0, Alert::openFor($this->admin)->count());
    }

    public function test_a_pending_request_keeps_only_that_students_row_from_approval_until_the_admin_decides(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2('group', 2);
        $h = $this->halaqa($c, '2026-12-20 12:00:00', $b);
        $request = app(RequestPostponement::class)($h, $s1, $s1, 'عندي ظرف');

        $this->now('2026-12-20 14:00:00');                         // the halaqa started with the request unanswered
        $this->report($h, $this->rows([$s1, 'absent'], [$s2, 'present']));
        $this->assertSame('pending', $request->fresh()->status->value);

        // the teacher can no longer answer
        try {
            app(DecidePostponement::class)($request, $this->teacher, true);
            $this->fail('only the admin decides after the start');
        } catch (ValidationException) {
        }

        // brief 098: the pending request blocks that student's row only
        $this->now('2026-12-23 14:00:00');                         // 73 hours after the report
        $this->assertSame(1, app(AutoApproveReported::class)());
        $this->assertTrue($h->fresh()->isApproved());
        $this->assertNull(Attendance::where('student_id', $s1->id)->value('approved_at'), 'his row waits');
        $this->assertNotNull(Attendance::where('student_id', $s2->id)->value('approved_at'));
        try {
            app(ApproveHalaqa::class)($h, $this->admin);
            $this->fail('the admin has to decide first');
        } catch (ValidationException) {
        }

        app(DecidePostponement::class)($request, $this->admin, false);
        $this->assertSame(1, app(AutoApproveReported::class)());
        $this->assertNotNull(Attendance::where('student_id', $s1->id)->value('approved_at'));
        $this->assertTrue($h->fresh()->isFullyApproved());
    }

    public function test_the_first_present_attendance_makes_the_student_billable_once(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $this->report($this->halaqa($c, '2026-12-20 06:00:00', $b), $this->rows([$s1, 'present'], [$s2, 'absent']));

        $first = DB::table('council_student')->where('student_id', $s1->id)->value('billable_since');
        $this->assertSame('2026-12-20 09:00:00', $first, 'stored as UTC');
        $this->assertNull(DB::table('council_student')->where('student_id', $s2->id)->value('billable_since'));

        $this->now('2026-12-21 09:00:00');
        $this->report($this->halaqa($c, '2026-12-21 06:00:00', $b), $this->rows([$s1, 'present'], [$s2, 'present']));
        $this->assertSame($first, DB::table('council_student')->where('student_id', $s1->id)->value('billable_since'));
        $this->assertSame('2026-12-21 09:00:00', DB::table('council_student')->where('student_id', $s2->id)->value('billable_since'));
    }

    public function test_the_renewal_alert_fires_once_when_two_halaqas_are_left(): void
    {
        [$c, $b, [$s1]] = $this->setup2('group', 1);
        $b->update(['sessions_count' => 4]);
        for ($i = 1; $i <= 4; $i++) {
            $this->halaqa($c, "2026-12-1$i 06:00:00", $b);
        }

        $held = fn (int $day) => $this->report(Halaqa::where('scheduled_at', "2026-12-1$day 06:00:00")->firstOrFail(), $this->rows([$s1, 'present']));
        $held(1);
        $this->assertSame(0, app(RenewalAlerts::class)(), '3 left: too early');

        $held(2);                                                   // 2 left
        $this->assertSame(1, app(RenewalAlerts::class)());
        $this->assertEqualsCanonicalizing([$this->admin->id, $this->super->id, $this->teacher->id], Alert::where('type', Alert::RENEWAL)->pluck('user_id')->all());
        $this->assertNotNull($b->fresh()->renewal_alerted_at);

        $held(3);                                                   // 1 left: no second alert
        $this->assertSame(0, app(RenewalAlerts::class)());
        $this->assertSame(3, Alert::where('type', Alert::RENEWAL)->count());

        // making a new batch answers the alert
        $this->actingAs($this->admin)->post("/dashboard/councils/{$c->id}/batches", ['sessions_count' => 8])->assertRedirect();
        $this->assertSame(0, Alert::openFor($this->admin)->where('type', Alert::RENEWAL)->count());
    }

    public function test_the_last_held_halaqa_finishes_the_batch(): void
    {
        [$c, $b, [$s1]] = $this->setup2('group', 1);
        $b->update(['sessions_count' => 1]);
        $this->report($this->halaqa($c, '2026-12-20 06:00:00', $b), $this->rows([$s1, 'present']));

        $this->assertSame(BatchStatus::Finished, $b->fresh()->status);
    }

    /* ---------- the teacher's report and the audit ---------- */

    public function test_the_report_is_kept_per_student_with_the_ranges_and_incomplete_ranges_are_refused(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b);

        try {
            $this->report($h, $this->rows([$s1, 'present', ['new_from_surah' => 2, 'new_from_ayah' => 1]], [$s2, 'present']));
            $this->fail('half a range');
        } catch (ValidationException) {
        }
        $this->assertSame(0, Attendance::count());

        $this->report($h, $this->rows(
            [$s1, 'present', ['new_from_surah' => 2, 'new_from_ayah' => 1, 'new_to_surah' => 2, 'new_to_ayah' => 10, 'review_from_surah' => 1, 'review_from_ayah' => 1, 'review_to_surah' => 1, 'review_to_ayah' => 7, 'rating' => 'excellent', 'note' => 'ممتاز']],
            [$s2, 'absent', ['new_to_surah' => 5, 'rating' => 'good']],        // a range / rating on an absent student is dropped
        ));
        $a1 = Attendance::where('student_id', $s1->id)->firstOrFail();
        $this->assertSame([2, 1, 2, 10], [$a1->new_from_surah, $a1->new_from_ayah, $a1->new_to_surah, $a1->new_to_ayah]);
        $this->assertSame('excellent', $a1->rating->value);
        $a2 = Attendance::where('student_id', $s2->id)->firstOrFail();
        $this->assertNull($a2->new_to_surah);
        $this->assertNull($a2->rating);
    }

    public function test_the_report_must_cover_exactly_the_council_students(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $stranger = $this->student('غريب');
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b);

        foreach ([[[$s1, 'present']], [[$s1, 'present'], [$s2, 'present'], [$stranger, 'present']]] as $pairs) {
            try {
                $this->report($h, $this->rows(...$pairs));
                $this->fail('wrong students');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, Attendance::count());
    }

    public function test_a_future_halaqa_cannot_be_reported_and_an_approved_one_cannot_be_changed(): void
    {
        [$c, $b, [$s1]] = $this->setup2('group', 1);
        $future = $this->halaqa($c, '2026-12-21 06:00:00', $b);
        try {
            $this->report($future, $this->rows([$s1, 'present']));
            $this->fail('future');
        } catch (ValidationException) {
        }

        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b);
        $this->report($h, $this->rows([$s1, 'present']));
        app(ApproveHalaqa::class)($h, $this->admin);
        $this->expectException(ValidationException::class);
        $this->report($h, $this->rows([$s1, 'absent']));
    }

    public function test_every_admin_edit_of_the_teachers_report_is_audited_with_before_and_after_and_a_teachers_own_is_not(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b);
        $this->report($h, $this->rows([$s1, 'present', ['rating' => 'good']], [$s2, 'present']));
        $this->report($h, $this->rows([$s1, 'present', ['rating' => 'good']], [$s2, 'absent']));        // the teacher fixes his own report
        $this->assertSame(0, AuditLog::where('action', 'like', 'halaqa.%')->count());

        $this->actingAs($this->admin)->post("/dashboard/halaqas/{$h->id}/record", [
            'held' => 1, 'approve' => 0,
            'students' => [
                ['student_id' => $s1->id, 'status' => 'present', 'rating' => 'excellent'],
                ['student_id' => $s2->id, 'status' => 'absent'],
            ],
        ])->assertRedirect('/dashboard/halaqas');

        $log = AuditLog::where('action', 'halaqa.report_edited')->firstOrFail();
        $this->assertSame($this->admin->id, $log->actor_id);
        $this->assertSame($h->id, $log->subject_id);
        $this->assertSame('good', $log->before['attendances'][0]['rating']);
        $this->assertSame('excellent', $log->after['attendances'][0]['rating']);
        $this->assertFalse($h->fresh()->isApproved(), 'saving without approving leaves it in the queue');
    }

    /* ---------- the dashboard ---------- */

    public function test_the_new_dashboard_routes_need_a_sign_in(): void
    {
        foreach (['/dashboard/halaqas', '/dashboard/halaqas/1/record', '/dashboard/halaqas/1/teacher-absent'] as $path) {
            $this->get($path)->assertRedirect('/dashboard/login');
        }
        $this->post('/dashboard/halaqas/approve')->assertRedirect('/dashboard/login');
        $this->post('/dashboard/postponements/1/decide')->assertRedirect('/dashboard/login');
    }

    public function test_the_queue_approves_one_or_many_and_other_admins_get_404(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        [$h1, $h2, $h3] = [$this->halaqa($c, '2026-12-18 06:00:00', $b), $this->halaqa($c, '2026-12-19 06:00:00', $b), $this->halaqa($c, '2026-12-20 06:00:00', $b)];
        foreach ([$h1, $h2, $h3] as $h) {
            $this->report($h, $this->rows([$s1, 'present'], [$s2, 'present']));
        }
        $other = $this->admin('أدمن تاني');

        $this->actingAs($this->admin)->get('/dashboard/halaqas')->assertOk()->assertSee('مجلس الاختبار');
        $this->actingAs($other)->get('/dashboard/halaqas')->assertOk()->assertDontSee('مجلس الاختبار');
        $this->actingAs($other)->post("/dashboard/halaqas/{$h1->id}/approve")->assertNotFound();
        $this->actingAs($other)->get("/dashboard/halaqas/{$h1->id}/record")->assertNotFound();
        $this->actingAs($other)->post('/dashboard/halaqas/approve', ['ids' => [$h1->id]])->assertRedirect();
        $this->assertFalse($h1->fresh()->isApproved(), 'many: the other admin cannot touch it either');

        $this->actingAs($this->admin)->post("/dashboard/halaqas/{$h1->id}/approve")->assertRedirect();
        $this->assertTrue($h1->fresh()->isApproved());
        $this->actingAs($this->admin)->post('/dashboard/halaqas/approve', ['ids' => [$h2->id, $h3->id]])->assertRedirect();
        $this->assertSame(3, Halaqa::whereNotNull('approved_at')->count());
        $this->assertSame(3, TeacherLedgerEntry::count());
    }

    public function test_the_admin_marks_a_teacher_absent_from_the_dashboard_and_picks_the_makeup_in_the_teachers_zone(): void
    {
        [$c, $b] = $this->setup2();
        $h = $this->halaqa($c, '2026-12-20 06:00:00', $b);

        $this->actingAs($this->admin)->get("/dashboard/halaqas/{$h->id}/teacher-absent")->assertOk();
        $this->actingAs($this->admin)->post("/dashboard/halaqas/{$h->id}/teacher-absent", ['makeup_at' => '2026-12-27T18:00'])->assertRedirect();

        $makeup = Halaqa::where('is_makeup', true)->firstOrFail();
        $this->assertSame('2026-12-27 16:00:00', DB::table('halaqas')->where('id', $makeup->id)->value('scheduled_at'), '18:00 Cairo (the teacher) is 16:00 UTC');
        $this->assertSame('not_held', $h->fresh()->status->value);
    }

    public function test_the_admin_decides_a_request_from_the_dashboard(): void
    {
        [$c, $b, [$kid]] = $this->setup2('individual', 1);
        $h = $this->halaqa($c, '2026-12-20 15:00:00', $b);
        $request = app(RequestPostponement::class)($h, $kid, $kid, 'ظرف');

        $this->actingAs($this->admin)->post("/dashboard/postponements/{$request->id}/decide", ['decision' => 'accept'])->assertSessionHasErrors('new_scheduled_at');
        $this->actingAs($this->admin)->post("/dashboard/postponements/{$request->id}/decide", ['decision' => 'accept', 'new_scheduled_at' => '2026-12-24T20:00'])->assertRedirect();

        $this->assertSame('accepted', $request->fresh()->status->value);
        $this->assertSame('2026-12-24 18:00:00', DB::table('halaqas')->where('id', $request->fresh()->new_halaqa_id)->value('scheduled_at'));
    }

    public function test_the_home_shows_open_alerts_with_a_badge_and_each_person_sees_only_his_own(): void
    {
        [$c, $b] = $this->setup2();
        $this->halaqa($c, '2026-12-19 10:00:00', $b);
        app(AlertUnreported::class)();
        $other = $this->admin('أدمن تاني');

        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee('محتاج انتباهك')->assertSee('حلقة ماتقدمش عنها تقرير');
        $this->actingAs($other)->get('/dashboard')->assertOk()->assertDontSee('محتاج انتباهك');

        $alert = Alert::where('user_id', $this->admin->id)->firstOrFail();
        $this->actingAs($other)->post("/dashboard/alerts/{$alert->id}/read")->assertNotFound();
        $this->actingAs($this->admin)->post("/dashboard/alerts/{$alert->id}/read")->assertRedirect();
        $this->actingAs($this->admin)->get('/dashboard')->assertDontSee('محتاج انتباهك');
    }

    public function test_the_council_page_offers_the_halaqa_actions_to_its_admin_only(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $past = $this->halaqa($c, '2026-12-19 06:00:00', $b);
        $reported = $this->halaqa($c, '2026-12-20 06:00:00', $b);
        $this->report($reported, $this->rows([$s1, 'present'], [$s2, 'present']));

        $this->actingAs($this->admin)->get("/dashboard/councils/{$c->id}")->assertOk()
            ->assertSee(route('dashboard.halaqas.record', $past), false)
            ->assertSee(route('dashboard.halaqas.teacher-absent', $past), false)
            ->assertSee(route('dashboard.halaqas.approve', $reported), false);
    }

    public function test_every_halaqa_screen_renders_with_its_data(): void
    {
        [$c, $b, [$s1, $s2]] = $this->setup2();
        $old = $this->halaqa($c, '2026-12-18 06:00:00', $b);
        $this->report($old, $this->rows([$s1, 'present', ['new_from_surah' => 2, 'new_from_ayah' => 1, 'new_to_surah' => 2, 'new_to_ayah' => 30]], [$s2, 'present']));
        $next = $this->halaqa($c, '2026-12-19 06:00:00', $b);                       // unreported, "from" is pre-filled with 2:30
        $reported = $this->halaqa($c, '2026-12-20 06:00:00', $b);
        $this->report($reported, $this->rows([$s1, 'present'], [$s2, 'absent']));
        $coming = $this->halaqa($c, '2026-12-20 15:00:00', $b);
        app(RequestPostponement::class)($coming, $s1, $s1, 'ظرف عائلي');

        $a = $this->actingAs($this->admin);
        $a->get('/dashboard/halaqas')->assertOk()->assertSee('اعتماد');
        $a->get('/dashboard/halaqas?tab=unreported')->assertOk()->assertSee('سجّل الحلقة')->assertSee('المعلم غايب');
        $a->get('/dashboard/halaqas?tab=requests')->assertOk()->assertSee('ظرف عائلي');
        $a->get("/dashboard/halaqas/{$next->id}/record")->assertOk()->assertSee('value="30"', false)->assertSee($s1->name);
        $a->get("/dashboard/halaqas/{$reported->id}/record")->assertOk()->assertSee('تعديل التقرير');
        $a->get("/dashboard/halaqas/{$next->id}/teacher-absent")->assertOk();

        // an approved halaqa has no edit screen
        app(ApproveHalaqa::class)($old, $this->admin);
        $a->get("/dashboard/halaqas/{$old->id}/record")->assertForbidden();
    }

    public function test_jobs_are_registered_in_the_scheduler(): void
    {
        $commands = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => $e->command)->implode("\n");
        foreach (['halaqas:auto-approve', 'halaqas:alert-unreported', 'halaqas:escalate-postponements', 'halaqas:renewal-alerts'] as $name) {
            $this->assertStringContainsString($name, $commands);
        }
        $this->artisan('halaqas:auto-approve')->assertSuccessful();
        $this->artisan('halaqas:alert-unreported')->assertSuccessful();
        $this->artisan('halaqas:escalate-postponements')->assertSuccessful();
        $this->artisan('halaqas:renewal-alerts')->assertSuccessful();
    }
}
