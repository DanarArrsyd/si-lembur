<?php

declare(strict_types=1);

use App\Enums\DayType;
use App\Enums\OvertimeStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Overtime;
use App\Models\User;
use App\Services\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

const HOLIDAYS_URL = '/panel/admin/holidays';

function calendarOvertime(Employee $employee, string $date, array $overrides = []): Overtime
{
    return Overtime::factory()->for($employee)->create([
        'overtime_date' => $date,
        'start_at' => $date.' 17:00:00',
        'end_at' => $date.' 22:00:00',
        'total_minutes' => 300,
        ...$overrides,
    ]);
}

it('allows only admins to read and change the calendar', function () {
    $holiday = Holiday::factory()->create();
    $url = HOLIDAYS_URL.'/'.$holiday->id;
    $this->get(HOLIDAYS_URL)->assertRedirect('/login');
    $this->actingAs(User::factory()->supervisor()->create())->get(HOLIDAYS_URL)->assertForbidden();
    $this->post(HOLIDAYS_URL)->assertForbidden();
    $this->patch($url)->assertForbidden();
    $this->delete($url)->assertForbidden();
    $this->patch(HOLIDAYS_URL.'/weekly-rest')->assertForbidden();
});

it('adds moves and deletes a date while recalculating both affected dates', function () {
    $admin = User::factory()->create();
    $employee = Employee::factory()->create();
    $old = calendarOvertime($employee, '2026-11-16', ['exceeds_daily_limit' => true]);
    $new = calendarOvertime($employee, '2026-11-23', ['exceeds_daily_limit' => true]);
    $approved = calendarOvertime($employee, '2026-11-23', [
        'status' => OvertimeStatus::APPROVED,
        'exceeds_daily_limit' => false,
        'exceeds_weekly_limit' => true,
    ]);
    $rejected = calendarOvertime($employee, '2026-11-16', ['status' => OvertimeStatus::REJECTED]);

    $this->actingAs($admin)->post(HOLIDAYS_URL, ['date' => '2026-11-16', 'name' => 'Libur pabrik'])
        ->assertRedirect(HOLIDAYS_URL)->assertSessionHasNoErrors();
    $holiday = Holiday::query()->sole();
    expect($old->refresh()->day_type)->toBe(DayType::HARI_LIBUR)->and($old->exceeds_daily_limit)->toBeFalse()
        ->and($rejected->refresh()->day_type)->toBe(DayType::HARI_KERJA);
    $this->get(HOLIDAYS_URL)->assertInertia(fn (Assert $page) => $page->component('panel/admin/holidays')
        ->where('weeklyRestDays', [7])->where('holidays.0.date', '2026-11-16'));

    $url = HOLIDAYS_URL.'/'.$holiday->id;
    $this->patch($url, ['date' => '2026-11-23', 'name' => 'Libur pengganti'])->assertSessionHasNoErrors();
    expect($old->refresh()->day_type)->toBe(DayType::HARI_KERJA)->and($old->exceeds_daily_limit)->toBeTrue()
        ->and($new->refresh()->day_type)->toBe(DayType::HARI_LIBUR)->and($new->exceeds_daily_limit)->toBeFalse();

    $this->delete($url)->assertRedirect(HOLIDAYS_URL)->assertSessionHasNoErrors();
    expect($new->refresh()->day_type)->toBe(DayType::HARI_KERJA)->and($new->exceeds_daily_limit)->toBeTrue()
        ->and($approved->refresh()->day_type)->toBe(DayType::HARI_KERJA)
        ->and($approved->exceeds_daily_limit)->toBeFalse()->and($approved->exceeds_weekly_limit)->toBeTrue();
    $this->assertDatabaseCount('holidays', 0);
    expect(AuditLog::query()->where('action', 'holiday.updated')->sole()->before)->toMatchArray(['date' => '2026-11-16']);
    expect(AuditLog::query()->where('action', 'holiday.deleted')->sole()->user_id)->toBe($admin->id);
});

it('rejects invalid dates and duplicate holidays and skips recalculation for a name change', function () {
    $holiday = Holiday::factory()->create(['date' => '2026-11-16', 'name' => 'Nama awal']);
    $pending = calendarOvertime(Employee::factory()->create(), '2026-11-16');
    $this->actingAs(User::factory()->create());
    $this->post(HOLIDAYS_URL, ['date' => '2026-02-30', 'name' => 'Nama'])->assertSessionHasErrors('date');
    $this->post(HOLIDAYS_URL, ['date' => '2026-11-16', 'name' => 'Nama'])->assertSessionHasErrors('date');
    $this->patch(HOLIDAYS_URL.'/'.$holiday->id, ['date' => '2026-11-16', 'name' => 'Nama baru'])->assertSessionHasNoErrors();

    expect($pending->refresh()->day_type)->toBe(DayType::HARI_KERJA)
        ->and($holiday->refresh()->name)->toBe('Nama baru');
    $this->assertDatabaseCount('audit_logs', 1);
});

