<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\HolidayImportPreview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @phpstan-import-type Review from HolidaySpreadsheetImport */
final class HolidayImportWorkflow
{
    public function __construct(
        private readonly HolidaySpreadsheetImport $spreadsheet,
        private readonly OvertimeCalendar $calendar,
    ) {}

    public function stage(User $actor, string $path): HolidayImportPreview
    {
        $source = $this->spreadsheet->read($path);
        $inspection = $this->spreadsheet->inspect($source);
        HolidayImportPreview::query()->where('expires_at', '<=', now())->delete();

        return HolidayImportPreview::query()->create([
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

    /** @return Review['totals']|null */
    public function confirm(User $actor, string $token): ?array
    {
        return DB::transaction(function () use ($actor, $token) {
            $preview = $this->ownedPreview($actor, $token, lock: true);
            if ($preview->expires_at->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages(['import' => 'Pratinjau sudah kedaluwarsa. Unggah file kembali.']);
            }
            if ($preview->confirmed_at !== null) {
                return null;
            }
            if ($preview->source === null || $preview->review === null) {
                throw ValidationException::withMessages(['import' => 'Pratinjau tidak tersedia. Unggah file kembali.']);
            }
            if ($preview->review['totals']['invalid'] > 0) {
                throw ValidationException::withMessages(['import' => 'Perbaiki baris yang bermasalah dan unggah file kembali.']);
            }

            $result = $this->calendar->import($actor, $preview->source, $preview->fingerprint);
            $preview->update(['confirmed_at' => now(), 'source' => null, 'review' => null]);

            return $result;
        }, 3);
    }

    private function ownedPreview(User $actor, string $token, bool $lock = false): HolidayImportPreview
    {
        return HolidayImportPreview::query()->where('user_id', $actor->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($token);
    }
}
