<?php

namespace Tests\Feature\Api;

use App\Enums\BatchStatus;
use App\Models\Alert;
use App\Models\Council;
use App\Models\Halaqa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** teacher and student / guardian API for councils, halaqas, reports, postponements (brief 097, part B) */
class HalaqasApiTest extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00', 'UTC'));
        $this->admin = $this->admin();
        $this->teacher = $this->teacher($this->admin, 'المعلم');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function as(User $u)
    {
        return $this->actingAs($u, 'api');
    }

    private function halaqa(Council $c, string $utc, int $minutes = 60): Halaqa
    {
        return Halaqa::create(['council_id' => $c->id, 'batch_id' => $c->batches()->value('id'), 'scheduled_at' => Carbon::parse($utc, 'UTC'), 'duration_minutes' => $minutes, 'status' => 'scheduled']);
    }

    /** a group council with two families: [council, guardianA, [kidA1, kidA2], guardianB, [kidB1]] */
    private function world(): array
    {
        [$gA, $kidsA] = $this->guardianWithChildren(2);
        [$gB, $kidsB] = $this->guardianWithChildren(1);
        $council = $this->council($this->teacher, [$kidsA[0], $kidsB[0]], 'group');
        $council->batches()->create(['sessions_count' => 8, 'status' => BatchStatus::Confirmed]);

        return [$council, $gA, $kidsA, $gB, $kidsB];
    }

    public function test_the_new_api_routes_need_a_token(): void
    {
        foreach (['teacher/councils', 'teacher/halaqas/1', 'teacher/postponement-requests', 'student/councils', 'student/halaqas', 'student/reports', 'alerts'] as $path) {
            $this->getJson("/api/v1/$path")->assertUnauthorized();
        }
        $this->postJson('/api/v1/teacher/halaqas/1/report')->assertUnauthorized();
        $this->postJson('/api/v1/student/halaqas/1/postponement-requests')->assertUnauthorized();
    }

    public function test_each_role_gets_only_its_own_routes(): void
    {
        [, $gA] = $this->world();

        $this->as($gA)->getJson('/api/v1/teacher/councils')->assertForbidden();
        $this->as($this->teacher)->getJson('/api/v1/student/councils')->assertForbidden();
        $this->as($this->teacher)->getJson('/api/v1/teacher/councils')->assertOk();
    }

    public function test_the_teacher_sees_his_councils_with_students_and_times_in_utc_plus_his_zone(): void
    {
        [$council] = $this->world();
        $other = $this->teacher(null, 'معلم تاني');
        $this->council($other, [$this->student()]);
        $h = $this->halaqa($council, '2026-12-21 16:00:00');

        $res = $this->as($this->teacher)->getJson('/api/v1/teacher/councils')->assertOk();
        $res->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $council->id)->assertJsonCount(2, 'data.0.students');

        $this->as($this->teacher)->getJson("/api/v1/teacher/councils/{$council->id}/halaqas")->assertOk()
            ->assertJsonPath('data.0.scheduled_at', '2026-12-21T16:00:00Z')
            ->assertJsonPath('data.0.scheduled_at_local', '2026-12-21T18:00:00+02:00')
            ->assertJsonPath('data.0.timezone', 'Africa/Cairo');
        $this->as($this->teacher)->getJson("/api/v1/teacher/halaqas/{$h->id}")->assertOk()->assertJsonCount(2, 'data.students');

        $this->as($other)->getJson("/api/v1/teacher/councils/{$council->id}/halaqas")->assertNotFound();
        $this->as($other)->getJson("/api/v1/teacher/halaqas/{$h->id}")->assertNotFound();
    }

    public function test_the_teacher_reports_a_halaqa_and_the_next_form_is_prefilled_from_where_the_student_stopped(): void
    {
        [$council, , $kidsA, , $kidsB] = $this->world();
        $first = $this->halaqa($council, '2026-12-19 10:00:00');
        $second = $this->halaqa($council, '2026-12-20 08:00:00');

        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$first->id}/report", [
            'held' => true,
            'students' => [
                ['student_id' => $kidsA[0]->id, 'status' => 'present', 'new_from_surah' => 2, 'new_from_ayah' => 1, 'new_to_surah' => 2, 'new_to_ayah' => 25,
                    'review_from_surah' => 1, 'review_from_ayah' => 1, 'review_to_surah' => 1, 'review_to_ayah' => 7, 'rating' => 'very_good', 'note' => 'تمام'],
                ['student_id' => $kidsB[0]->id, 'status' => 'absent'],
            ],
        ])->assertOk()->assertJsonPath('data.status', 'held')->assertJsonPath('data.reported', true)->assertJsonPath('data.approved', false);

        $form = $this->as($this->teacher)->getJson("/api/v1/teacher/halaqas/{$second->id}")->assertOk();
        $byId = collect($form->json('data.students'))->keyBy('id');
        $this->assertSame(['surah' => 2, 'ayah' => 25], $byId[$kidsA[0]->id]['last_stop']['new']);
        $this->assertSame(['surah' => 1, 'ayah' => 7], $byId[$kidsA[0]->id]['last_stop']['review']);
        $this->assertNull($byId[$kidsB[0]->id]['last_stop']['new']);
        $form->assertJsonPath('data.can_report', true);
    }

    public function test_report_validation_and_ownership(): void
    {
        [$council, , $kidsA, , $kidsB] = $this->world();
        $h = $this->halaqa($council, '2026-12-20 08:00:00');
        $future = $this->halaqa($council, '2026-12-22 08:00:00');
        $other = $this->teacher(null, 'معلم تاني');
        $good = ['held' => true, 'students' => [['student_id' => $kidsA[0]->id, 'status' => 'present'], ['student_id' => $kidsB[0]->id, 'status' => 'present']]];

        $this->as($other)->postJson("/api/v1/teacher/halaqas/{$h->id}/report", $good)->assertNotFound();
        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$h->id}/report", ['held' => true])->assertStatus(422)->assertJsonValidationErrors('students');
        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$h->id}/report", ['held' => true, 'students' => [['student_id' => $kidsA[0]->id, 'status' => 'maybe']]])->assertStatus(422);
        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$h->id}/report", ['held' => true, 'students' => [['student_id' => $kidsA[0]->id, 'status' => 'present', 'new_to_surah' => 200]]])->assertStatus(422);
        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$future->id}/report", $good)->assertStatus(422)->assertJsonValidationErrors('halaqa');
        // not held: the reason is required (brief 098)
        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$h->id}/report", ['held' => false])->assertStatus(422)->assertJsonValidationErrors('not_held_reason');
        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$h->id}/report", ['held' => false, 'not_held_reason' => 'because'])->assertStatus(422)->assertJsonValidationErrors('not_held_reason');
        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$h->id}/report", ['held' => false, 'not_held_reason' => 'student'])
            ->assertOk()->assertJsonPath('data.status', 'not_held')->assertJsonPath('data.not_held_reason', 'student');
    }

    public function test_the_guardian_sees_the_report_as_soon_as_it_is_saved_before_approval(): void
    {
        [$council, $gA, $kidsA, , $kidsB] = $this->world();
        $h = $this->halaqa($council, '2026-12-20 08:00:00');
        $this->as($gA)->getJson('/api/v1/student/reports')->assertOk()->assertJsonCount(0, 'data');

        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$h->id}/report", ['held' => true, 'students' => [
            ['student_id' => $kidsA[0]->id, 'status' => 'present', 'rating' => 'excellent', 'note' => 'ما شاء الله'],
            ['student_id' => $kidsB[0]->id, 'status' => 'absent'],
        ]])->assertOk();
        $this->assertFalse($h->fresh()->isApproved());

        $res = $this->as($gA)->getJson('/api/v1/student/reports')->assertOk()->assertJsonCount(1, 'data');
        $res->assertJsonPath('data.0.approved', false)->assertJsonPath('data.0.attendances.0.student_id', $kidsA[0]->id)
            ->assertJsonPath('data.0.attendances.0.rating', 'excellent')->assertJsonPath('data.0.attendances.0.note', 'ما شاء الله');
    }

    public function test_a_guardian_sees_only_his_own_children_never_other_families_in_the_same_council(): void
    {
        [$council, $gA, $kidsA, $gB, $kidsB] = $this->world();
        $h = $this->halaqa($council, '2026-12-20 08:00:00');
        $this->as($this->teacher)->postJson("/api/v1/teacher/halaqas/{$h->id}/report", ['held' => true, 'students' => [
            ['student_id' => $kidsA[0]->id, 'status' => 'present'], ['student_id' => $kidsB[0]->id, 'status' => 'absent', 'note' => 'سر عائلة ب'],
        ]])->assertOk();

        $res = $this->as($gA)->getJson("/api/v1/student/halaqas/{$h->id}")->assertOk();
        $res->assertJsonCount(1, 'data.attendances');
        $this->assertStringNotContainsString('سر عائلة ب', $res->getContent());
        $this->assertStringNotContainsString($kidsB[0]->name, $res->getContent());

        // councils: only my kids are named; the other family is just counted
        $c = $this->as($gA)->getJson('/api/v1/student/councils')->assertOk();
        $c->assertJsonCount(1, 'data.0.my_students')->assertJsonPath('data.0.my_students.0.id', $kidsA[0]->id)->assertJsonPath('data.0.students_count', 2);
        $this->assertStringNotContainsString($kidsB[0]->name, $c->getContent());

        // someone else's child is refused
        $this->as($gA)->getJson("/api/v1/student/halaqas?student_id={$kidsB[0]->id}")->assertForbidden();
        $this->as($gA)->getJson("/api/v1/student/reports?student_id={$kidsB[0]->id}")->assertForbidden();
        $this->as($gA)->getJson('/api/v1/student/halaqas?student_id='.$kidsA[1]->id)->assertOk()->assertJsonCount(0, 'data');   // the second child is in no council

        // a student account sees himself
        $this->as($kidsB[0])->getJson("/api/v1/student/halaqas/{$h->id}")->assertOk()->assertJsonCount(1, 'data.attendances')->assertJsonPath('data.attendances.0.status', 'absent');
        // a stranger gets 404
        [, $strangerKids] = $this->guardianWithChildren(1);
        $this->as($strangerKids[0])->getJson("/api/v1/student/halaqas/{$h->id}")->assertNotFound();
    }

    public function test_upcoming_halaqas_list(): void
    {
        [$council, $gA] = $this->world();
        $this->halaqa($council, '2026-12-19 08:00:00');
        $future = $this->halaqa($council, '2026-12-22 08:00:00');

        $this->as($gA)->getJson('/api/v1/student/halaqas?upcoming=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $future->id)
            ->assertJsonPath('data.0.scheduled_at', '2026-12-22T08:00:00Z');
    }

    public function test_the_guardian_requests_a_postponement_for_his_child_only_and_before_the_start(): void
    {
        [$council, $gA, $kidsA, $gB, $kidsB] = $this->world();
        $future = $this->halaqa($council, '2026-12-20 15:00:00');
        $started = $this->halaqa($council, '2026-12-20 08:00:00');

        $this->as($gA)->postJson("/api/v1/student/halaqas/{$future->id}/postponement-requests", ['reason' => ''])->assertStatus(422)->assertJsonValidationErrors('reason');
        // another family's child
        $this->as($gA)->postJson("/api/v1/student/halaqas/{$future->id}/postponement-requests", ['student_id' => $kidsB[0]->id, 'reason' => 'ظرف'])->assertForbidden();
        // my second child is not in this council
        $this->as($gA)->postJson("/api/v1/student/halaqas/{$future->id}/postponement-requests", ['student_id' => $kidsA[1]->id, 'reason' => 'ظرف'])->assertStatus(422);
        // after the start
        $this->as($gA)->postJson("/api/v1/student/halaqas/{$started->id}/postponement-requests", ['reason' => 'ظرف'])->assertStatus(422)->assertJsonValidationErrors('halaqa');

        $this->as($gA)->postJson("/api/v1/student/halaqas/{$future->id}/postponement-requests", ['reason' => 'عندي امتحان'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.student.id', $kidsA[0]->id);
        $this->assertSame(1, Alert::where('user_id', $this->teacher->id)->where('type', Alert::POSTPONEMENT_REQUESTED)->count());
        $this->as($gA)->getJson('/api/v1/student/postponement-requests')->assertOk()->assertJsonCount(1, 'data');
        $this->as($gB)->getJson('/api/v1/student/postponement-requests')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_teacher_answers_requests_and_sets_the_new_date_for_an_individual_council(): void
    {
        [$g, [$kid]] = $this->guardianWithChildren(1);
        $council = $this->council($this->teacher, [$kid], 'individual');
        $council->batches()->create(['sessions_count' => 8, 'status' => BatchStatus::Confirmed]);
        $h = $this->halaqa($council, '2026-12-20 15:00:00');
        $this->as($g)->postJson("/api/v1/student/halaqas/{$h->id}/postponement-requests", ['reason' => 'ظرف'])->assertCreated();

        $list = $this->as($this->teacher)->getJson('/api/v1/teacher/postponement-requests')->assertOk()->assertJsonCount(1, 'data');
        $id = $list->json('data.0.id');
        $list->assertJsonPath('data.0.council_type', 'individual');

        $this->as($this->teacher)->postJson("/api/v1/teacher/postponement-requests/$id/accept")->assertStatus(422)->assertJsonValidationErrors('new_scheduled_at');
        $this->as($this->teacher)->postJson("/api/v1/teacher/postponement-requests/$id/accept", ['new_scheduled_at' => '2026-12-23T20:00:00+02:00'])
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        $new = Halaqa::where('rescheduled_from_id', $h->id)->firstOrFail();
        $this->assertSame('2026-12-23T18:00:00Z', $this->as($this->teacher)->getJson("/api/v1/teacher/halaqas/{$new->id}")->json('data.scheduled_at'));
        $this->assertSame('postponed', $h->fresh()->status->value);

        // a second answer is refused, and a stranger teacher cannot see it
        $this->as($this->teacher)->postJson("/api/v1/teacher/postponement-requests/$id/reject")->assertStatus(422);
        $other = $this->teacher(null, 'معلم تاني');
        $this->as($other)->postJson("/api/v1/teacher/postponement-requests/$id/reject")->assertNotFound();
    }

    public function test_the_teacher_rejects_a_request(): void
    {
        [$council, $gA] = $this->world();
        $h = $this->halaqa($council, '2026-12-20 15:00:00');
        $this->as($gA)->postJson("/api/v1/student/halaqas/{$h->id}/postponement-requests", ['reason' => 'ظرف'])->assertCreated();
        $id = $this->as($this->teacher)->getJson('/api/v1/teacher/postponement-requests')->json('data.0.id');

        $this->as($this->teacher)->postJson("/api/v1/teacher/postponement-requests/$id/reject")->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame('scheduled', $h->fresh()->status->value);
        $this->as($this->teacher)->getJson('/api/v1/teacher/postponement-requests')->assertJsonCount(0, 'data');
        $this->as($this->teacher)->getJson('/api/v1/teacher/postponement-requests?status=rejected')->assertJsonCount(1, 'data');
    }

    public function test_alerts_are_listed_and_marked_read_by_their_owner_only(): void
    {
        [$council, $gA] = $this->world();
        $h = $this->halaqa($council, '2026-12-20 15:00:00');
        $this->as($gA)->postJson("/api/v1/student/halaqas/{$h->id}/postponement-requests", ['reason' => 'ظرف'])->assertCreated();

        $list = $this->as($this->teacher)->getJson('/api/v1/alerts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'postponement_requested');
        $id = $list->json('data.0.id');
        $this->as($gA)->postJson("/api/v1/alerts/$id/read")->assertNotFound();
        $this->as($this->teacher)->postJson("/api/v1/alerts/$id/read")->assertOk();
        $this->as($this->teacher)->getJson('/api/v1/alerts')->assertJsonCount(0, 'data');
    }

    public function test_a_suspended_account_is_refused_on_the_new_routes_too(): void
    {
        $this->teacher->update(['status' => 'suspended']);
        $this->as($this->teacher)->getJson('/api/v1/teacher/councils')->assertForbidden()->assertJsonPath('code', 'suspended');
    }
}
