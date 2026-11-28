<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Admin\EmployeeSpreadsheetImport;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @phpstan-import-type SourceRow from EmployeeSpreadsheetImport
 * @phpstan-import-type Review from EmployeeSpreadsheetImport
 *
 * @property string $id
 * @property int $user_id
 * @property list<SourceRow>|null $source
 * @property Review|null $review
 * @property string $fingerprint
 * @property Carbon $expires_at
 * @property Carbon|null $confirmed_at
 */
#[Fillable(['user_id', 'source', 'review', 'fingerprint', 'expires_at', 'confirmed_at'])]
final class EmployeeImportPreview extends Model
{
    use HasUuids;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'source' => 'array',
            'review' => 'array',
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }
}
