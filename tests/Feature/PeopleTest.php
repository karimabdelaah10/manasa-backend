<?php

namespace Tests\Feature;

use App\Models\AdminTeacherAssignment;
use App\Models\AuditLog;
use App\Models\Council;
use App\Models\Country;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** teachers, students, admins pages (brief 094) */
class PeopleTest extends TestCase
{
    use RefreshDatabase;

    private Country $egypt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->egypt = Country::where('iso2', 'EG')->firstOrFail();
    }

    /* ---------- helpers ---------- */

    private function superAdmin(): User
    {
        return User::role('super_admin')->firstOrFail();
    }

    private function admin(string $name = 'أدمن'): User
    {
        $admin = User::factory()->create(['name' => $name]);
        $admin->assignRole('admin');

        return $admin;
    }

    /** a teacher, optionally under an admin, with a country by default */
    private function teacher(?User $admin = null, string $name = 'معلم', bool $country = true, array $over = []): User
    {
        $t = User::factory()->create(['name' => $name, 'country_id' => $country ? $this->egypt->id : null] + $over);
        $t->assignRole('teacher');
        if ($admin) {
            AdminTeacherAssignment::create(['admin_id' => $admin->id, 'teacher_id' => $t->id, 'starts_at' => now()->subDay()]);
        }

        return $t;
    }

    /** a family: a guardian owner (registered for his child only) with one child, optionally in a teacher's council */
    private function family(string $name, ?User $teacher = null): array
    {
        $owner = User::factory()->create(['name' => $name]);
        $owner->assignRole('guardian');
        $kid = User::factory()->create(['name' => 'ابن '.$name, 'phone' => $owner->phone, 'student_number' => (string) random_int(100000, 999999)]);
        $kid->assignRole('student');
        $owner->children()->attach($kid->id);

        if ($teacher) {
            $council = Council::create([
                'name' => 'مجلس '.$name, 'type' => 'individual', 'teacher_id' => $teacher->id, 'created_by' => $this->superAdmin()->id,
                'starts_at' => now()->toDateString(), 'weekly_slots' => [],
            ]);
            $council->students()->attach($kid->id);
        }

        return [$owner, $kid];
    }

    private function prefs(): array
    {
        return ['type' => 'group', 'teacher_gender' => 'any', 'days' => [6, 1], 'times' => ['evening']];
    }

    private function studentForm(array $over = []): array
    {
        return array_replace_recursive([
            'for' => 'both',
            'owner' => ['name' => 'أحمد محمود', 'phone' => '01234567890', 'country_id' => $this->egypt->id],
            'self' => ['age_range' => '30-50', 'gender' => 'male', 'memorized_juz' => 3, 'goals' => ['حفظ جديد'], 'preferences' => $this->prefs()],
            'children' => [
                ['name' => 'يوسف', 'age' => 8, 'gender' => 'male', 'memorized_juz' => 1, 'preferences' => $this->prefs()],
                ['name' => 'مريم', 'age' => 6, 'gender' => 'female', 'memorized_juz' => 0, 'preferences' => $this->prefs()],
            ],
        ], $over);
    }

    /** the generated password out of the one-time card */
    private function shownPassword($response): string
    {
        $this->assertSame(1, preg_match('/data-cred-pass>([^<]+)</', $response->getContent(), $m), 'no password card in the response');

        return trim($m[1]);
    }

    private function auditJson(): string
    {
        return AuditLog::all()->map(fn ($a) => json_encode([$a->action, $a->before, $a->after], JSON_UNESCAPED_UNICODE))->implode("\n");
    }

    /* ---------- who sees what ---------- */

    public function test_signed_out_visitors_are_sent_to_the_login(): void
    {
        foreach (['teachers', 'teachers/create', 'students', 'students/create', 'admins', 'admins/create'] as $path) {
            $this->get("/dashboard/$path")->assertRedirect('/dashboard/login');
        }
    }

    public function test_an_admin_sees_only_his_teachers_and_gets_404_on_the_others(): void
    {
        [$a, $b] = [$this->admin('أدمن أ'), $this->admin('أدمن ب')];
        $mine = $this->teacher($a, 'معلم أ');
        $theirs = $this->teacher($b, 'معلم ب');
        $nobody = $this->teacher(null, 'معلم بلا أدمن');

        $this->actingAs($a)->get('/dashboard/teachers')->assertOk()
            ->assertSee('معلم أ')->assertDontSee('معلم ب')->assertDontSee('معلم بلا أدمن');
        $this->actingAs($a)->get("/dashboard/teachers/{$mine->id}")->assertOk();
        $this->actingAs($a)->get("/dashboard/teachers/{$theirs->id}")->assertNotFound();
        $this->actingAs($a)->get("/dashboard/teachers/{$nobody->id}")->assertNotFound();

        $this->actingAs($this->superAdmin())->get('/dashboard/teachers')->assertOk()
            ->assertSee('معلم أ')->assertSee('معلم ب')->assertSee('معلم بلا أدمن');
    }

    public function test_a_teacher_moved_to_another_admin_disappears_from_the_first_admin(): void
    {
        [$a, $b] = [$this->admin(), $this->admin()];
        $t = $this->teacher($a);
        AdminTeacherAssignment::where('teacher_id', $t->id)->update(['ends_at' => now()]);
        AdminTeacherAssignment::create(['admin_id' => $b->id, 'teacher_id' => $t->id, 'starts_at' => now()]);

        $this->actingAs($a)->get("/dashboard/teachers/{$t->id}")->assertNotFound();
        $this->actingAs($b)->get("/dashboard/teachers/{$t->id}")->assertOk();
    }

    public function test_an_admin_sees_students_in_his_teachers_councils_and_unplaced_ones_only(): void
    {
        [$a, $b] = [$this->admin(), $this->admin()];
        [$ta, $tb] = [$this->teacher($a), $this->teacher($b)];
        [$inA] = $this->family('أسرة مجلس أ', $ta);
        [$inB] = $this->family('أسرة مجلس ب', $tb);
        [$free] = $this->family('أسرة بلا مجلس');

        $this->actingAs($a)->get('/dashboard/students')->assertOk()
            ->assertSee('أسرة مجلس أ')->assertSee('أسرة بلا مجلس')->assertDontSee('أسرة مجلس ب');
        $this->actingAs($a)->get("/dashboard/students/{$inA->id}")->assertOk();
        $this->actingAs($a)->get("/dashboard/students/{$free->id}")->assertOk();
        $this->actingAs($a)->get("/dashboard/students/{$inB->id}")->assertNotFound();

        $this->actingAs($this->superAdmin())->get('/dashboard/students')->assertOk()
            ->assertSee('أسرة مجلس أ')->assertSee('أسرة مجلس ب')->assertSee('أسرة بلا مجلس');
    }

    public function test_students_can_be_searched_by_name_phone_and_student_number(): void
    {
        [$owner, $kid] = $this->family('أسرة البحث');
        $this->family('أسرة تانية');
        $sa = $this->superAdmin();

        foreach (['البحث', $owner->phone, $kid->student_number] as $term) {
            $this->actingAs($sa)->get('/dashboard/students?q='.urlencode($term))->assertOk()
                ->assertSee('أسرة البحث')->assertDontSee('أسرة تانية');
        }
    }

    public function test_home_stats_are_scoped_for_an_admin_and_link_to_the_lists(): void
    {
        $a = $this->admin();
        $this->teacher($a);
        $this->teacher(null);
        $this->teacher(null);

        $this->actingAs($a)->get('/dashboard')->assertOk()
            ->assertSee(route('dashboard.teachers.index', ['status' => 'active']), false)
            ->assertSee(route('dashboard.students.index'), false)
            ->assertSee('data-count="1"', false);
        $this->actingAs($this->superAdmin())->get('/dashboard')->assertSee('data-count="3"', false);
    }

    public function test_only_the_super_admin_gets_the_admins_pages(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get('/dashboard/admins')->assertForbidden();
        $this->actingAs($a)->get('/dashboard/admins/create')->assertForbidden();
        $this->actingAs($a)->post("/dashboard/admins/{$a->id}/replace", ['replacement_id' => $a->id])->assertForbidden();
        $this->actingAs($this->superAdmin())->get('/dashboard/admins')->assertOk();
    }

    /* ---------- hourly rate ---------- */

    public function test_the_super_admin_and_the_responsible_admin_set_the_rate_in_the_teachers_currency(): void
    {
        $a = $this->admin();
        $t = $this->teacher($a);

        $this->actingAs($this->superAdmin())->put("/dashboard/teachers/{$t->id}", ['hourly_rate' => '120'])
            ->assertRedirect("/dashboard/teachers/{$t->id}");
        $this->assertSame('120.00', $t->fresh()->hourly_rate);

        $this->actingAs($a)->put("/dashboard/teachers/{$t->id}", ['hourly_rate' => '150.5'])->assertRedirect();
        $t = $t->fresh()->load('country');
        $this->assertSame('150.50', $t->hourly_rate);
        $this->assertSame('150.50 ج.م', $t->formattedRate());   // the currency comes from the teacher's country

        $this->actingAs($a)->get("/dashboard/teachers/{$t->id}")->assertSee('150.50 ج.م');
        $this->assertDatabaseHas('audit_logs', ['action' => 'teacher.updated', 'actor_id' => $a->id, 'subject_id' => $t->id]);
    }

    public function test_another_admin_cannot_set_the_rate(): void
    {
        [$a, $other] = [$this->admin(), $this->admin()];
        $t = $this->teacher($a);

        $this->actingAs($other)->put("/dashboard/teachers/{$t->id}", ['hourly_rate' => '999'])->assertNotFound();
        $this->assertNull($t->fresh()->hourly_rate);
    }

    public function test_a_teacher_without_a_country_cannot_get_a_rate(): void
    {
        $a = $this->admin();
        $t = $this->teacher($a, 'بلا دولة', country: false);

        $this->actingAs($a)->put("/dashboard/teachers/{$t->id}", ['hourly_rate' => '100'])->assertSessionHasErrors('hourly_rate');
        $this->assertNull($t->fresh()->hourly_rate);

        // the country first, then the rate (or both together)
        $this->actingAs($a)->put("/dashboard/teachers/{$t->id}", ['country_id' => $this->egypt->id, 'hourly_rate' => '100'])->assertSessionHasNoErrors();
        $this->assertSame('100.00', $t->fresh()->hourly_rate);
    }

    /* ---------- the teacher's country is required (095) ---------- */

    private function saudi(): Country
    {
        return Country::create([
            'name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia', 'iso2' => 'SA', 'phone_code' => '+966',
            'currency_code' => 'SAR', 'currency_name_ar' => 'ريال سعودي', 'currency_symbol' => 'ر.س',
            'timezone' => 'Asia/Riyadh', 'is_active' => true, 'sort' => 2,
        ]);
    }

    public function test_creating_a_teacher_from_the_dashboard_needs_a_country(): void
    {
        $this->actingAs($this->superAdmin())->post('/dashboard/teachers', [
            'name' => 'بلا دولة', 'gender' => 'male', 'phone' => '01777777777',
        ])->assertSessionHasErrors('country_id');
        $this->assertSame(0, User::where('phone', '01777777777')->count());
    }

    public function test_an_update_cannot_empty_the_teachers_country(): void
    {
        $a = $this->admin();
        $t = $this->teacher($a);

        $this->actingAs($a)->put("/dashboard/teachers/{$t->id}", ['country_id' => ''])->assertSessionHasErrors('country_id');
        $this->assertSame($this->egypt->id, $t->fresh()->country_id);
    }

    public function test_changing_the_country_of_a_teacher_with_a_rate_needs_the_confirmation(): void
    {
        $a = $this->admin();
        $t = $this->teacher($a, over: ['hourly_rate' => '150.00']);
        $sa = $this->saudi();

        $this->actingAs($a)->put("/dashboard/teachers/{$t->id}", ['country_id' => $sa->id])->assertSessionHasErrors('confirm_currency_change');
        $this->actingAs($a)->put("/dashboard/teachers/{$t->id}", ['country_id' => $sa->id, 'confirm_currency_change' => '0'])->assertSessionHasErrors('confirm_currency_change');
        $t->refresh();
        $this->assertSame($this->egypt->id, $t->country_id, 'nothing saved without the confirmation');
        $this->assertSame('150.00', $t->hourly_rate);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'teacher.updated', 'subject_id' => $t->id]);

        $this->actingAs($a)->put("/dashboard/teachers/{$t->id}", ['country_id' => $sa->id, 'confirm_currency_change' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect("/dashboard/teachers/{$t->id}");
        $t = $t->fresh()->load('country');
        $this->assertSame($sa->id, $t->country_id);
        $this->assertSame('150.00', $t->hourly_rate, 'the number is kept, no conversion');
        $this->assertSame('150 ر.س', $t->formattedRate());

        $log = AuditLog::where('action', 'teacher.updated')->where('subject_id', $t->id)->firstOrFail();
        $this->assertSame($this->egypt->id, $log->before['country_id']);
        $this->assertSame($sa->id, $log->after['country_id']);
        $this->assertSame('150.00', $log->before['hourly_rate']);
        $this->assertSame('150.00', $log->after['hourly_rate']);
    }

    public function test_the_same_country_or_a_teacher_with_no_rate_needs_no_confirmation(): void
    {
        $a = $this->admin();
        $withRate = $this->teacher($a, over: ['hourly_rate' => '150.00']);
        $noRate = $this->teacher($a, 'بلا سعر');
        $sa = $this->saudi();

        $this->actingAs($a)->put("/dashboard/teachers/{$withRate->id}", ['country_id' => $this->egypt->id])->assertSessionHasNoErrors();
        $this->actingAs($a)->put("/dashboard/teachers/{$noRate->id}", ['country_id' => $sa->id])->assertSessionHasNoErrors();
        $this->assertSame($sa->id, $noRate->fresh()->country_id);
    }

    public function test_the_teacher_page_warns_when_there_is_no_country_and_disables_the_rate(): void
    {
        $a = $this->admin();
        $t = $this->teacher($a, 'قديم', country: false);

        $this->actingAs($a)->get("/dashboard/teachers/{$t->id}")->assertOk()
            ->assertSee('لازم تحدد دولة المعلم')
            ->assertSee('data-currency-warning', false)
            ->assertSee('فهمت، السعر مش هيتحوّل');
    }

    /* ---------- creating accounts ---------- */

    public function test_an_admin_creates_a_teacher_who_is_active_under_him_with_a_password_shown_once(): void
    {
        $a = $this->admin();

        $res = $this->actingAs($a)->post('/dashboard/teachers', [
            'name' => 'الشيخ محمد', 'gender' => 'male', 'country_id' => $this->egypt->id, 'phone' => '01555555555', 'hourly_rate' => '90',
        ])->assertOk()->assertHeader('Cache-Control');   // the card is the response itself, not a redirect
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $password = $this->shownPassword($res);

        $teacher = User::where('phone', '01555555555')->firstOrFail();
        $this->assertSame('active', $teacher->status->value);
        $this->assertTrue($teacher->hasRole('teacher'));
        $this->assertSame($a->id, $teacher->created_by);
        $this->assertSame('+20', $teacher->country_code);
        $this->assertSame($a->id, $teacher->currentAdmin()?->id, 'the creating admin becomes responsible');

        // only the hash is stored, and it is the shown password's hash
        $this->assertNotSame($password, $teacher->password);
        $this->assertTrue(Hash::check($password, $teacher->password));

        // not shown again
        $this->actingAs($a)->get("/dashboard/teachers/{$teacher->id}")->assertOk()->assertDontSee($password);

        // the teacher can sign in with it
        $this->postJson('/api/v1/auth/login', ['role' => 'teacher', 'phone' => '01555555555', 'password' => $password])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'teacher.created', 'actor_id' => $a->id, 'subject_id' => $teacher->id]);
        $this->assertStringNotContainsString($password, $this->auditJson());
    }

    public function test_the_super_admin_can_pick_the_responsible_admin_for_a_new_teacher(): void
    {
        $a = $this->admin();
        $this->actingAs($this->superAdmin())->post('/dashboard/teachers', [
            'name' => 'معلمة جديدة', 'gender' => 'female', 'country_id' => $this->egypt->id, 'phone' => '01666666666', 'responsible_admin_id' => $a->id,
        ])->assertOk();

        $this->assertSame($a->id, User::where('phone', '01666666666')->firstOrFail()->currentAdmin()?->id);
    }

    public function test_a_taken_phone_is_refused_for_a_new_teacher(): void
    {
        $existing = $this->teacher();
        $this->actingAs($this->superAdmin())->post('/dashboard/teachers', [
            'name' => 'مكرر', 'gender' => 'male', 'country_id' => $this->egypt->id, 'phone' => $existing->phone,
        ])->assertSessionHasErrors('phone');
    }

    public function test_an_admin_creates_a_family_active_at_once_with_student_numbers_and_one_family_password(): void
    {
        $a = $this->admin();

        $res = $this->actingAs($a)->post('/dashboard/students', $this->studentForm())->assertOk();
        $password = $this->shownPassword($res);

        $owner = User::where('phone', '01234567890')->whereNull('student_number')->firstOrFail();
        $this->assertSame('active', $owner->status->value);
        $this->assertTrue($owner->hasRole('student') && $owner->hasRole('guardian'));
        $this->assertSame($a->id, $owner->created_by);
        $this->assertCount(2, $owner->children);

        foreach ($owner->children as $kid) {
            $this->assertSame('active', $kid->status->value);
            $this->assertMatchesRegularExpression('/^\d{6}$/', $kid->student_number);
            $this->assertSame($owner->password, $kid->password, 'children carry the owner\'s family password');
            $this->assertSame($a->id, $kid->created_by);
            $res->assertSee($kid->student_number);
        }

        // generated password: shown once, only its hash is stored
        $this->assertNotSame($password, $owner->password);
        $this->assertTrue(Hash::check($password, $owner->password));
        $this->actingAs($a)->get("/dashboard/students/{$owner->id}")->assertOk()->assertDontSee($password);

        // a child signs in with the family phone + student number + that password
        $kid = $owner->children->first();
        $this->postJson('/api/v1/auth/login', ['role' => 'student', 'phone' => '01234567890', 'student_number' => $kid->student_number, 'password' => $password])->assertOk();

        // recorded as created (and approved) by that admin, no review needed
        $request = $owner->registrationRequests()->firstOrFail();
        $this->assertSame('approved', $request->status->value);
        $this->assertSame($a->id, $request->reviewed_by);
        $this->assertArrayNotHasKey('password', $request->payload['owner']);

        $this->assertDatabaseHas('audit_logs', ['action' => 'student.created', 'actor_id' => $a->id, 'subject_id' => $owner->id]);
        $this->assertStringNotContainsString($password, $this->auditJson());

        // the new family has no council yet, so its creator sees it
        $this->actingAs($a)->get('/dashboard/students')->assertSee('أحمد محمود');
    }

    public function test_creating_a_family_from_the_dashboard_needs_a_country(): void
    {
        $sa = $this->superAdmin();

        $data = $this->studentForm();
        unset($data['owner']['country_id']);
        $this->actingAs($sa)->post('/dashboard/students', $data)->assertSessionHasErrors('owner.country_id');
        $this->assertSame(0, User::where('phone', '01234567890')->count());
    }

    public function test_the_family_page_shows_a_notice_when_the_owner_has_no_country(): void
    {
        $sa = $this->superAdmin();
        $old = User::factory()->create(['country_id' => null]);
        $old->assignRole('student');

        $this->actingAs($sa)->get("/dashboard/students/$old->id")->assertOk()->assertSee('لازم تحدد دولة صاحب الحساب');

        $old->update(['country_id' => $this->egypt->id]);
        $this->actingAs($sa)->get("/dashboard/students/$old->id")->assertOk()->assertDontSee('لازم تحدد دولة صاحب الحساب');
    }

    public function test_the_student_form_reuses_the_sites_rules(): void
    {
        $sa = $this->superAdmin();

        // children are required when registering children
        $data = $this->studentForm(['for' => 'child']);
        unset($data['children'], $data['self']);
        $this->actingAs($sa)->post('/dashboard/students', $data)->assertSessionHasErrors('children');

        // a child must be 4 to 17
        $this->actingAs($sa)->post('/dashboard/students', $this->studentForm(['children' => [['age' => 30]]]))->assertSessionHasErrors('children.0.age');

        // the same phone cannot be registered twice
        $this->actingAs($sa)->post('/dashboard/students', $this->studentForm())->assertOk();
        $this->actingAs($sa)->post('/dashboard/students', $this->studentForm())->assertSessionHasErrors('owner.phone');

        // self only: no children
        $this->actingAs($sa)->post('/dashboard/students', $this->studentForm(['for' => 'self', 'owner' => ['phone' => '01299999999']]))->assertOk();
        $solo = User::where('phone', '01299999999')->firstOrFail();
        $this->assertTrue($solo->hasRole('student') && ! $solo->hasRole('guardian'));
        $this->assertCount(0, $solo->children);
    }

    /* ---------- admins ---------- */

    public function test_the_super_admin_creates_an_admin_and_promotes_an_existing_user(): void
    {
        $sa = $this->superAdmin();

        $res = $this->actingAs($sa)->post('/dashboard/admins', ['name' => 'أدمن جديد', 'country_id' => $this->egypt->id, 'phone' => '01777777777'])->assertOk();
        $password = $this->shownPassword($res);
        $new = User::where('phone', '01777777777')->firstOrFail();
        $this->assertTrue($new->hasRole('admin'));
        $this->assertTrue(Hash::check($password, $new->password));
        $this->assertStringNotContainsString($password, $this->auditJson());

        $teacher = $this->teacher();
        $this->actingAs($sa)->post('/dashboard/admins/promote', ['phone' => $teacher->phone])->assertRedirect("/dashboard/admins/{$teacher->id}");
        $this->assertTrue($teacher->fresh()->hasRole('admin') && $teacher->fresh()->hasRole('teacher'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.promoted', 'subject_id' => $teacher->id]);

        $this->actingAs($sa)->post('/dashboard/admins/promote', ['phone' => '01000099999'])->assertSessionHasErrors('phone');
    }

    public function test_assigning_teachers_ends_the_previous_assignment(): void
    {
        [$a, $b] = [$this->admin(), $this->admin()];
        $t1 = $this->teacher($a);
        $t2 = $this->teacher(null);

        $this->actingAs($this->superAdmin())->post("/dashboard/admins/{$b->id}/teachers", ['teachers' => [$t1->id, $t2->id]])
            ->assertRedirect("/dashboard/admins/{$b->id}");

        $this->assertSame($b->id, $t1->currentAdmin()->id);
        $this->assertSame($b->id, $t2->currentAdmin()->id);
        $old = AdminTeacherAssignment::where('teacher_id', $t1->id)->where('admin_id', $a->id)->firstOrFail();
        $this->assertNotNull($old->ends_at, 'the old row is closed');
        $this->assertSame(1, AdminTeacherAssignment::where('teacher_id', $t1->id)->whereNull('ends_at')->count());
        $this->assertNotNull(AdminTeacherAssignment::where('teacher_id', $t1->id)->where('admin_id', $b->id)->value('starts_at'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.teachers_assigned', 'subject_id' => $b->id]);
    }

    public function test_an_admin_cannot_be_made_responsible_for_himself(): void
    {
        $a = $this->admin();
        $a->assignRole('teacher');
        $other = $this->teacher();

        $this->actingAs($this->superAdmin())->post("/dashboard/admins/{$a->id}/teachers", ['teachers' => [$other->id, $a->id]])
            ->assertSessionHasErrors('teachers');

        $this->assertSame(0, AdminTeacherAssignment::count(), 'nothing was saved, not even the valid teacher');
    }

    public function test_replacing_a_leaving_admin_moves_all_his_teachers_in_one_go(): void
    {
        [$leaving, $new] = [$this->admin('يمشي'), $this->admin('بديل')];
        $teachers = collect([$this->teacher($leaving), $this->teacher($leaving), $this->teacher($leaving)]);
        $other = $this->teacher($this->admin('تاني'));

        $this->actingAs($this->superAdmin())->post("/dashboard/admins/{$leaving->id}/replace", ['replacement_id' => $new->id])
            ->assertRedirect("/dashboard/admins/{$leaving->id}");

        $this->assertSame(0, AdminTeacherAssignment::where('admin_id', $leaving->id)->whereNull('ends_at')->count());
        $this->assertSame(3, AdminTeacherAssignment::where('admin_id', $leaving->id)->whereNotNull('ends_at')->count());
        foreach ($teachers as $t) {
            $this->assertSame($new->id, $t->currentAdmin()->id);
            $this->assertSame(1, AdminTeacherAssignment::where('teacher_id', $t->id)->whereNull('ends_at')->count());
        }
        $this->assertNotSame($new->id, $other->currentAdmin()->id, 'other admins are untouched');
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.replaced', 'subject_id' => $leaving->id]);
    }

    public function test_a_replacement_that_is_one_of_the_teachers_is_refused_and_nothing_moves(): void
    {
        [$leaving, $new] = [$this->admin(), $this->admin()];
        $new->assignRole('teacher');
        $this->teacher($leaving);
        AdminTeacherAssignment::create(['admin_id' => $leaving->id, 'teacher_id' => $new->id, 'starts_at' => now()]);

        $this->actingAs($this->superAdmin())->post("/dashboard/admins/{$leaving->id}/replace", ['replacement_id' => $new->id])
            ->assertSessionHasErrors('replacement');

        $this->assertSame(2, AdminTeacherAssignment::where('admin_id', $leaving->id)->whereNull('ends_at')->count(), 'rolled back');
        $this->assertSame(0, AdminTeacherAssignment::where('admin_id', $new->id)->count());
    }

    public function test_the_admin_role_is_removed_only_after_his_teachers_are_moved(): void
    {
        [$a, $b] = [$this->admin(), $this->admin()];
        $this->teacher($a);
        $sa = $this->superAdmin();

        $this->actingAs($sa)->post("/dashboard/admins/{$a->id}/remove-role")->assertSessionHasErrors('admin');
        $this->assertTrue($a->fresh()->hasRole('admin'));

        $this->actingAs($sa)->post("/dashboard/admins/{$a->id}/replace", ['replacement_id' => $b->id]);
        $this->actingAs($sa)->post("/dashboard/admins/{$a->id}/remove-role")->assertRedirect('/dashboard/admins');
        $this->assertFalse($a->fresh()->hasRole('admin'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.role_removed', 'subject_id' => $a->id]);
    }

    /* ---------- status and passwords ---------- */

    public function test_a_suspended_teacher_cannot_sign_in_and_can_be_reactivated(): void
    {
        $a = $this->admin();
        $t = $this->teacher($a, 'معلم موقوف', over: ['phone' => '01888888888']);
        $login = fn () => $this->postJson('/api/v1/auth/login', ['role' => 'teacher', 'phone' => '01888888888', 'password' => 'password']);

        $login()->assertOk();

        $this->actingAs($a)->post("/dashboard/accounts/{$t->id}/suspend")->assertRedirect();
        $this->assertSame('suspended', $t->fresh()->status->value);
        $login()->assertForbidden()->assertJsonPath('code', 'suspended');
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.suspended', 'actor_id' => $a->id, 'subject_id' => $t->id]);

        $this->actingAs($a)->post("/dashboard/accounts/{$t->id}/reactivate")->assertRedirect();
        $login()->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.reactivated', 'subject_id' => $t->id]);
    }

    public function test_status_rules_for_admins(): void
    {
        [$a, $b] = [$this->admin(), $this->admin()];
        $theirs = $this->teacher($b);
        [$owner, $kid] = $this->family('أسرة', $this->teacher($a));
        [$foreign] = $this->family('أسرة غريبة', $this->teacher($b));

        $this->actingAs($a)->post("/dashboard/accounts/{$theirs->id}/suspend")->assertNotFound();
        $this->actingAs($a)->post("/dashboard/accounts/{$foreign->id}/suspend")->assertNotFound();
        $this->assertSame('active', $theirs->fresh()->status->value);

        // his own student (a child), yes
        $this->actingAs($a)->post("/dashboard/accounts/{$kid->id}/suspend")->assertRedirect();
        $this->assertSame('suspended', $kid->fresh()->status->value);

        // never another admin, never the super admin, never himself
        $this->actingAs($a)->post("/dashboard/accounts/{$b->id}/suspend")->assertNotFound();
        $this->actingAs($a)->post("/dashboard/accounts/{$a->id}/suspend")->assertNotFound();
        $this->actingAs($this->superAdmin())->post("/dashboard/accounts/{$this->superAdmin()->id}/suspend")->assertForbidden();
        $this->actingAs($this->superAdmin())->post("/dashboard/accounts/{$b->id}/suspend")->assertRedirect();
    }

    public function test_resetting_a_password_shows_the_new_one_once_and_audits_without_it(): void
    {
        $a = $this->admin();
        $t = $this->teacher($a, over: ['phone' => '01444444444']);

        $res = $this->actingAs($a)->post("/dashboard/accounts/{$t->id}/reset-password")->assertOk();
        $password = $this->shownPassword($res);

        $this->assertTrue(Hash::check($password, $t->fresh()->password));
        $this->assertFalse(Hash::check('password', $t->fresh()->password), 'the old password stopped working');
        $this->postJson('/api/v1/auth/login', ['role' => 'teacher', 'phone' => '01444444444', 'password' => $password])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset', 'actor_id' => $a->id, 'subject_id' => $t->id]);
        $this->assertStringNotContainsString($password, $this->auditJson());
        $this->actingAs($a)->get("/dashboard/teachers/{$t->id}")->assertDontSee($password);
    }

    public function test_resetting_an_owners_password_changes_the_whole_family(): void
    {
        [$owner, $kid] = $this->family('أسرة');

        $res = $this->actingAs($this->superAdmin())->post("/dashboard/accounts/{$owner->id}/reset-password")->assertOk()->assertSee($kid->student_number);
        $password = $this->shownPassword($res);

        $this->assertTrue(Hash::check($password, $owner->fresh()->password));
        $this->assertTrue(Hash::check($password, $kid->fresh()->password));

        // a child never gets a password of its own
        $this->actingAs($this->superAdmin())->post("/dashboard/accounts/{$kid->id}/reset-password")->assertForbidden();
    }

    public function test_an_admin_cannot_reset_the_password_of_someone_he_cannot_see(): void
    {
        [$a, $b] = [$this->admin(), $this->admin()];
        $theirs = $this->teacher($b);

        $this->actingAs($a)->post("/dashboard/accounts/{$theirs->id}/reset-password")->assertNotFound();
        $this->assertTrue(Hash::check('password', $theirs->fresh()->password));
        $this->assertSame(0, AuditLog::where('action', 'user.password_reset')->count());
    }
}
