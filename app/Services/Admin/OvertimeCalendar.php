<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\OvertimeStatus;
use App\Models\Holiday;
use App\Models\Overtime;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OvertimeWorkflow;
use App\Services\Settings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @phpstan-import-type SourceRow from HolidaySpreadsheetImport */
final class OvertimeCalendar
{
    public function __construct(
        private readonly Settings $settings,
        private readonly OvertimeWorkflow $overtime,
        private readonly AuditLogger $audit,
        private readonly HolidaySpreadsheetImport $spreadsheet,
    ) {}

    public function save(User $actor, string $date, string $name, ?Holiday $target = null): void
    {
        $this->transaction(function () use ($actor, $date, $name, $target) {
            $holiday = $target === null ? new Holiday : Holiday::query()->lockForUpdate()->findOrFail($target->id);
            $before = $holiday->exists ? $this->snapshot($holiday) : null;
            $dateQuery = Holiday::query()->whereDate('date', $date);
            if ($holiday->exists) {
                $dateQuery->whereKeyNot($holiday->id);
            }

            if ($dateQuery->exists()) {
                throw $this->duplicateDate();
            }

            $holiday->fill(['date' => $date, 'name' => $name]);
            if (! $holiday->isDirty()) {
                return;
            }

            try {
                $holiday->save();
            } catch (UniqueConstraintViolationException) {
                throw $this->duplicateDate();
            }

            $previous = $before['date'] ?? null;
            if ($previous !== $date) {
                $this->recalculate($previous === null ? [$date] : [$previous, $date]);
            }

            $this->audit->log($before === null ? 'holiday.created' : 'holiday.updated', $holiday, $before, $this->snapshot($holiday), user: $actor);
        });
    }

    public function delete(User $actor, Holiday $target): void
    {
        $this->transaction(function () use ($actor, $target) {
            $holiday = Holiday::query()->lockForUpdate()->findOrFail($target->id);
            $before = $this->snapshot($holiday);
            $holiday->delete();
            $this->recalculate([$before['date']]);
            $this->audit->log('holiday.deleted', $holiday, before: $before, user: $actor);
        });
    }

    /** @param list<int> $days */
    public function setWeeklyRestDays(User $actor, array $days): void
    {
        sort($days);

        $this->transaction(function () use ($actor, $days) {
            $before = $this->settings->weeklyRestDays();
            sort($before);
            if ($before === $days) {
                return;
            }

            $this->settings->set('weekly_rest_days', $days);
            $changed = [...array_diff($before, $days), ...array_diff($days, $before)];
            $dates = Overtime::query()->where('status', OvertimeStatus::PENDING)
                ->distinct()->orderBy('overtime_date')->pluck('overtime_date')
                ->map(fn ($date): CarbonImmutable => $date->toImmutable())
                ->filter(fn (CarbonImmutable $date): bool => in_array($date->dayOfWeekIso, $changed, true))
                ->values()->all();

            $this->overtime->recalculateDayTypes(array_values($dates));
            $this->audit->log('calendar.weekly_rest_updated', before: ['weekly_rest_days' => $before], after: ['weekly_rest_days' => $days], user: $actor);
        });
    }

    /**
     * @param  list<SourceRow>  $source
     * @return array{create: int, update: int, unchanged: int, invalid: int}
     */
    public function import(User $actor, array $source, string $fingerprint): array
    {
        return $this->transaction(function () use ($actor, $source, $fingerprint) {
            $inspection = $this->spreadsheet->inspect($source);
            $review = $inspection['review'];
            if ($inspection['fingerprint'] !== $fingerprint || $review['totals']['invalid'] > 0) {
                throw ValidationException::withMessages(['import' => 'Data kalender berubah setelah pratinjau. Unggah file kembali.']);
            }

            $added = $before = $after = [];
            foreach ($review['rows'] as $row) {
                if ($row['date'] === null || ! in_array($row['action'], ['create', 'update'], true)) {
                    continue;
                }

                $holiday = Holiday::query()->whereDate('date', $row['date'])->first() ?? new Holiday;
                if ($holiday->exists) {
                    $before[] = $this->snapshot($holiday);
                } else {
                    $added[] = $row['date'];
                }

                $holiday->fill(['date' => $row['date'], 'name' => $row['name']])->save();
                $after[] = $this->snapshot($holiday);
            }

            $this->recalculate($added);
            $this->audit->log('holiday.imported', before: ['holidays' => $before], after: [
                'holidays' => $after,
                ...$review['totals'],
            ], user: $actor);

            return $review['totals'];
        });
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    private function transaction(Closure $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            $this->settings->lockOvertimeRules(exclusive: true);

            return $callback();
        }, 3);
    }

    /** @param list<string> $dates */
    private function recalculate(array $dates): void
    {
        if ($dates !== []) {
            $this->overtime->recalculateDayTypes(array_map(fn (string $date) => CarbonImmutable::parse($date), $dates));
        }
    }

    /** @return array{date: string, name: string} */
    private function snapshot(Holiday $holiday): array
    {
        return ['date' => $holiday->date->toDateString(), 'name' => $holiday->name];
    }

    private function duplicateDate(): ValidationException
    {
        return ValidationException::withMessages(['date' => 'Tanggal ini sudah terdaftar sebagai hari libur.']);
    }
}
