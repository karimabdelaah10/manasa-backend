<?php

namespace Tests\Feature;

use App\Actions\Councils\ConfirmBatch;
use App\Actions\Halaqas\AlertUnreported;
use App\Enums\BatchStatus;
use App\Models\Alert;
use App\Models\Country;
use App\Models\Halaqa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AcademyHelpers;
use Tests\TestCase;

/** brief 098: the whole app runs in UTC; zones matter only when a person types or reads a time */
class UtcTimeTest extends TestCase
{
    use AcademyHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademy();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_app_timezone_is_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('UTC', now()->getTimezone()->getName());
    }

    public function test_18_00_cairo_is_stored_as_16_00_utc_and_the_api_returns_it_with_z(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 09:00:00', 'UTC'));
        $admin = $this->admin();
        $teacher = $this->teacher($admin);                                   // Egypt: Africa/Cairo
        $kid = $this->student();
        $council = $this->council($teacher, [$kid], 'individual', [['day' => 6, 'time' => '18:00', 'duration' => 60]]);
        $batch = $council->batches()->create(['sessions_count' => 2, 'status' => BatchStatus::Pending]);

        app(ConfirmBatch::class)($batch, $admin);

        $h = Halaqa::where('council_id', $council->id)->orderBy('scheduled_at')->firstOrFail();
        $this->assertSame('2026-12-19 16:00:00', DB::table('halaqas')->where('id', $h->id)->value('scheduled_at'), '18:00 Cairo (UTC+2) is 16:00 UTC');
        $this->assertSame('UTC', $h->scheduled_at->getTimezone()->getName());

        $res = $this->actingAs($teacher, 'api')->getJson("/api/v1/teacher/councils/{$council->id}/halaqas")->assertOk();
        $res->assertJsonPath('data.0.scheduled_at', '2026-12-19T16:00:00Z');
        $res->assertJsonPath('data.0.scheduled_at_local', '2026-12-19T18:00:00+02:00');

        // other tables are UTC too: an alert's created_at goes out with Z
        Alert::create(['user_id' => $teacher->id, 'type' => Alert::RENEWAL, 'subject' => 'x', 'subject_type' => 'council', 'subject_id' => $council->id, 'council_id' => $council->id, 'dedupe_key' => 'k']);
        $this->actingAs($teacher, 'api')->getJson('/api/v1/alerts')->assertOk()->assertJsonPath('data.0.created_at', '2026-12-18T09:00:00Z');
    }

    public function test_the_midnight_alert_uses_the_teachers_country_zone_not_cairo(): void
    {
        $saudi = Country::create(['name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia', 'iso2' => 'SA', 'phone_code' => '+966',
            'currency_code' => 'SAR', 'currency_name_ar' => 'ريال', 'currency_symbol' => 'ر.س', 'timezone' => 'Asia/Riyadh', 'is_active' => true, 'sort' => 2]);
        $admin = $this->admin();
        $teacher = $this->teacher($admin, 'معلم سعودي', ['country_id' => $saudi->id]);
        $council = $this->council($teacher, [$this->student()], 'individual');
        // 21:00 Riyadh (UTC+3) on 20 Dec = 18:00 UTC. Midnight Riyadh = 21:00 UTC (Cairo's midnight would be 22:00 UTC)
        $h = Halaqa::create(['council_id' => $council->id, 'scheduled_at' => Carbon::parse('2026-12-20 18:00:00', 'UTC'), 'duration_minutes' => 60, 'status' => 'scheduled']);

        Carbon::setTestNow(Carbon::parse('2026-12-20 20:59:00', 'UTC'));
        $this->assertSame(0, app(AlertUnreported::class)(), 'still the same day in Riyadh');

        Carbon::setTestNow(Carbon::parse('2026-12-20 21:01:00', 'UTC'));
        $this->assertSame(1, app(AlertUnreported::class)(), 'midnight passed in Riyadh, although it is only 23:01 in Cairo');
        $this->assertSame(1, Alert::where('type', Alert::UNREPORTED)->where('user_id', $admin->id)->count());
        $this->assertNotNull($h->fresh()->unreported_alerted_at);
    }

    public function test_the_dashboard_shows_times_in_the_viewers_zone(): void
    {
        $admin = $this->admin();
        $teacher = $this->teacher($admin);
        $council = $this->council($teacher, [$this->student()], 'individual');
        $h = Halaqa::create(['council_id' => $council->id, 'scheduled_at' => Carbon::parse('2026-12-20 16:00:00', 'UTC'), 'duration_minutes' => 60, 'status' => 'scheduled']);
        $admin->update(['country_id' => $this->egypt->id]);

        $this->actingAs($admin)->get("/dashboard/halaqas/{$h->id}")->assertOk()->assertSee('2026-12-20 18:00');
    }
}