it('recalculates all affected pending dates and counts approved work without changing snapshots', function () {
    $employee = Employee::factory()->create();
    $approved = calendarOvertime($employee, '2026-11-16', [
        'status' => OvertimeStatus::APPROVED, 'total_minutes' => 1000, 'exceeds_daily_limit' => false,
    ]);
    $saturday = calendarOvertime($employee, '2026-11-21');
    $nextSaturday = calendarOvertime($employee, '2026-11-28');
    $sunday = calendarOvertime($employee, '2026-11-22', ['day_type' => DayType::HARI_LIBUR]);
    Holiday::factory()->create(['date' => '2026-11-29']);
    $officialSunday = calendarOvertime($employee, '2026-11-29', ['day_type' => DayType::HARI_LIBUR]);

    $this->actingAs(User::factory()->create())
        ->patch(HOLIDAYS_URL.'/weekly-rest', ['days' => [6]])->assertRedirect(HOLIDAYS_URL)->assertSessionHasNoErrors();
    expect(app(Settings::class)->weeklyRestDays())->toBe([6])
        ->and($saturday->refresh()->day_type)->toBe(DayType::HARI_LIBUR)
        ->and($nextSaturday->refresh()->day_type)->toBe(DayType::HARI_LIBUR)
        ->and($sunday->refresh()->day_type)->toBe(DayType::HARI_KERJA)
        ->and($sunday->exceeds_weekly_limit)->toBeTrue()
        ->and($approved->refresh()->exceeds_daily_limit)->toBeFalse()
        ->and($officialSunday->refresh()->day_type)->toBe(DayType::HARI_LIBUR);
    expect(AuditLog::query()->where('action', 'calendar.weekly_rest_updated')->sole()->after)
        ->toMatchArray(['weekly_rest_days' => [6]]);
    $this->patch(HOLIDAYS_URL.'/weekly-rest', ['days' => [6, 6, 8]])->assertSessionHasErrors(['days.1', 'days.2']);
    $this->patch(HOLIDAYS_URL.'/weekly-rest', ['days' => []])->assertSessionHasNoErrors();
    expect($saturday->refresh()->day_type)->toBe(DayType::HARI_KERJA);
});

it('rolls back the setting and pending recalculation without publishing uncommitted cache', function () {
    $pending = calendarOvertime(Employee::factory()->create(), '2026-11-21');
    Cache::forever('settings.all', ['weekly_rest_days' => [7]]);
    AuditLog::creating(function (AuditLog $log) use ($pending) {
        if ($log->action === 'calendar.weekly_rest_updated') {
            expect(app(Settings::class)->weeklyRestDays())->toBe([6])
                ->and($pending->fresh()->day_type)->toBe(DayType::HARI_LIBUR)
                ->and(Cache::get('settings.all'))->toBe(['weekly_rest_days' => [7]]);
            throw new RuntimeException('Audit unavailable');
        }
    });

    $this->actingAs(User::factory()->create())->withoutExceptionHandling();
    expect(fn () => $this->patch(HOLIDAYS_URL.'/weekly-rest', ['days' => [6]]))
        ->toThrow(RuntimeException::class, 'Audit unavailable');
    expect(app(Settings::class)->weeklyRestDays())->toBe([7])
        ->and($pending->refresh()->day_type)->toBe(DayType::HARI_KERJA)
        ->and(Cache::get('settings.all'))->toBe(['weekly_rest_days' => [7]]);
    $this->assertDatabaseCount('audit_logs', 0);
});

it('uses the current calendar when an approved overtime returns to pending', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));
    $admin = User::factory()->create();
    $approved = calendarOvertime(Employee::factory()->create(), '2026-11-23', [
        'status' => OvertimeStatus::APPROVED,
        'exceeds_daily_limit' => true,
        'approved_by' => $admin->id,
        'approved_at' => now(),
    ]);
    $this->actingAs($admin)->post(HOLIDAYS_URL, ['date' => '2026-11-23', 'name' => 'Libur pabrik'])->assertSessionHasNoErrors();
    expect($approved->refresh()->day_type)->toBe(DayType::HARI_KERJA);

    $this->post('/panel/overtimes/'.$approved->id.'/cancel-approval', ['reason' => 'Periksa pengajuan kembali.'])
        ->assertSessionHasNoErrors();
    expect($approved->refresh()->status)->toBe(OvertimeStatus::PENDING)
        ->and($approved->day_type)->toBe(DayType::HARI_LIBUR)
        ->and($approved->exceeds_daily_limit)->toBeFalse();
});
