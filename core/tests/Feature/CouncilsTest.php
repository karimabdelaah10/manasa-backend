<?php

namespace Tests\Feature;

use App\Enums\BatchStatus;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Council;
use App\Models\Country;
use App\Models\Halaqa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** councils and batches (brief 097, part A) */
class CouncilsTest extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
        Carbon::setTestNow('2026-12-16 10:00:00');   // a Wednesday
    }

    private function payload(int $teacherId, array $studentIds, array $over = []): array
    {
        return array_replace([
            'teacher_id' => $teacherId, 'type' => 'group', 'name' => 'مجلس الفجر', 'starts_at' => '2026-12-19',
            'slots' => [['day' => 6, 'time' => '18:00', 'duration' => 60]], 'student_ids' => $studentIds,
        ], $over);
    }

    /** the stored (UTC) times of a council's halaqas, as the database holds them */
    private function stored(Council $c): array
    {
        return DB::table('halaqas')->where('council_id', $c->id)->orderBy('scheduled_at')->pluck('scheduled_at')->all();
    }

    public function test_signed_out_visitors_are_redirected(): void
    {
        $this->get('/dashboard/councils')->assertRedirect('/dashboard/login');
        $this->get('/dashboard/councils/create')->assertRedirect('/dashboard/login');
        $this->post('/dashboard/councils')->assertRedirect('/dashboard/login');
    }

    public function test_the_admin_of_the_teacher_can_create_a_council_another_admin_cannot_and_the_super_admin_can(): void
    {
        [$a, $b] = [$this->admin('أدمن أ'), $this->admin('أدمن ب')];
        $teacher = $this->teacher($a);
        $kid = $this->student();

        $this->actingAs($a)->post('/dashboard/councils', $this->payload($teacher->id, [$kid->id]))->assertRedirect();
        $council = Council::firstOrFail();
        $this->assertSame($a->id, $council->created_by);
        $this->assertSame($teacher->id, $council->teacher_id);

        // the other admin: cannot see it, cannot create one for that teacher
        $this->actingAs($b)->get("/dashboard/councils/{$council->id}")->assertNotFound();
        $this->actingAs($b)->post("/dashboard/councils/{$council->id}/students", ['student_id' => $this->student('تاني')->id])->assertNotFound();
        $this->actingAs($b)->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 4])->assertNotFound();
        $this->actingAs($b)->put("/dashboard/councils/{$council->id}/slots", ['slots' => [['day' => 1, 'time' => '10:00', 'duration' => 30]]])->assertNotFound();
        $this->actingAs($b)->post('/dashboard/councils', $this->payload($teacher->id, [$this->student('ثالث')->id]))->assertSessionHasErrors('teacher_id');
        $this->assertSame(1, Council::count());

        // the list shows each admin only his own
        $this->actingAs($a)->get('/dashboard/councils')->assertOk()->assertSee('مجلس الفجر');
        $this->actingAs($b)->get('/dashboard/councils')->assertOk()->assertDontSee('مجلس الفجر');

        // the super admin sees and creates for anyone
        $this->actingAs($this->superAdmin())->get("/dashboard/councils/{$council->id}")->assertOk();
        $this->actingAs($this->superAdmin())->post('/dashboard/councils', $this->payload($teacher->id, [$this->student('رابع')->id], ['name' => 'مجلس السوبر']))->assertRedirect();
        $this->assertSame(2, Council::count());
    }

    public function test_after_a_teacher_moves_to_another_admin_only_the_new_admin_manages_his_councils(): void
    {
        [$a, $b] = [$this->admin(), $this->admin()];
        $teacher = $this->teacher($a);
        $council = $this->council($teacher, [$this->student()]);

        \App\Models\AdminTeacherAssignment::where('teacher_id', $teacher->id)->update(['ends_at' => now()]);
        \App\Models\AdminTeacherAssignment::create(['admin_id' => $b->id, 'teacher_id' => $teacher->id, 'starts_at' => now()]);

        $this->actingAs($a)->get("/dashboard/councils/{$council->id}")->assertNotFound();
        $this->actingAs($b)->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 4])->assertRedirect();
    }

    public function test_an_individual_council_takes_exactly_one_student(): void
    {
        $sa = $this->superAdmin();
        $teacher = $this->teacher();
        [$s1, $s2] = [$this->student('أول'), $this->student('تاني')];

        $this->actingAs($sa)->post('/dashboard/councils', $this->payload($teacher->id, [$s1->id, $s2->id], ['type' => 'individual']))
            ->assertSessionHasErrors('student_ids');
        $this->assertSame(0, Council::count());

        $this->actingAs($sa)->post('/dashboard/councils', $this->payload($teacher->id, [$s1->id], ['type' => 'individual']))->assertRedirect();
        $council = Council::firstOrFail();

        // adding a second student to the individual council is refused
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/students", ['student_id' => $s2->id])->assertSessionHasErrors('student_id');
        $this->assertSame(1, $council->students()->count());
    }

    public function test_a_group_council_takes_more_students_but_never_the_same_one_twice(): void
    {
        $sa = $this->superAdmin();
        $teacher = $this->teacher();
        [$s1, $s2] = [$this->student('أول'), $this->student('تاني')];
        $council = $this->council($teacher, [$s1]);

        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/students", ['student_id' => $s2->id])->assertRedirect();
        $this->assertSame(2, $council->students()->count());
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/students", ['student_id' => $s2->id])->assertSessionHasErrors('student_id');
        $this->assertSame(2, $council->students()->count());
    }

    public function test_confirming_a_batch_generates_exactly_n_halaqas_on_the_right_days_in_utc(): void
    {
        $teacher = $this->teacher();     // Egypt: Africa/Cairo, UTC+2 in December
        $council = $this->council($teacher, [$this->student()], 'group', [
            ['day' => 6, 'time' => '18:00', 'duration' => 60],     // Saturday
            ['day' => 1, 'time' => '20:30', 'duration' => 45],     // Monday
        ], '2026-12-19');
        $sa = $this->superAdmin();

        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 5])->assertRedirect();
        $batch = Batch::firstOrFail();
        $this->assertSame(BatchStatus::Pending, $batch->status);
        $this->assertSame(0, Halaqa::count(), 'a pending batch generates nothing');

        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches/{$batch->id}/confirm")->assertRedirect();

        $this->assertSame(5, Halaqa::count());
        $this->assertSame([
            '2026-12-19 16:00:00', '2026-12-21 18:30:00', '2026-12-26 16:00:00', '2026-12-28 18:30:00', '2027-01-02 16:00:00',
        ], $this->stored($council));
        $this->assertSame([60, 45, 60, 45, 60], Halaqa::orderBy('scheduled_at')->pluck('duration_minutes')->all());
        $this->assertSame(['scheduled'], Halaqa::pluck('status')->map->value->unique()->all());
        $this->assertSame([$batch->id], Halaqa::pluck('batch_id')->unique()->all());
        $this->assertSame(BatchStatus::Confirmed, $batch->fresh()->status);

        // confirming again does nothing more
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches/{$batch->id}/confirm")->assertNotFound();
        $this->assertSame(5, Halaqa::count());

        // the next batch continues the day after the last halaqa (Sunday 3 Jan) on the same slots
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 3]);
        $second = Batch::latest('id')->firstOrFail();
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches/{$second->id}/confirm");
        $this->assertSame(8, Halaqa::count());
        $this->assertSame(['2027-01-04 18:30:00', '2027-01-09 16:00:00', '2027-01-11 18:30:00'], array_slice($this->stored($council), 5));
    }

    public function test_slots_are_entered_in_the_teachers_zone_and_shown_in_the_viewers_zone(): void
    {
        $saudi = Country::create(['name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia', 'iso2' => 'SA', 'phone_code' => '+966',
            'currency_code' => 'SAR', 'currency_name_ar' => 'ريال', 'currency_symbol' => 'ر.س', 'timezone' => 'Asia/Riyadh', 'is_active' => true, 'sort' => 2]);
        $teacher = $this->teacher(null, 'معلم الرياض', ['country_id' => $saudi->id]);
        $council = $this->council($teacher, [$this->student()], 'group', [['day' => 6, 'time' => '18:00', 'duration' => 60]]);
        $sa = $this->superAdmin();   // no country: Africa/Cairo

        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 1]);
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches/".Batch::firstOrFail()->id.'/confirm');

        $this->assertSame(['2026-12-19 15:00:00'], $this->stored($council), '18:00 in Riyadh (UTC+3) is 15:00 UTC');
        // the Cairo viewer reads 17:00
        $this->actingAs($sa)->get("/dashboard/councils/{$council->id}")->assertOk()->assertSee('2026-12-19 17:00');
    }

    public function test_a_pending_batch_generates_no_halaqas_and_the_council_page_says_so(): void
    {
        $council = $this->council($this->teacher(), [$this->student()]);
        $this->actingAs($this->superAdmin())->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 8])->assertRedirect();

        $this->assertSame(0, Halaqa::count());
        $this->actingAs($this->superAdmin())->get("/dashboard/councils/{$council->id}")->assertOk()->assertSee('مستنية التأكيد');
    }

    public function test_editing_slots_never_touches_generated_halaqas_only_the_next_batch_follows_them(): void
    {
        $council = $this->council($this->teacher(), [$this->student()]);   // Saturdays 18:00
        $sa = $this->superAdmin();

        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 2]);
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches/".Batch::firstOrFail()->id.'/confirm');
        $before = $this->stored($council);
        $this->assertSame(['2026-12-19 16:00:00', '2026-12-26 16:00:00'], $before);

        $this->actingAs($sa)->put("/dashboard/councils/{$council->id}/slots", ['slots' => [['day' => 3, 'time' => '09:15', 'duration' => 30]]])->assertRedirect();
        $this->assertSame($before, $this->stored($council), 'generated halaqas stay as they were');
        $this->assertSame(60, (int) Halaqa::first()->duration_minutes);

        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 2]);
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches/".Batch::latest('id')->firstOrFail()->id.'/confirm');
        // new slot: Wednesdays 09:15 Cairo = 07:15 UTC, after Sat 26 Dec
        $this->assertSame(['2026-12-30 07:15:00', '2027-01-06 07:15:00'], array_slice($this->stored($council), 2));
    }

    public function test_duplicate_slots_and_bad_input_are_refused(): void
    {
        $sa = $this->superAdmin();
        $teacher = $this->teacher();
        $kid = $this->student();

        $dup = [['day' => 6, 'time' => '18:00', 'duration' => 60], ['day' => 6, 'time' => '18:00', 'duration' => 30]];
        $this->actingAs($sa)->post('/dashboard/councils', $this->payload($teacher->id, [$kid->id], ['slots' => $dup]))->assertSessionHasErrors('slots');
        $this->actingAs($sa)->post('/dashboard/councils', $this->payload($teacher->id, [$kid->id], ['slots' => []]))->assertSessionHasErrors('slots');
        $this->actingAs($sa)->post('/dashboard/councils', $this->payload($teacher->id, [$kid->id], ['slots' => [['day' => 9, 'time' => '18:00', 'duration' => 60]]]))->assertSessionHasErrors('slots.0.day');
        $this->assertSame(0, Council::count());

        $council = $this->council($teacher, [$kid]);
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 0])->assertSessionHasErrors('sessions_count');
        $this->assertSame(0, Batch::count());
    }

    public function test_create_add_student_batch_create_and_confirm_write_audit_rows(): void
    {
        $sa = $this->superAdmin();
        $teacher = $this->teacher();
        [$s1, $s2] = [$this->student('أول'), $this->student('تاني')];

        $this->actingAs($sa)->post('/dashboard/councils', $this->payload($teacher->id, [$s1->id]));
        $council = Council::firstOrFail();
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/students", ['student_id' => $s2->id]);
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches", ['sessions_count' => 2]);
        $this->actingAs($sa)->post("/dashboard/councils/{$council->id}/batches/".Batch::firstOrFail()->id.'/confirm');
        $this->actingAs($sa)->put("/dashboard/councils/{$council->id}/slots", ['slots' => [['day' => 2, 'time' => '10:00', 'duration' => 30]]]);

        $this->assertSame(
            ['council.created', 'council.student_added', 'batch.created', 'batch.confirmed', 'council.slots_updated'],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );
        $this->assertTrue(AuditLog::all()->every(fn ($a) => $a->actor_id === $sa->id));
        $this->assertSame(2, AuditLog::where('action', 'batch.confirmed')->firstOrFail()->after['halaqas']);
        $this->assertSame([['day' => 6, 'time' => '18:00', 'duration' => 60]], AuditLog::where('action', 'council.slots_updated')->firstOrFail()->before['weekly_slots']);
    }

    public function test_the_list_filters_by_teacher_and_type_and_shows_the_batch_progress(): void
    {
        $sa = $this->superAdmin();
        [$t1, $t2] = [$this->teacher(null, 'معلم واحد'), $this->teacher(null, 'معلم اتنين')];
        $one = $this->council($t1, [$this->student()], 'individual');
        $this->council($t2, [$this->student(), $this->student()], 'group');
        $batch = $one->batches()->create(['sessions_count' => 8, 'status' => BatchStatus::Confirmed]);
        Halaqa::create(['council_id' => $one->id, 'batch_id' => $batch->id, 'scheduled_at' => now()->subDay(), 'duration_minutes' => 60, 'status' => 'held']);

        $this->actingAs($sa)->get('/dashboard/councils')->assertOk()->assertSee('1 / 8');
        $this->actingAs($sa)->get("/dashboard/councils?teacher={$t2->id}")->assertOk()->assertDontSee('1 / 8');
        $this->actingAs($sa)->get('/dashboard/councils?type=individual')->assertOk()->assertSee('1 / 8');
        $this->actingAs($sa)->get('/dashboard/councils?type=group')->assertOk()->assertDontSee('1 / 8');
    }
}
