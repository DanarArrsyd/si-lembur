<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final class UserManagement
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function create(User $actor, string $name, string $username, UserRole $role, ?int $departmentId, #[SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($actor, $name, $username, $role, $departmentId, $password) {
            $this->lockActiveAdmins($actor);
            $account = new User(['is_active' => true, 'password' => Hash::make($password)]);
            $this->saveProfile($actor, $account, $name, $username, $role, $departmentId);
        }, 3);
    }

    public function update(User $actor, User $target, string $name, string $username, UserRole $role, ?int $departmentId): void
    {
        DB::transaction(function () use ($actor, $target, $name, $username, $role, $departmentId) {
            $admins = $this->lockActiveAdmins($actor);
            $account = $this->lock($target);
            if ($role !== UserRole::ADMIN) {
                $this->assertAnotherAdmin($account, $admins, 'role');
            }

            $this->saveProfile($actor, $account, $name, $username, $role, $departmentId);
        }, 3);
    }

    public function setActive(User $actor, User $target, bool $active): void
    {
        DB::transaction(function () use ($actor, $target, $active) {
            $admins = $this->lockActiveAdmins($actor);
            $account = $this->lock($target);
            if ($account->is_active === $active) {
                return;
            }

            if (! $active) {
                $this->assertAnotherAdmin($account, $admins, 'is_active');
            } elseif ($account->isSupervisor()) {
                $this->assertAvailableDepartment($account, $account->department_id, true, 'is_active');
            }

            $before = $this->snapshot($account);
            $account->is_active = $active;
            if (! $active) {
                $account->setRememberToken(Str::random(60));
            }
            $this->persist($account, 'is_active');
            if (! $active) {
                $this->removeSessions($account);
            }

            $this->audit->log($active ? 'user.reactivated' : 'user.deactivated', $account, $before, $this->snapshot($account), user: $actor);
        }, 3);
    }

    public function resetPassword(User $actor, User $target, #[SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($actor, $target, $password) {
            $this->lockActiveAdmins($actor);
            $account = $this->lock($target);
            $account->password = Hash::make($password);
            $account->setRememberToken(Str::random(60));
            $account->save();
            $this->removeSessions($account);

            $this->audit->log('user.password_reset', $account, user: $actor);
        }, 3);
    }

    private function saveProfile(User $actor, User $account, string $name, string $username, UserRole $role, ?int $departmentId): void
    {
        $before = $account->exists ? $this->snapshot($account) : null;
        if ($role === UserRole::ADMIN) {
            $departmentId = null;
        } elseif ($account->is_active || ! $account->isSupervisor() || $account->department_id !== $departmentId) {
            $this->assertAvailableDepartment($account, $departmentId, $account->is_active, 'department_id');
        }

        $account->fill(['name' => $name, 'username' => $username, 'role' => $role, 'department_id' => $departmentId]);
        if (! $account->isDirty()) {
            return;
        }

        $this->persist($account, 'department_id');
        $this->audit->log($before === null ? 'user.created' : 'user.updated', $account, $before, $this->snapshot($account), user: $actor);
    }

    private function assertAvailableDepartment(User $account, ?int $departmentId, bool $needsSlot, string $field): void
    {
        $department = $departmentId === null ? null : Department::query()->lockForUpdate()->find($departmentId);
        if (! $department?->is_active) {
            throw ValidationException::withMessages([$field => 'Pilih departemen yang masih aktif.']);
        }

        if ($needsSlot && $department->activeSupervisors()->whereKeyNot($account->id)->exists()) {
            throw $this->supervisorConflict($field);
        }
    }

    private function persist(User $account, string $supervisorField): void
    {
        try {
            $account->save();
        } catch (UniqueConstraintViolationException $exception) {
            // Gunakan nama kolom/constraint yang sama pada MySQL dan SQLite.
            if (str_contains($exception->getPrevious()?->getMessage() ?? '', 'active_supervisor_department_id')) {
                throw $this->supervisorConflict($supervisorField);
            }

            throw ValidationException::withMessages(['username' => 'Nama pengguna sudah digunakan.']);
        }
    }

    private function supervisorConflict(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => 'Departemen ini sudah memiliki Supervisor aktif.']);
    }

    /** @return Collection<int, int> */
    private function lockActiveAdmins(User $actor): Collection
    {
        // Urutan yang sama menjaga pemeriksaan Admin terakhir tetap atomik.
        $admins = User::query()->where('role', UserRole::ADMIN)->where('is_active', true)
            ->orderBy('id')->lockForUpdate()->pluck('id');

        abort_unless($admins->containsStrict($actor->id), 403);

        return $admins;
    }

    /** @param Collection<int, int> $admins */
    private function assertAnotherAdmin(User $account, Collection $admins, string $field): void
    {
        if ($admins->count() === 1 && $admins->containsStrict($account->id)) {
            throw ValidationException::withMessages([$field => 'Setidaknya satu akun Admin harus tetap aktif.']);
        }
    }

    private function lock(User $account): User
    {
        return User::query()->lockForUpdate()->findOrFail($account->id);
    }

    private function removeSessions(User $account): void
    {
        DB::table(config()->string('session.table'))->where('user_id', $account->id)->delete();
    }

    /** @return array{name: string, username: string, role: string, department_id: int|null, is_active: bool} */
    private function snapshot(User $account): array
    {
        return [
            'name' => $account->name,
            'username' => $account->username,
            'role' => $account->role->value,
            'department_id' => $account->department_id,
            'is_active' => $account->is_active,
        ];
    }
}
