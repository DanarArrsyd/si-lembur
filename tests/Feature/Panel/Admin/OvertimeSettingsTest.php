<?php

declare(strict_types=1);

use App\Enums\DayType;
use App\Enums\OvertimeStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Overtime;
use App\Models\Setting;
use App\Models\User;
use App\Services\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

const OVERTIME_SETTINGS_URL = '/panel/admin/settings';

function overtimeSettingsPayload(array $overrides = []): array
{
    return [
        'yesterday_cutoff_time' => '12:00',
        'daily_limit_hours' => 4,
        'weekly_limit_hours' => 18,
        'max_gross_hours' => 16,
        ...$overrides,
    ];
}

function overtimeForSettings(Employee $employee, string $date, array $overrides = []): Overtime
{
    return Overtime::factory()->for($employee)->create([
        'overtime_date' => $date,
        'start_at' => $date.' 17:00:00',
        'end_at' => $date.' 22:00:00',
        'total_minutes' => 300,
        ...$overrides,
    ]);
}

it('restricts reading and saving overtime settings to active administrators', function () {
    $this->get(OVERTIME_SETTINGS_URL)->assertRedirect('/login');
    $this->patch(OVERTIME_SETTINGS_URL)->assertRedirect('/login');
    $this->actingAs(User::factory()->supervisor()->create())->get(OVERTIME_SETTINGS_URL)->assertForbidden();
    $this->patch(OVERTIME_SETTINGS_URL, overtimeSettingsPayload())->assertForbidden();
    $this->actingAs(User::factory()->create(['is_active' => false]))->get(OVERTIME_SETTINGS_URL)->assertRedirect('/login');
    $this->assertDatabaseCount('audit_logs', 0);
});

it('shows only the four editable overtime settings and persists the validated values', function () {
    $actor = User::factory()->create();
    Setting::query()->create(['key' => 'weekly_rest_days', 'value' => [6, 7]]);
    Setting::query()->create(['key' => 'daily_limit_hours', 'value' => 3]);
    $this->actingAs($actor)->get(OVERTIME_SETTINGS_URL)
        ->assertInertia(fn (Assert $page) => $page->component('panel/admin/settings')
            ->has('settings', 4)->where('settings.yesterday_cutoff_time', '12:00')
            ->where('settings.daily_limit_hours', 3)->where('settings.weekly_limit_hours', 18)
            ->where('settings.max_gross_hours', 16));

    $payload = overtimeSettingsPayload(['daily_limit_hours' => '3,5', 'max_gross_hours' => '23.75']);
    $this->patch(OVERTIME_SETTINGS_URL, [...$payload, 'weekly_rest_days' => [1], 'unknown' => 'x'])
        ->assertRedirect(OVERTIME_SETTINGS_URL)->assertSessionHasNoErrors();
    expect(app(Settings::class)->dailyLimitMinutes())->toBe(210)
        ->and(app(Settings::class)->maxGrossMinutes())->toBe(1425)
        ->and(app(Settings::class)->weeklyRestDays())->toBe([6, 7]);
    expect(Setting::query()->find('unknown'))->toBeNull();
    $log = AuditLog::query()->where('action', 'settings.overtime_updated')->sole();
    expect($log->user_id)->toBe($actor->id)
        ->and($log->before)->toEqual(['daily_limit_hours' => 3, 'max_gross_hours' => 16])
        ->and($log->after)->toEqual(['daily_limit_hours' => 3.5, 'max_gross_hours' => 23.75]);
    $this->patch(OVERTIME_SETTINGS_URL, $payload)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('audit_logs', 1);
});

it('rejects invalid cutoff hours and numeric values atomically', function (array $override, string $field, ?string $message = null) {
    $this->actingAs(User::factory()->create())
        ->patch(OVERTIME_SETTINGS_URL, overtimeSettingsPayload(['weekly_limit_hours' => 10, ...$override]))
        ->assertSessionHasErrors($message === null ? $field : [$field => $message]);
    $this->assertDatabaseCount('settings', 0);
    $this->assertDatabaseCount('audit_logs', 0);
})->with([
    'invalid hour' => [['yesterday_cutoff_time' => '24:00'], 'yesterday_cutoff_time'],
    'invalid minute' => [['yesterday_cutoff_time' => '12:60'], 'yesterday_cutoff_time'],
    'noncanonical time' => [['yesterday_cutoff_time' => '9:00'], 'yesterday_cutoff_time'],
    'zero daily limit' => [['daily_limit_hours' => 0], 'daily_limit_hours'],
    'negative weekly limit' => [['weekly_limit_hours' => -1], 'weekly_limit_hours'],
    'unrepresentable weekly limit' => [['weekly_limit_hours' => '1e100'], 'weekly_limit_hours'],
    'positive below one representable minute' => [['daily_limit_hours' => '0.001'], 'daily_limit_hours'],
    'zero gross limit' => [['max_gross_hours' => 0], 'max_gross_hours'],
    'gross limit of 24 hours' => [['max_gross_hours' => 24], 'max_gross_hours', 'Durasi maksimal harus kurang dari 24 jam setelah dibulatkan ke menit.'],
    'gross limit rounds to 24 hours' => [['max_gross_hours' => '23.999'], 'max_gross_hours'],
]);

