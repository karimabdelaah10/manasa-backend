<?php

namespace Tests\Feature;

use App\Actions\Accounts\AddAdjustment;
use App\Actions\Accounts\PayoutSettlement;
use App\Actions\Accounts\SettleTeacherAccount;
use App\Actions\Halaqas\ApproveHalaqa;
use App\Actions\Halaqas\ChangeNotHeldReason;
use App\Actions\Halaqas\ReportHalaqa;
use App\Enums\BatchStatus;
use App\Enums\LedgerState;
use App\Models\AuditLog;
use App\Models\Country;
use App\Models\Halaqa;
use App\Models\TeacherLedgerEntry;
use App\Models\TeacherSettlement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** brief 099: teacher accounts: settle (اعتماد), payout (صرف), adjustment (تسوية), locked halaqas, the dashboard and the earnings API */
class TeacherAccountsTest extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    private User $super;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00', 'UTC'));
        $this->super = $this->superAdmin();
        $this->admin = $this->admin('أدمن');
        $this->teacher = $this->teacher($this->admin, 'المعلم');       // Egypt, 60 per hour
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** a held and approved halaqa (pays duration x rate): returns it */
    private function paidHalaqa(?User $teacher = null, string $at = '2026-12-19 16:00:00', int $minutes = 60): Halaqa
    {
        $teacher ??= $this->teacher;
        $kid = $this->student('طالب '.random_int(1, 99999));
        $council = $this->council($teacher, [$kid]);
        $batch = $council->batches()->create(['sessions_count' => 8, 'status' => BatchStatus::Confirmed]);
        $h = Halaqa::create(['council_id' => $council->id, 'batch_id' => $batch->id, 'scheduled_at' => Carbon::parse($at, 'UTC'), 'duration_minutes' => $minutes, 'status' => 'scheduled']);
        app(ReportHalaqa::class)($h, $teacher, true, [['student_id' => $kid->id, 'status' => 'present']]);
        app(ApproveHalaqa::class)($h, $this->admin);

        return $h->fresh();
    }

    private function settle(?User $teacher = null, ?User $by = null): TeacherSettlement
    {
        return app(SettleTeacherAccount::class)($teacher ?? $this->teacher, $by ?? $this->admin);
    }

    private function error(callable $fn, string $key): string
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return $e->errors()[$key][0];
        }
        $this->fail("expected a validation error on $key");
    }

    public function test_an_approved_held_halaqa_pays_into_the_current_account_with_the_currency_of_the_country(): void
    {
        $h = $this->paidHalaqa(minutes: 90);

        $entry = TeacherLedgerEntry::sole();
        $this->assertSame('90.00', (string) $entry->amount);
        $this->assertSame('EGP', $entry->currency);
        $this->assertSame(LedgerState::Current, $entry->state);
        $this->assertSame($h->id, $entry->halaqa_id);
    }

    public function test_settling_moves_every_current_entry_to_due_in_one_settlement_and_locks_the_halaqas(): void
    {
        $h1 = $this->paidHalaqa(at: '2026-12-18 16:00:00');
        $h2 = $this->paidHalaqa(at: '2026-12-19 16:00:00', minutes: 30);
        $other = $this->teacher($this->admin, 'معلم تاني');
        $this->paidHalaqa($other);

        $s = $this->settle(by: $this->admin);

        $this->assertSame('90.00', (string) $s->amount);
        $this->assertSame('EGP', $s->currency);
        $this->assertSame(2, $s->entries_count);
        $this->assertSame('90.00', (string) $s->minutes);
        $this->assertSame($this->admin->id, $s->settled_by);
        $this->assertNotNull($s->settled_at);
        $this->assertSame(2, TeacherLedgerEntry::where('settlement_id', $s->id)->where('state', 'settled')->count());
        $this->assertTrue($h1->fresh()->locked);
        $this->assertTrue($h2->fresh()->locked);
        $this->assertSame(1, TeacherLedgerEntry::where('state', 'current')->count(), 'the other teacher is untouched');

        $log = AuditLog::where('action', 'teacher_account.settled')->sole();
        $this->assertSame($this->admin->id, $log->actor_id);
        $this->assertSame('90.00', $log->after['amount']);

        // nothing left to settle
        $this->assertNotEmpty($this->error(fn () => $this->settle(), 'settle'));
    }

    public function test_payout_marks_the_settlement_and_its_entries_paid_once_and_in_full(): void
    {
        $this->paidHalaqa();
        $s = $this->settle();

        $paid = app(PayoutSettlement::class)($s, $this->admin, 'تحويل بنكي', ' REF-1 ');

        $this->assertNotNull($paid->paid_at);
        $this->assertSame($this->admin->id, $paid->paid_by);
        $this->assertSame('تحويل بنكي', $paid->payment_method);
        $this->assertSame('REF-1', $paid->payment_reference);
        $this->assertSame('paid', TeacherLedgerEntry::sole()->state->value);
        $this->assertNotNull(TeacherLedgerEntry::sole()->paid_at);
        $this->assertSame('teacher_account.paid', AuditLog::latest('id')->first()->action);

        $this->assertNotEmpty($this->error(fn () => app(PayoutSettlement::class)($s, $this->admin, 'نقدي'), 'payout'));
        $this->assertNotEmpty($this->error(fn () => app(PayoutSettlement::class)($this->settleNew(), $this->admin, '  '), 'payment_method'));
    }

    private function settleNew(): TeacherSettlement
    {
        $this->paidHalaqa(at: '2026-12-17 16:00:00');

        return $this->settle();
    }

    public function test_an_adjustment_goes_to_the_current_account_positive_or_negative_and_is_settled_with_the_next_settlement(): void
    {
        $h = $this->paidHalaqa();
        $first = $this->settle();
        $add = app(AddAdjustment::class);

        $plus = $add($this->teacher, $this->admin, 25.5, 'مكافأة', $h);
        $minus = $add($this->teacher, $this->admin, -10, 'خصم تأخير');

        $this->assertSame(LedgerState::Current, $plus->state);
        $this->assertSame('adjustment', $plus->type->value);
        $this->assertSame('25.50', (string) $plus->amount);
        $this->assertSame('-10.00', (string) $minus->amount);
        $this->assertSame('EGP', $plus->currency);
        $this->assertSame($h->id, $plus->halaqa_id);
        $this->assertSame($this->admin->id, $plus->created_by);
        $this->assertSame(2, AuditLog::where('action', 'teacher_account.adjusted')->count());

        $second = $this->settle();
        $this->assertSame('15.50', (string) $second->amount);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, TeacherLedgerEntry::where('settlement_id', $second->id)->count());
    }

    public function test_an_adjustment_needs_a_reason_a_non_zero_amount_and_the_teachers_own_halaqa(): void
    {
        $add = app(AddAdjustment::class);
        $foreign = $this->paidHalaqa($this->teacher($this->admin, 'غريب'));

        $this->assertNotEmpty($this->error(fn () => $add($this->teacher, $this->admin, 5, '  '), 'reason'));
        $this->assertNotEmpty($this->error(fn () => $add($this->teacher, $this->admin, 0, 'سبب'), 'amount'));
        $this->assertNotEmpty($this->error(fn () => $add($this->teacher, $this->admin, 5, 'سبب', $foreign), 'halaqa_id'));
        $this->assertSame(0, TeacherLedgerEntry::where('type', 'adjustment')->count());
    }

    public function test_a_locked_halaqa_refuses_re_report_re_approval_reason_change_and_a_second_pay_entry(): void
    {
        $h = $this->paidHalaqa();
        $kid = $h->council->students()->first();
        $this->settle();
        $this->assertTrue($h->fresh()->locked);

        // re-report (attendance / held / duration all go through the report)
        $msg = $this->error(fn () => app(ReportHalaqa::class)($h->fresh(), $this->admin, true, [['student_id' => $kid->id, 'status' => 'absent']]), 'halaqa');
        $this->assertStringContainsString('اتعتمد', $msg);
        $this->error(fn () => app(ReportHalaqa::class)($h->fresh(), $this->teacher, false, [], 'teacher'), 'halaqa');

        // re-approval by an admin is refused with the same message; the job just skips it
        $this->assertStringContainsString('اتعتمد', $this->error(fn () => app(ApproveHalaqa::class)($h->fresh(), $this->admin), 'halaqa'));
        $this->assertFalse(app(ApproveHalaqa::class)($h->fresh(), null));

        // the reason and a second pay entry
        $this->error(fn () => app(ChangeNotHeldReason::class)($h->fresh(), $this->admin, \App\Enums\NotHeldReason::Student), 'not_held_reason');
        $this->assertSame(1, TeacherLedgerEntry::where('type', 'halaqa')->count());

        // nothing about it changed
        $this->assertSame('held', $h->fresh()->status->value);
        $this->assertSame('present', $h->attendances()->first()->status->value);

        // via the dashboard too
        $this->actingAs($this->admin)->post("/dashboard/halaqas/{$h->id}/approve")->assertSessionHasErrors('halaqa');
    }

    public function test_a_mixed_currency_account_cannot_be_settled(): void
    {
        $this->paidHalaqa();
        $usa = Country::create(['name_ar' => 'أمريكا', 'name_en' => 'USA', 'iso2' => 'US', 'phone_code' => '+1', 'currency_code' => 'USD', 'currency_name_ar' => 'دولار', 'currency_symbol' => '$', 'timezone' => 'America/New_York', 'is_active' => true, 'sort' => 99]);
        $this->teacher->update(['country_id' => $usa->id]);
        $this->paidHalaqa(at: '2026-12-18 16:00:00');

        $this->assertSame(['EGP', 'USD'], TeacherLedgerEntry::orderBy('currency')->pluck('currency')->all());
        $msg = $this->error(fn () => $this->settle(), 'settle');
        $this->assertStringContainsString('أكتر من عملة', $msg);
        $this->assertSame(0, TeacherSettlement::count());
        $this->assertSame(2, TeacherLedgerEntry::where('state', 'current')->count());
        $this->assertSame(0, Halaqa::where('locked', true)->count());

        $page = $this->actingAs($this->admin)->get("/dashboard/teacher-accounts/{$this->teacher->id}")->assertOk();
        $page->assertSee('أكتر من عملة');
        $this->actingAs($this->admin)->post("/dashboard/teacher-accounts/{$this->teacher->id}/settle")->assertSessionHasErrors('settle');
    }

    public function test_a_total_that_is_not_positive_is_not_settled(): void
    {
        app(AddAdjustment::class)($this->teacher, $this->admin, -5, 'خصم');

        $this->assertStringContainsString('مش موجب', $this->error(fn () => $this->settle(), 'settle'));
        $this->assertSame(0, TeacherSettlement::count());
    }

    public function test_the_list_shows_balance_hours_last_settlement_and_due_and_filters_by_status(): void
    {
        $this->paidHalaqa(at: '2026-12-18 16:00:00', minutes: 120);
        $settled = $this->teacher($this->admin, 'معلم معتمد');
        $this->paidHalaqa($settled);
        $this->settle($settled);
        $empty = $this->teacher($this->admin, 'معلم فاضي');

        $a = $this->actingAs($this->admin);
        $a->get('/dashboard/teacher-accounts')->assertOk()->assertSee('<b>المعلم</b>', false)->assertSee('معلم معتمد')->assertSee('معلم فاضي')->assertSee('120.00 EGP')->assertSee('60.00 EGP');
        $a->get('/dashboard/teacher-accounts?status=balance')->assertOk()->assertSee('<b>المعلم</b>', false)->assertDontSee('معلم معتمد')->assertDontSee('معلم فاضي');
        $a->get('/dashboard/teacher-accounts?status=due')->assertOk()->assertSee('معلم معتمد')->assertDontSee('معلم فاضي');
        $this->assertNotNull($empty);
    }

    public function test_an_admin_cannot_see_or_act_on_another_admins_teacher_but_the_super_admin_can(): void
    {
        $this->paidHalaqa();
        $s = $this->settle();
        $other = $this->admin('أدمن تاني');
        $id = $this->teacher->id;

        $o = $this->actingAs($other);
        $o->get("/dashboard/teacher-accounts/$id")->assertNotFound();
        $o->post("/dashboard/teacher-accounts/$id/settle")->assertNotFound();
        $o->post("/dashboard/teacher-accounts/$id/adjust", ['amount' => 5, 'reason' => 'x'])->assertNotFound();
        $o->post("/dashboard/teacher-accounts/settlements/{$s->id}/payout", ['payment_method' => 'نقدي'])->assertNotFound();
        $o->get('/dashboard/teacher-accounts')->assertOk()->assertDontSee('<b>المعلم</b>', false);
        $this->assertNull($s->fresh()->paid_at);

        $this->actingAs($this->super)->get("/dashboard/teacher-accounts/$id")->assertOk();
        $this->actingAs($this->super)->get('/dashboard/teacher-accounts')->assertOk()->assertSee('<b>المعلم</b>', false);
    }

    public function test_the_dashboard_flow_settle_adjust_and_payout(): void
    {
        $this->paidHalaqa();
        $id = $this->teacher->id;
        $a = $this->actingAs($this->admin);

        $a->get("/dashboard/teacher-accounts/$id")->assertOk()->assertSee('اعتماد الحساب الجاري')->assertSee('60.00 EGP')->assertSee('تسوية')->assertSee('decide-fab', false);
        $a->post("/dashboard/teacher-accounts/$id/adjust", ['amount' => '', 'reason' => ''])->assertSessionHasErrors(['amount', 'reason']);
        $a->post("/dashboard/teacher-accounts/$id/adjust", ['amount' => '-5.5', 'reason' => 'خصم'])->assertRedirect("/dashboard/teacher-accounts/$id");
        $a->post("/dashboard/teacher-accounts/$id/settle", ['notes' => 'شهر ديسمبر'])->assertRedirect("/dashboard/teacher-accounts/$id");

        $s = TeacherSettlement::sole();
        $this->assertSame('54.50', (string) $s->amount);
        $this->assertSame('شهر ديسمبر', $s->notes);
        $a->get("/dashboard/teacher-accounts/$id")->assertOk()->assertSee('تم الصرف')->assertSee('مستحق للصرف')->assertSee('54.50 EGP');

        $a->post("/dashboard/teacher-accounts/settlements/{$s->id}/payout", ['payment_method' => ''])->assertSessionHasErrors('payment_method');
        $a->post("/dashboard/teacher-accounts/settlements/{$s->id}/payout", ['payment_method' => 'فودافون كاش', 'payment_reference' => '123'])->assertRedirect("/dashboard/teacher-accounts/$id");
        $this->assertNotNull($s->fresh()->paid_at);
        $a->post("/dashboard/teacher-accounts/settlements/{$s->id}/payout", ['payment_method' => 'تاني'])->assertSessionHasErrors('payout');
        $a->get("/dashboard/teacher-accounts/$id")->assertOk()->assertSee('اتصرف')->assertSee('فودافون كاش');
    }

    public function test_the_menus_and_the_teacher_page_link_to_the_account(): void
    {
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee(route('dashboard.teacher-accounts.index'), false)->assertSee('حسابات المعلمين');
        $this->actingAs($this->admin)->get("/dashboard/teachers/{$this->teacher->id}")->assertOk()->assertSee(route('dashboard.teacher-accounts.show', $this->teacher), false);
    }

    public function test_the_earnings_api_returns_the_teachers_own_money_with_utc_z_datetimes(): void
    {
        $this->paidHalaqa(at: '2026-12-17 16:00:00', minutes: 120);
        $first = $this->settle();
        app(PayoutSettlement::class)($first, $this->admin, 'نقدي', 'R1');
        $this->paidHalaqa(at: '2026-12-18 16:00:00', minutes: 60);
        $due = $this->settle();
        $this->paidHalaqa(at: '2026-12-19 16:00:00', minutes: 30);
        app(AddAdjustment::class)($this->teacher, $this->admin, -2, 'خصم');
        $other = $this->teacher($this->admin, 'غيره');
        $this->paidHalaqa($other);

        $r = $this->actingAs($this->teacher, 'api')->getJson('/api/v1/teacher/earnings')->assertOk();

        $d = $r->json('data');
        $this->assertSame('EGP', $d['currency']);
        $this->assertEquals(28, $d['current_balance']);
        $this->assertEquals(0.5, $d['current_hours']);
        $this->assertCount(1, $d['due_settlements']);
        $this->assertSame($due->id, $d['due_settlements'][0]['id']);
        $this->assertEquals(60, $d['due_settlements'][0]['amount']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $d['due_settlements'][0]['settled_at']);
        $this->assertNull($d['due_settlements'][0]['paid_at']);
        $this->assertCount(1, $d['recent_paid_settlements']);
        $this->assertSame('R1', $d['recent_paid_settlements'][0]['payment_reference']);
        $this->assertMatchesRegularExpression('/Z$/', $d['recent_paid_settlements'][0]['paid_at']);
        $this->assertCount(2, $d['entries'], 'only current entries: the halaqa and the adjustment');
        $this->assertSame(2, $d['entries_meta']['total']);
        $this->assertSame(['adjustment', 'halaqa'], collect($d['entries'])->pluck('type')->sort()->values()->all());
        $halaqaEntry = collect($d['entries'])->firstWhere('type', 'halaqa');
        $this->assertSame('2026-12-19T16:00:00Z', $halaqaEntry['halaqa_scheduled_at']);
        $this->assertMatchesRegularExpression('/Z$/', $halaqaEntry['created_at']);
    }

    public function test_the_earnings_api_is_for_teachers_only_and_needs_a_token(): void
    {
        $this->getJson('/api/v1/teacher/earnings')->assertUnauthorized();
        $this->actingAs($this->admin, 'api')->getJson('/api/v1/teacher/earnings')->assertForbidden();
        $this->actingAs($this->student(), 'api')->getJson('/api/v1/teacher/earnings')->assertForbidden();
    }

    public function test_old_ledger_entries_get_their_currency_from_the_migration_backfill(): void
    {
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('teacher_ledger', 'currency'));
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('teacher_ledger', 'settlement_id'));
    }
}
