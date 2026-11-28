<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DepartmentManagement
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function save(User $actor, string $code, string $name, ?Department $department = null): void
    {
        try {
            DB::transaction(function () use ($actor, $code, $name, $department) {
                $record = $department === null ? new Department(['is_active' => true]) : $this->lock($department);
                $before = $record->exists ? $this->snapshot($record) : null;
                $record->fill(['code' => $code, 'name' => $name]);

                if (! $record->isDirty()) {
                    return;
                }

                $record->save();
                $this->audit->log(
                    $before === null ? 'department.created' : 'department.updated',
                    $record,
                    $before,
                    $this->snapshot($record),
                    user: $actor,
                );
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Kode departemen sudah digunakan.']);
        }
    }

    public function setActive(User $actor, Department $department, bool $active): void
    {
        DB::transaction(function () use ($actor, $department, $active) {
            $department = $this->lock($department);
            if ($department->is_active === $active) {
                return;
            }

            if (! $active) {
                $employees = $department->activeEmployees()->count();
                $supervisors = $department->activeSupervisors()->count();

                if ($employees > 0 || $supervisors > 0) {
                    throw ValidationException::withMessages([
                        'is_active' => "Masih ada {$employees} karyawan aktif dan {$supervisors} Supervisor aktif. Pindahkan atau nonaktifkan terlebih dahulu.",
                    ]);
                }
            }

            $before = $this->snapshot($department);
            $department->update(['is_active' => $active]);
            $this->audit->log(
                $active ? 'department.reactivated' : 'department.deactivated',
                $department,
                $before,
                $this->snapshot($department),
                user: $actor,
            );
        }, 3);
    }

    private function lock(Department $department): Department
    {
        return Department::query()->lockForUpdate()->findOrFail($department->id);
    }

    /** @return array{code: string, name: string, is_active: bool} */
    private function snapshot(Department $department): array
    {
        return ['code' => $department->code, 'name' => $department->name, 'is_active' => $department->is_active];
    }
}
