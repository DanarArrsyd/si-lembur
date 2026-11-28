<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OvertimeLimitChecker;
use App\Services\Settings;
use Illuminate\Support\Facades\DB;

final class OvertimeSettings
{
    public function __construct(
        private readonly Settings $settings,
        private readonly OvertimeLimitChecker $limits,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{yesterday_cutoff_time: string, daily_limit_hours: float, weekly_limit_hours: float, max_gross_hours: float} $values */
    public function update(User $actor, array $values): void
    {
        DB::transaction(function () use ($actor, $values) {
            $this->settings->lockOvertimeRules(exclusive: true);
            $before = $this->settings->overtimeRules();
            $changes = array_filter(
                $values,
                fn (float|string $value, string $key): bool => $value !== $before[$key],
                ARRAY_FILTER_USE_BOTH,
            );
            if ($changes === []) {
                return;
            }

            foreach ($changes as $key => $value) {
                $this->settings->set($key, $value);
            }

            if (isset($changes['daily_limit_hours']) || isset($changes['weekly_limit_hours'])) {
                $this->limits->recalculatePendingWeeks();
            }

            $this->audit->log('settings.overtime_updated', before: array_intersect_key($before, $changes), after: $changes, user: $actor);
        }, 3);
    }
}
