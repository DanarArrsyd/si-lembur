<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\EmployeeImportPreview;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @phpstan-import-type Review from EmployeeSpreadsheetImport */
final class EmployeeImportWorkflow
{
    public function __construct(
        private readonly EmployeeSpreadsheetImport $spreadsheet,
        private readonly EmployeeManagement $employees,
        private readonly AuditLogger $audit,
    ) {}

    public function stage(User $actor, string $path): EmployeeImportPreview
    {
        $source = $this->spreadsheet->read($path);
        $inspection = $this->spreadsheet->inspect($source);
        EmployeeImportPreview::query()->where('expires_at', '<=', now())->delete();

        return EmployeeImportPreview::query()->create([
            'user_id' => $actor->id,
            'source' => $source,
            'review' => $inspection['review'],
            'fingerprint' => $inspection['fingerprint'],
            'expires_at' => now()->addMinutes(30),
        ]);
    }

    /** @return array{token: string, rows: Review['rows'], totals: Review['totals']}|null */
    public function review(User $actor, string $token): ?array
    {
        $preview = $this->ownedPreview($actor, $token);

        if ($preview->expires_at->lessThanOrEqualTo(now()) || $preview->review === null) {
            return null;
        }

        return ['token' => $preview->id, ...$preview->review];
    }

    /** @return array{created: int, updated: int, unchanged: int}|null */
    public function confirm(User $actor, string $token): ?array
    {
        try {
            return DB::transaction(function () use ($actor, $token) {
                $preview = $this->ownedPreview($actor, $token, lock: true);

                if ($preview->expires_at->lessThanOrEqualTo(now())) {
                    throw ValidationException::withMessages(['import' => 'Pratinjau sudah kedaluwarsa. Unggah file kembali.']);
                }

                if ($preview->confirmed_at !== null) {
                    return null;
                }

                $source = $preview->source;
                $review = $preview->review;
                if ($source === null || $review === null) {
                    throw $this->stale();
                }
                if ($review['totals']['invalid'] > 0) {
                    throw ValidationException::withMessages(['import' => 'Perbaiki baris yang bermasalah dan unggah file kembali.']);
                }

                $inspection = $this->spreadsheet->inspect($source, lock: true);
                if ($inspection['fingerprint'] !== $preview->fingerprint) {
                    throw $this->stale();
                }

                try {
                    foreach ($inspection['changes'] as $change) {
                        $this->employees->save($actor, $change['nik'], $change['name'], $change['departmentId'], $change['employee']);
                    }
                } catch (ValidationException) {
                    throw $this->stale();
                }

                $summary = [
                    'created' => $review['totals']['create'],
                    'updated' => $review['totals']['update'],
                    'unchanged' => $review['totals']['unchanged'],
                ];
                $this->audit->log('employee.imported', after: $summary, user: $actor);
                $preview->update(['confirmed_at' => now(), 'source' => null, 'review' => null]);

                return $summary;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw $this->stale();
        }
    }

    private function ownedPreview(User $actor, string $token, bool $lock = false): EmployeeImportPreview
    {
        return EmployeeImportPreview::query()->where('user_id', $actor->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($token);
    }

    private function stale(): ValidationException
    {
        return ValidationException::withMessages(['import' => 'Data karyawan atau departemen berubah setelah pratinjau. Unggah file kembali.']);
    }
}
