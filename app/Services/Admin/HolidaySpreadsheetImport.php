<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\Holiday;
use DateTimeImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * @phpstan-type SourceRow array{row: int, date: string|null, name: string, errors: list<string>}
 * @phpstan-type ReviewRow array{row: int, date: string|null, name: string, errors: list<string>, action: 'create'|'update'|'unchanged'|'invalid'}
 * @phpstan-type Review array{rows: list<ReviewRow>, totals: array{create: int, update: int, unchanged: int, invalid: int}}
 */
final class HolidaySpreadsheetImport
{
    public function __construct(private readonly BoundedXlsxReader $reader) {}

    /** @return list<SourceRow> */
    public function read(string $path): array
    {
        $workbook = $this->reader->firstSheet($path, ['A', 'B'], readFormats: true);

        try {
            $sheet = $workbook->getSheet(0);
            if (Str::lower($this->text($sheet->getCell('A1'))) !== 'tanggal'
                || Str::lower($this->text($sheet->getCell('B1'))) !== 'nama') {
                throw ValidationException::withMessages(['file' => 'Baris pertama harus berisi kolom Tanggal dan Nama secara berurutan.']);
            }

            $rows = [];
            $lastRow = $sheet->getHighestDataRow();
            for ($index = 2; $index <= $lastRow; $index++) {
                $dateCell = $sheet->getCell('A'.$index);
                $hasDate = $this->text($dateCell) !== '';
                // Baca format sebelum mengambil sel berikutnya dari cache worksheet.
                $date = $hasDate ? $this->date($dateCell, $workbook->getExcelCalendar()) : null;

                $nameCell = $sheet->getCell('B'.$index);
                $name = $this->text($nameCell);
                if (! $hasDate && $name === '') {
                    continue;
                }

                $errors = [];
                if ($date === null) {
                    $errors[] = 'Gunakan tanggal Excel atau format YYYY-MM-DD.';
                }
                if ($name === '' || ! in_array($nameCell->getDataType(), [DataType::TYPE_STRING, DataType::TYPE_INLINE, DataType::TYPE_STRING2], true)) {
                    $errors[] = 'Isi nama hari libur sebagai teks biasa.';
                } elseif (mb_strlen($name) > 150) {
                    $errors[] = 'Nama hari libur maksimal 150 karakter.';
                }

                $rows[] = [
                    'row' => $index, 'date' => $date, 'name' => mb_substr($name, 0, 150), 'errors' => $errors,
                ];
            }
        } finally {
            $workbook->disconnectWorksheets();
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'File belum berisi tanggal libur.']);
        }

        return $rows;
    }

    /**
     * @param  list<SourceRow>  $source
     * @return array{review: Review, fingerprint: string}
     */
    public function inspect(array $source): array
    {
        $dates = array_count_values(array_filter(array_column($source, 'date'), 'is_string'));
        $existing = Holiday::query()->get(['id', 'date', 'name'])
            ->keyBy(fn (Holiday $holiday) => $holiday->date->toDateString());
        $rows = $identity = [];
        $totals = ['create' => 0, 'update' => 0, 'unchanged' => 0, 'invalid' => 0];

        foreach ($source as $row) {
            $date = $row['date'];
            $holiday = $date === null ? null : $existing->get($date);
            if ($date !== null && $dates[$date] > 1) {
                $row['errors'][] = 'Tanggal muncul lebih dari sekali di file.';
            }

            $action = match (true) {
                $row['errors'] !== [] => 'invalid',
                $holiday === null => 'create',
                $holiday->name !== $row['name'] => 'update',
                default => 'unchanged',
            };

            $rows[] = [
                'row' => $row['row'],
                'date' => $date,
                'name' => $row['name'],
                'errors' => $row['errors'],
                'action' => $action,
            ];
            $totals[$action]++;
            $identity[] = [$date, $holiday?->id, $holiday?->name];
        }

        $review = ['rows' => $rows, 'totals' => $totals];

        return [
            'review' => $review,
            'fingerprint' => hash('sha256', json_encode([$review, $identity], JSON_THROW_ON_ERROR)),
        ];
    }

    private function date(Cell $cell, int $calendar): ?string
    {
        if ($cell->getDataType() === DataType::TYPE_FORMULA) {
            return null;
        }

        $value = $cell->getValue();
        if ((is_float($value) || is_int($value)) && $value >= 1 && $value <= 2958465 && Date::isDateTime($cell, $value)) {
            $value = Date::excelToDateTimeObject($value, 'Asia/Jakarta', $calendar)->format('Y-m-d');
        }
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if (! preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)) {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed !== false && $parsed->format('Y-m-d') === $value ? $value : null;
    }

    private function text(Cell $cell): string
    {
        $value = $cell->getValue();

        return is_scalar($value) || $value instanceof \Stringable ? trim((string) $value) : '';
    }
}
