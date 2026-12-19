<?php

namespace Tests\Feature;

use App\Actions\Councils\ConfirmBatch;
use App\Actions\Halaqas\MarkTeacherAbsent;
use App\Actions\Halaqas\MoveMakeupHalaqa;
use App\Actions\Halaqas\ReportHalaqa;
use App\Actions\Halaqas\RequestPostponement;
use App\Enums\BatchStatus;
use App\Enums\HalaqaStatus;
use App\Exceptions\TeacherTimeClash;
use App\Models\AuditLog;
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

/** brief 100: «المعلم غايب» is approved at once; a make-up that clashes with the teacher's other halaqa needs a confirmation */
class TeacherAbsentApprovalAndClashTest extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00', 'UTC'));
        $this->superAdmin();
        $this->admin = $this->admin('أدمن المعلم');
        $this->teacher = $this->teacher($this->admin, 'المعلم');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** a council with a confirmed batch of 4 weekly halaqas (19 Dec 16:00 UTC is behind us) */
    private function world(string $type = 'group', int $students = 2): array
    {
        $kids = array_map(fn ($i) => $this->student("طالب $i"), range(1, $students));
        $council = $this->council($this->teacher, $kids, $type);
        $batch = $council->batches()->create(['sessions_count' => 4, 'status' => BatchStatus::Pending]);
        app(ConfirmBatch::class)($batch, $this->admin);

        return [$council, $kids, $council->halaqas()->orderBy('scheduled_at')->get()];
    }

    /** another halaqa of the same teacher, in a second council */
    private function otherHalaqa(string $utc, string $status = 'scheduled', int $minutes = 60): Halaqa
    {
        $other = $this->council($this->teacher, [$this->student('طالب تاني')]);

        return Halaqa::create(['council_id' => $other->id, 'scheduled_at' => Carbon::parse($utc, 'UTC'), 'duration_minutes' => $minutes, 'status' => $status]);
    }

    private function stored(Halaqa $h): string
    {
        return DB::table('halaqas')->where('id', $h->id)->value('scheduled_at');
    }

    public function test_teacher_absent_is_approved_at_once_by_the_admin_and_pays_nothing(): void
    {
        [, , $hs] = $this->world();

        app(MarkTeacherAbsent::class)($hs[0], $this->admin);

        $h = $hs[0]->fresh();
        $this->assertTrue($h->isApproved());
        $this->assertSame($this->admin->id, $h->approved_by);
        $this->assertFalse((bool) $h->auto_approved);
        $this->assertTrue($h->isFullyApproved());
        $this->assertSame(0, TeacherLedgerEntry::count());
        $this->assertFalse(Halaqa::awaitingApproval()->whereKey($h->id)->exists(), 'it is not in «مستنية الاعتماد»');
        $this->assertTrue(AuditLog::where('action', 'halaqa.approved')->where('subject_id', $h->id)->exists());
    }

    public function test_a_student_with_a_pending_request_waits_alone(): void
    {
        [, [$s1], $hs] = $this->world();
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'UTC'));
        app(RequestPostponement::class)($hs[0], $s1, $s1, 'ظرف');
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00', 'UTC'));

        app(MarkTeacherAbsent::class)($hs[0], $this->admin);

        $h = $hs[0]->fresh();
        // same rules as a normal approval of a not-held halaqa (no attendance rows exist for it): the other student lets it through
        $this->assertTrue($h->isApproved());
        $this->assertSame($this->admin->id, $h->approved_by);
        $this->assertSame([$s1->id], $h->pendingStudentIds(), 'his request is still pending and untouched');
        $this->assertSame(0, $h->attendances()->count());
    }

    public function test_if_approval_is_refused_everything_is_rolled_back(): void
    {
        [, [$kid], $hs] = $this->world('individual', 1);
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'UTC'));
        app(RequestPostponement::class)($hs[0], $kid, $kid, 'ظرف');
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00', 'UTC'));
        $makeups = Halaqa::where('is_makeup', true)->count();

        try {
            app(MarkTeacherAbsent::class)($hs[0], $this->admin, Carbon::parse('2026-12-30 14:00:00', 'UTC'));
            $this->fail('the only student has a pending request: approval is refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('halaqa', $e->errors());
        }

        $h = $hs[0]->fresh();
        $this->assertSame(HalaqaStatus::Scheduled, $h->status);
        $this->assertNull($h->reported_at);
        $this->assertFalse($h->isApproved());
        $this->assertSame($makeups, Halaqa::where('is_makeup', true)->count());
        $this->assertFalse(AuditLog::where('action', 'halaqa.teacher_absent')->exists());

        // from the dashboard the admin sees the message
        $this->actingAs($this->admin)->post("/dashboard/halaqas/{$hs[0]->id}/teacher-absent", ['makeup_at' => ''])->assertSessionHasErrors('halaqa');
    }

    public function test_a_makeup_with_no_clash_is_saved(): void
    {
        [, , $hs] = $this->world();
        app(ReportHalaqa::class)($hs[0], $this->teacher, false, [], 'teacher');
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $this->otherHalaqa('2026-12-30 18:00:00');      // far from 14:00

        app(MoveMakeupHalaqa::class)($makeup, $this->admin, Carbon::parse('2026-12-30 14:00:00', 'UTC'));

        $this->assertSame('2026-12-30 14:00:00', $this->stored($makeup));
        $this->assertArrayNotHasKey('clash_confirmed', AuditLog::where('action', 'halaqa.makeup_moved')->sole()->after);
    }

    public function test_a_clash_is_refused_without_confirmation_and_lists_the_clashing_halaqa(): void
    {
        [, , $hs] = $this->world();
        app(ReportHalaqa::class)($hs[0], $this->teacher, false, [], 'teacher');
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $before = $this->stored($makeup);
        $other = $this->otherHalaqa('2026-12-30 13:30:00');      // 13:30–14:30 overlaps 14:00

        try {
            app(MoveMakeupHalaqa::class)($makeup, $this->admin, Carbon::parse('2026-12-30 14:00:00', 'UTC'));
            $this->fail('a clash needs confirmation');
        } catch (TeacherTimeClash $e) {
            $this->assertSame([$other->id], $e->clashes->pluck('id')->all());
        }

        $this->assertSame($before, $this->stored($makeup));
        $this->assertFalse(AuditLog::where('action', 'halaqa.makeup_moved')->exists());

        // the dashboard shows the warning and the checkbox, and saves nothing
        $page = "/dashboard/halaqas/{$makeup->id}";
        $this->actingAs($this->admin)->from("$page/makeup")->post("$page/makeup", ['makeup_at' => '2026-12-30T16:00'])   // 16:00 Cairo = 14:00 UTC
            ->assertRedirect("$page/makeup")->assertSessionHas('clashes')->assertSessionHasErrors('makeup_at');
        $this->assertSame($before, $this->stored($makeup));
        $this->actingAs($this->admin)->withSession(['clashes' => ['x']])->get("$page/makeup")->assertSee('كمّل رغم التعارض');
    }

    public function test_a_clash_with_confirmation_saves_and_the_audit_log_has_the_flag(): void
    {
        [, , $hs] = $this->world();
        app(ReportHalaqa::class)($hs[0], $this->teacher, false, [], 'teacher');
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $other = $this->otherHalaqa('2026-12-30 14:30:00');

        app(MoveMakeupHalaqa::class)($makeup, $this->admin, Carbon::parse('2026-12-30 14:00:00', 'UTC'), true);

        $this->assertSame('2026-12-30 14:00:00', $this->stored($makeup));
        $after = AuditLog::where('action', 'halaqa.makeup_moved')->sole()->after;
        $this->assertTrue($after['clash_confirmed']);
        $this->assertSame([$other->id], $after['clash_halaqa_ids']);
    }

    public function test_the_dashboard_form_continues_with_the_checkbox(): void
    {
        [, , $hs] = $this->world();
        $other = $this->otherHalaqa('2026-12-30 14:00:00');

        $url = "/dashboard/halaqas/{$hs[0]->id}/teacher-absent";
        $this->actingAs($this->admin)->post($url, ['makeup_at' => '2026-12-30T16:00'])->assertSessionHasErrors('makeup_at');
        $this->assertSame(HalaqaStatus::Scheduled, $hs[0]->fresh()->status, 'refused: nothing saved');

        $this->actingAs($this->admin)->post($url, ['makeup_at' => '2026-12-30T16:00', 'confirm_clash' => '1'])->assertRedirect();
        $this->assertSame(HalaqaStatus::NotHeld, $hs[0]->fresh()->status);
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $this->assertSame('2026-12-30 14:00:00', $this->stored($makeup));
        $this->assertSame([$other->id], AuditLog::where('action', 'halaqa.makeup_moved')->sole()->after['clash_halaqa_ids']);
    }

    public function test_a_cancelled_halaqa_is_not_a_clash(): void
    {
        [, , $hs] = $this->world();
        app(ReportHalaqa::class)($hs[0], $this->teacher, false, [], 'teacher');
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $this->otherHalaqa('2026-12-30 14:00:00', 'cancelled');

        app(MoveMakeupHalaqa::class)($makeup, $this->admin, Carbon::parse('2026-12-30 14:00:00', 'UTC'));

        $this->assertSame('2026-12-30 14:00:00', $this->stored($makeup));
    }

    public function test_a_not_held_halaqa_is_not_a_clash(): void
    {
        [, , $hs] = $this->world();
        app(ReportHalaqa::class)($hs[0], $this->teacher, false, [], 'teacher');
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $this->otherHalaqa('2026-12-30 14:00:00', 'not_held');

        app(MoveMakeupHalaqa::class)($makeup, $this->admin, Carbon::parse('2026-12-30 14:00:00', 'UTC'));

        $this->assertSame('2026-12-30 14:00:00', $this->stored($makeup));
    }

    public function test_a_postponed_halaqa_is_not_a_clash(): void
    {
        [, , $hs] = $this->world();
        app(ReportHalaqa::class)($hs[0], $this->teacher, false, [], 'teacher');
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $this->otherHalaqa('2026-12-30 14:00:00', 'postponed');

        app(MoveMakeupHalaqa::class)($makeup, $this->admin, Carbon::parse('2026-12-30 14:00:00', 'UTC'));

        $this->assertSame('2026-12-30 14:00:00', $this->stored($makeup));
    }

    public function test_a_held_halaqa_is_a_clash(): void
    {
        [, , $hs] = $this->world();
        app(ReportHalaqa::class)($hs[0], $this->teacher, false, [], 'teacher');
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $other = $this->otherHalaqa('2026-12-30 14:00:00', 'held');

        try {
            app(MoveMakeupHalaqa::class)($makeup, $this->admin, Carbon::parse('2026-12-30 14:00:00', 'UTC'));
            $this->fail('a held halaqa is a clash');
        } catch (TeacherTimeClash $e) {
            $this->assertSame([$other->id], $e->clashes->pluck('id')->all());
        }
    }

    public function test_back_to_back_halaqas_do_not_clash(): void
    {
        [, , $hs] = $this->world();
        app(ReportHalaqa::class)($hs[0], $this->teacher, false, [], 'teacher');
        $makeup = Halaqa::where('makeup_of_id', $hs[0]->id)->sole();
        $this->otherHalaqa('2026-12-30 13:00:00', 'scheduled', 60);      // ends exactly at 14:00

        app(MoveMakeupHalaqa::class)($makeup, $this->admin, Carbon::parse('2026-12-30 14:00:00', 'UTC'));

        $this->assertSame('2026-12-30 14:00:00', $this->stored($makeup));
    }
}
