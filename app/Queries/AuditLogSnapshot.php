<?php

declare(strict_types=1);

namespace App\Queries;

/**
 * Proyeksi eksplisit untuk snapshot historis. Data yang tidak dikenal tetap tersimpan di log,
 * tetapi tidak menjadi props Inertia.
 */
final class AuditLogSnapshot
{
    /** @param array<string, mixed>|null $snapshot
     * @return array<string, mixed>|null
     */
    public function forAction(string $action, ?array $snapshot): ?array
    {
        if ($snapshot === null) {
            return null;
        }

        $keys = match ($action) {
            'overtime.submitted', 'overtime.created_by_supervisor', 'overtime.updated',
            'overtime.approved', 'overtime.rejected', 'overtime.approval_cancelled' => [
                'number', 'status', 'overtime_date', 'start_at', 'end_at', 'break_minutes',
                'total_minutes', 'day_type', 'description', 'approved_by',
            ],
            'department.created', 'department.updated', 'department.deactivated', 'department.reactivated' => ['code', 'name', 'is_active'],
            'employee.created', 'employee.updated', 'employee.deactivated', 'employee.reactivated' => ['name', 'department_id', 'is_active'],
            'employee.imported' => ['created', 'updated', 'unchanged'],
            'user.created', 'user.updated', 'user.deactivated', 'user.reactivated' => ['name', 'username', 'role', 'department_id', 'is_active'],
            'holiday.created', 'holiday.updated', 'holiday.deleted' => ['date', 'name'],
            'holiday.imported' => ['create', 'update', 'unchanged', 'invalid'],
            'settings.overtime_updated' => ['yesterday_cutoff_time', 'daily_limit_hours', 'weekly_limit_hours', 'max_gross_hours'],
            default => [],
        };

        $result = $this->scalars($snapshot, $keys);

        if ($action === 'calendar.weekly_rest_updated' && is_array($snapshot['weekly_rest_days'] ?? null)) {
            $result['weekly_rest_days'] = array_values(array_filter(
                $snapshot['weekly_rest_days'],
                fn (mixed $value) => is_int($value) && $value >= 1 && $value <= 7,
            ));
        }

        if ($action === 'holiday.imported' && is_array($snapshot['holidays'] ?? null)) {
            $holidays = [];
            foreach ($snapshot['holidays'] as $holiday) {
                if (is_array($holiday)) {
                    $fields = $this->scalars($holiday, ['date', 'name']);
                    if ($fields !== []) {
                        $holidays[] = $fields;
                    }
                }
            }
            $result['holidays'] = $holidays;
        }

        return $result === [] ? null : $result;
    }

    /** @param array<array-key, mixed> $snapshot
     * @param  list<string>  $keys
     * @return array<string, bool|float|int|string|null>
     */
    private function scalars(array $snapshot, array $keys): array
    {
        $fields = [];
        foreach ($keys as $key) {
            $value = $snapshot[$key] ?? null;
            if (($value === null && array_key_exists($key, $snapshot))
                || (is_scalar($value) && $this->matchesType($key, $value))) {
                $fields[$key] = $value;
            }
        }

        return $fields;
    }

    private function matchesType(string $key, bool|float|int|string $value): bool
    {
        return match ($key) {
            'is_active' => is_bool($value),
            'approved_by', 'department_id', 'break_minutes', 'total_minutes',
            'created', 'updated', 'create', 'update', 'unchanged', 'invalid' => is_int($value),
            'daily_limit_hours', 'weekly_limit_hours', 'max_gross_hours' => is_int($value) || (is_float($value) && is_finite($value)),
            default => is_string($value),
        };
    }
}