it('recalculates pending warnings across employees and weeks using approved work without writing its snapshots', function () {
    $employee = Employee::factory()->create();
    $secondEmployee = Employee::factory()->create();
    $approved = overtimeForSettings($employee, '2026-11-16', ['status' => OvertimeStatus::APPROVED]);
    $pending = overtimeForSettings($employee, '2026-11-17', ['total_minutes' => 120]);
    $laterWeek = overtimeForSettings($employee, '2026-11-23');
    $secondPending = overtimeForSettings($secondEmployee, '2026-11-17');
    $holiday = overtimeForSettings($employee, '2026-11-18', ['day_type' => DayType::HARI_LIBUR]);
    $rejected = overtimeForSettings($employee, '2026-11-19', ['status' => OvertimeStatus::REJECTED]);

    $this->actingAs(User::factory()->create())
        ->patch(OVERTIME_SETTINGS_URL, overtimeSettingsPayload(['daily_limit_hours' => 3, 'weekly_limit_hours' => 6]))
        ->assertSessionHasNoErrors();
    expect($approved->refresh()->exceeds_daily_limit)->toBeFalse()
        ->and($approved->exceeds_weekly_limit)->toBeFalse()
        ->and($pending->refresh()->exceeds_weekly_limit)->toBeTrue()
        ->and($pending->exceeds_daily_limit)->toBeFalse()
        ->and($laterWeek->refresh()->exceeds_daily_limit)->toBeTrue()
        ->and($laterWeek->exceeds_weekly_limit)->toBeFalse()
        ->and($secondPending->refresh()->exceeds_daily_limit)->toBeTrue()
        ->and($secondPending->exceeds_weekly_limit)->toBeFalse()
        ->and($holiday->refresh()->exceeds_daily_limit)->toBeFalse()
        ->and($holiday->exceeds_weekly_limit)->toBeFalse()
        ->and($rejected->refresh()->exceeds_daily_limit)->toBeFalse();

    $this->patch(OVERTIME_SETTINGS_URL, overtimeSettingsPayload(['daily_limit_hours' => 6]))
        ->assertSessionHasNoErrors();
    expect($pending->refresh()->exceeds_weekly_limit)->toBeFalse()
        ->and($laterWeek->refresh()->exceeds_daily_limit)->toBeFalse();
});

it('applies cutoff and maximum duration to future public validation without changing old warnings', function () {
    $employee = Employee::factory()->create();
    $old = overtimeForSettings($employee, '2026-11-16');
    $this->actingAs(User::factory()->create())
        ->patch(OVERTIME_SETTINGS_URL, overtimeSettingsPayload(['yesterday_cutoff_time' => '10:00', 'max_gross_hours' => 2]))
        ->assertSessionHasNoErrors();
    expect($old->refresh()->exceeds_daily_limit)->toBeFalse();

    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00', 'Asia/Jakarta'));
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('maxGrossMinutes', 120)->has('dateChoices', 1));
    $payload = [
        'department_id' => $employee->department_id,
        'employee_id' => $employee->id,
        'date_choice' => 'YESTERDAY',
        'start_time' => '06:00',
        'end_time' => '09:00',
        'break_minutes' => 0,
        'description' => 'Menyelesaikan pekerjaan produksi',
    ];
    $this->post('/lembur/periksa', $payload)->assertSessionHasErrors([
        'overtime_date' => 'Batas input lembur kemarin sudah lewat (10:00). Hubungi supervisor untuk input lembur kemarin.',
    ]);
    $this->post('/lembur/periksa', [...$payload, 'date_choice' => 'TODAY'])->assertSessionHasErrors('end_time');
});

it('rolls back both settings and warning flags if audit fails', function () {
    $pending = overtimeForSettings(Employee::factory()->create(), '2026-11-16');
    Cache::forever('settings.all', ['daily_limit_hours' => 4]);
    AuditLog::creating(function (AuditLog $log) use ($pending) {
        if ($log->action === 'settings.overtime_updated') {
            expect(app(Settings::class)->dailyLimitMinutes())->toBe(180)
                ->and($pending->fresh()->exceeds_daily_limit)->toBeTrue()
                ->and(Cache::get('settings.all'))->toBe(['daily_limit_hours' => 4]);
            throw new RuntimeException('Audit unavailable');
        }
    });
    $this->actingAs(User::factory()->create())->withoutExceptionHandling();
    expect(fn () => $this->patch(OVERTIME_SETTINGS_URL, overtimeSettingsPayload(['daily_limit_hours' => 3])))
        ->toThrow(RuntimeException::class, 'Audit unavailable');
    expect($pending->refresh()->exceeds_daily_limit)->toBeFalse()
        ->and(app(Settings::class)->dailyLimitMinutes())->toBe(240)
        ->and(Cache::get('settings.all'))->toBe(['daily_limit_hours' => 4]);
    $this->assertDatabaseCount('settings', 0);
});
