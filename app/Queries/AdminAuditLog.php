<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Overtime;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * @phpstan-type Filters array{action: string|null, actor: string|null, from: string|null, to: string|null}
 * @phpstan-type Row array{id: int, action: string, created_at: string, actor: array{id: int, name: string}|null, subject: array{type: string, id: int}|null}
 */
final class AdminAuditLog
{
    private const SUBJECTS = [
        Department::class => 'Departemen',
        Employee::class => 'Karyawan',
        Holiday::class => 'Hari libur',
        Overtime::class => 'Pengajuan lembur',
        User::class => 'Pengguna',
    ];

    /** @param Filters $filters
     * @return LengthAwarePaginator<int, Row>
     */
    public function page(array $filters): LengthAwarePaginator
    {
        $actor = $filters['actor'];

        return AuditLog::query()->select('id', 'action', 'created_at', 'user_id', 'auditable_type', 'auditable_id')
            ->with('user:id,name')
            ->when($filters['action'] !== null, fn ($query) => $query->where('action', $filters['action']))
            ->when($actor === 'none', fn ($query) => $query->whereNull('user_id'))
            ->when($actor !== null && $actor !== 'none', fn ($query) => $query->where('user_id', $actor))
            ->when($filters['from'] !== null, fn ($query) => $query->where('created_at', '>=', $filters['from'].' 00:00:00'))
            ->when($filters['to'] !== null, fn ($query) => $query->where('created_at', '<=', $filters['to'].' 23:59:59'))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->appends($filters)
            ->through($this->row(...));
    }

    /** @return list<string> */
    public function actions(): array
    {
        $actions = AuditLog::query()->distinct()->orderBy('action')->get(['action']);

        return array_values($actions->map(fn (AuditLog $log) => $log->action)->all());
    }

    /** @return list<array{id: int, name: string}> */
    public function actors(): array
    {
        $actors = User::query()->whereIn('id', AuditLog::query()->select('user_id')->whereNotNull('user_id'))
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return array_values($actors->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->all());
    }

    /** @return Row */
    public function row(AuditLog $log): array
    {
        $actor = $log->user;
        $subject = self::SUBJECTS[$log->auditable_type] ?? null;

        return [
            'id' => $log->id,
            'action' => $log->action,
            'created_at' => $log->created_at->format('Y-m-d H:i:s'),
            'actor' => $actor === null ? null : ['id' => $actor->id, 'name' => $actor->name],
            'subject' => $subject !== null && $log->auditable_id !== null
                ? ['type' => $subject, 'id' => $log->auditable_id]
                : null,
        ];
    }
}
