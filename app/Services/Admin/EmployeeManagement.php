<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployeeManagement
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function save(User $actor, string $nik, string $name, int $departmentId, ?Employee $employee = null): void
    {
        try {
            DB::transaction(function () use ($actor, $nik, $name, $departmentId, $employee) {
                $record = $employee === null ? new Employee(['is_active' => true]) : $this->lock($employee);
                $before = $record->exists ? $this->snapshot($record) : null;

                if ($record->is_active || $record->department_id !== $departmentId) {
                    $this->assertActiveDepartment($departmentId);
                }

                $record->fill(['nik' => $nik, 'name' => $name, 'department_id' => $departmentId]);
                if (! $record->isDirty()) {
                    return;
                }

                $record->save();
                $this->audit->log(
                    $before === null ? 'employee.created' : 'employee.updated',
                    $record,
                    $before,
                    $this->snapshot($record),
                    user: $actor,
                );
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nik' => 'NIK sudah digunakan.']);
        }
    }

    public function setActive(User $actor, Employee $employee, bool $active): void
    {
        DB::transaction(function () use ($actor, $employee, $active) {
            $record = $this->lock($employee);
            if ($record->is_active === $active) {
                return;
            }

            if ($active) {
                $this->assertActiveDepartment($record->department_id, 'is_active');
            }

            $before = $this->snapshot($record);
            $record->update(['is_active' => $active]);
            $this->audit->log(
                $active ? 'employee.reactivated' : 'employee.deactivated',
                $record,
                $before,
                $this->snapshot($record),
                user: $actor,
            );
        }, 3);
    }

    private function assertActiveDepartment(int $id, string $field = 'department_id'): void
    {
        // Penonaktifan departemen mengunci baris yang sama sebelum memeriksa tanggungan.
        $department = Department::query()->lockForUpdate()->find($id);

        if (! $department?->is_active) {
            throw ValidationException::withMessages([
                $field => $field === 'is_active'
                    ? 'Pindahkan karyawan ke departemen aktif sebelum mengaktifkannya.'
                    : 'Pilih departemen yang masih aktif.',
            ]);
        }
    }

    private function lock(Employee $employee): Employee
    {
        return Employee::query()->lockForUpdate()->findOrFail($employee->id);
    }

    /** @return array{nik: string, name: string, department_id: int, is_active: bool} */
    private function snapshot(Employee $employee): array
    {
        return [
            'nik' => $employee->nik,
            'name' => $employee->name,
            'department_id' => $employee->department_id,
            'is_active' => $employee->is_active,
        ];
    }
}
