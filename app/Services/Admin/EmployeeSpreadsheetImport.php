<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * @phpstan-type SourceRow array{row: int, nik: string, name: string, department: string, errors: list<string>}
 * @phpstan-type ReviewRow array{row: int, nik: string, name: string, department: string, errors: list<string>, action: 'create'|'update'|'unchanged'|'invalid'}
 * @phpstan-type Review array{rows: list<ReviewRow>, totals: array{create: int, update: int, unchanged: int, invalid: int}}
 * @phpstan-type Change array{nik: string, name: string, departmentId: int, employee: Employee|null}
 */
final class EmployeeSpreadsheetImport
{
    public function __construct(private readonly BoundedXlsxReader $reader) {}

    /** @return list<SourceRow> */
    public function read(string $path): array
    {
        $workbook = $this->reader->firstSheet($path, ['A', 'B', 'C']);
        try {
            $sheet = $workbook->getSheet(0);
            $headers = array_map(fn (string $column) => Str::lower($this->text($sheet->getCell($column.'1'))), ['A', 'B', 'C']);

            if ($headers !== ['nik', 'nama', 'departemen']) {
                throw ValidationException::withMessages(['file' => 'Baris pertama harus berisi kolom NIK, Nama, dan Departemen secara berurutan.']);
            }

            $rows = [];
            $lastRow = $sheet->getHighestDataRow();
            for ($index = 2; $index <= $lastRow; $index++) {
                $nik = $sheet->getCell('A'.$index);
                $name = $sheet->getCell('B'.$index);
                $department = $sheet->getCell('C'.$index);
                if ($this->blank($nik) && $this->blank($name) && $this->blank($department)) {
                    continue;
                }

                $rows[] = [
                    'row' => $index,
                    'nik' => mb_substr($this->text($nik), 0, 30),
                    'name' => mb_substr($this->text($name), 0, 150),
                    'department' => mb_substr($this->text($department), 0, 100),
                    'errors' => $this->cellErrors($nik, $name, $department),
                ];
            }
        } finally {
            $workbook->disconnectWorksheets();
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'File belum berisi data karyawan.']);
        }

        return $rows;
    }

    /**
     * @param  list<SourceRow>  $source
     * @return array{review: Review, fingerprint: string, changes: list<Change>}
     */
    public function inspect(array $source, bool $lock = false): array
    {
        $keys = array_map(fn (array $row) => Str::lower($row['nik']), $source);
        $counts = array_count_values($keys);
        // Kunci karyawan dulu, lalu departemen, sesuai urutan mutasi master.
        $employees = Employee::query()->whereIn(DB::raw('LOWER(nik)'), array_values(array_unique($keys)))
            ->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['id', 'nik', 'name', 'department_id', 'is_active'])
            ->keyBy(fn (Employee $employee) => Str::lower($employee->nik));
        $departments = Department::query()->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['id', 'code', 'name', 'is_active']);

        $rows = $changes = $identity = [];
        $totals = ['create' => 0, 'update' => 0, 'unchanged' => 0, 'invalid' => 0];
        foreach ($source as $index => $row) {
            $key = $keys[$index];
            $errors = $row['errors'];

            if ($key !== '' && $counts[$key] > 1) {
                $errors[] = 'NIK muncul lebih dari sekali di file.';
            }

            $departmentName = Str::lower($row['department']);
            $matches = $departments->filter(fn (Department $department) => Str::lower($department->code) === $departmentName
                || Str::lower($department->name) === $departmentName);
            $department = $matches->count() === 1 ? $matches->first() : null;
            if ($departmentName !== '') {
                $error = match (true) {
                    $matches->count() > 1 => 'Departemen cocok dengan lebih dari satu data. Gunakan kode departemen.',
                    $department === null => 'Departemen tidak ditemukan.',
                    ! $department->is_active => 'Departemen tidak aktif.',
                    default => null,
                };
                if ($error !== null) {
                    $errors[] = $error;
                }
            }

            $employee = $employees->get($key);
            $action = 'invalid';
            if ($errors === [] && $department !== null) {
                $action = match (true) {
                    $employee === null => 'create',
                    $employee->name !== $row['name'] || $employee->department_id !== $department->id => 'update',
                    default => 'unchanged',
                };

                if ($action !== 'unchanged') {
                    $changes[] = [
                        'nik' => $employee->nik ?? $row['nik'],
                        'name' => $row['name'],
                        'departmentId' => $department->id,
                        'employee' => $employee,
                    ];
                }
            }
            $totals[$action]++;
            $rows[] = [
                'row' => $row['row'],
                'nik' => $row['nik'],
                'name' => $row['name'],
                'department' => $department->name ?? $row['department'],
                'errors' => $errors,
                'action' => $action,
            ];
            $identity[] = [$department?->id, $employee?->only(['id', 'nik', 'name', 'department_id', 'is_active'])];
        }

        $review = ['rows' => $rows, 'totals' => $totals];

        return [
            'review' => $review,
            'fingerprint' => hash('sha256', json_encode([$review, $identity], JSON_THROW_ON_ERROR)),
            'changes' => $changes,
        ];
    }

    /** @return list<string> */
    private function cellErrors(Cell $nik, Cell $name, Cell $department): array
    {
        foreach ([$nik, $name, $department] as $cell) {
            if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                return ['Gunakan nilai teks, bukan formula.'];
            }
        }

        $errors = [];
        foreach ([[$nik, 'NIK', 30], [$name, 'Nama', 150], [$department, 'Departemen', 100]] as [$cell, $label, $max]) {
            $value = $this->text($cell);
            if ($value === '') {
                $errors[] = $label.' wajib diisi.';
            } elseif (! in_array($cell->getDataType(), [DataType::TYPE_STRING, DataType::TYPE_INLINE, DataType::TYPE_STRING2], true)) {
                $errors[] = $label.' harus berformat teks.';
            } elseif (mb_strlen($value) > $max) {
                $errors[] = "{$label} maksimal {$max} karakter.";
            }
        }

        return $errors;
    }

    private function blank(Cell $cell): bool
    {
        $value = $cell->getValue();

        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function text(Cell $cell): string
    {
        if ($cell->getDataType() === DataType::TYPE_FORMULA) {
            return '';
        }

        $value = $cell->getValue();

        return is_scalar($value) || $value instanceof \Stringable ? trim((string) $value) : '';
    }
}
