<?php

declare(strict_types=1);

namespace App\Services\Admin;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Reader\Exception as SpreadsheetReadException;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use ZipArchive;

final class BoundedXlsxReader
{
    public const MAX_UPLOAD_KB = 2048;

    public const MAX_DATA_ROWS = 500;

    private const MAX_EXPANDED_BYTES = 16 * 1024 * 1024;

    private const MAX_ARCHIVE_ENTRIES = 256;

    /** @param list<string> $columns */
    public function firstSheet(string $path, array $columns, bool $readFormats = false): Spreadsheet
    {
        $this->checkArchive($path);

        $reader = (new Xlsx)->setReadDataOnly(! $readFormats)->setReadEmptyCells(false);
        $reader->setReadFilter(new class($columns) implements IReadFilter
        {
            /** @param list<string> $columns */
            public function __construct(private readonly array $columns) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= BoundedXlsxReader::MAX_DATA_ROWS + 1 && in_array($columnAddress, $this->columns, true);
            }
        });

        try {
            $sheet = $reader->listWorksheetInfo($path)[0] ?? null;
            if ($sheet === null) {
                throw $this->unreadable();
            }

            if ($sheet['totalRows'] > self::MAX_DATA_ROWS + 1) {
                throw ValidationException::withMessages(['file' => 'File boleh berisi paling banyak 500 baris data setelah judul.']);
            }

            return $reader->setLoadSheetsOnly($sheet['worksheetName'])->load($path);
        } catch (SpreadsheetReadException|Exception|\TypeError|\ValueError|\ErrorException) {
            throw $this->unreadable();
        }
    }

    private function checkArchive(string $path): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw $this->unreadable();
        }

        try {
            if ($archive->numFiles > self::MAX_ARCHIVE_ENTRIES) {
                throw $this->unreadable();
            }

            $bytes = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                if ($entry === false || ($bytes += $entry['size']) > self::MAX_EXPANDED_BYTES) {
                    throw $this->unreadable();
                }
            }
        } finally {
            $archive->close();
        }
    }

    private function unreadable(): ValidationException
    {
        return ValidationException::withMessages(['file' => 'File Excel tidak bisa dibaca. Unggah file .xlsx yang valid.']);
    }
}
