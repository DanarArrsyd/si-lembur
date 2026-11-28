<?php

declare(strict_types=1);

use App\Enums\DayType;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Overtime;
use App\Models\User;
use Illuminate\Http\Testing\File;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

const HOLIDAY_IMPORT_URL = '/panel/admin/holidays/import';

function holidayWorkbook(array $rows, int $excelCalendar = Date::CALENDAR_WINDOWS_1900): File
{
    $sheet = new Spreadsheet;
    $sheet->setExcelCalendar($excelCalendar);
    $previousCalendar = Date::getExcelCalendar();
    Date::setExcelCalendar($excelCalendar);
    try {
        foreach ([['Tanggal', 'Nama'], ...$rows] as $index => [$date, $name]) {
            $row = $index + 1;
            $active = $sheet->getActiveSheet();
            $active->setCellValue("A{$row}", $date instanceof DateTimeInterface ? Date::PHPToExcel($date) : $date);
            if ($date instanceof DateTimeInterface) {
                $active->getStyle("A{$row}")->getNumberFormat()->setFormatCode('yyyy-mm-dd');
            }
            $active->setCellValue("B{$row}", $name);
        }
        $file = File::create('kalender.xlsx');
        (new Xlsx($sheet))->save($file->getPathname());

        return $file;
    } finally {
        Date::setExcelCalendar($previousCalendar);
        $sheet->disconnectWorksheets();
    }
}

function holidayPreviewToken(TestResponse $response): string
{
    $response->assertRedirect();
    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query['preview'] ?? null)->toBeString();

    return $query['preview'];
}

it('prohibits all import routes for supervisors', function () {
    $this->actingAs(User::factory()->supervisor()->create())->get(HOLIDAY_IMPORT_URL)->assertForbidden();
    $this->post(HOLIDAY_IMPORT_URL.'/preview')->assertForbidden();
    $this->post(HOLIDAY_IMPORT_URL.'/confirm')->assertForbidden();
});

it('previews ISO and native Excel dates, then applies additions and renames only once', function () {
    Holiday::factory()->create(['date' => '2026-11-19', 'name' => 'Lama']);
    $employee = Employee::factory()->create();
    $renameOnly = Overtime::factory()->for($employee)->create(['overtime_date' => '2026-11-19']);
    $pending = Overtime::factory()->for($employee)->create(['overtime_date' => '2026-11-20']);
    $this->actingAs(User::factory()->create());
    $token = holidayPreviewToken($this->post(HOLIDAY_IMPORT_URL.'/preview', [
        'file' => holidayWorkbook([['2026-11-19', 'Nama baru'], [new DateTimeImmutable('2026-11-20'), 'Libur pabrik']], Date::CALENDAR_MAC_1904),
    ])->assertSessionHasNoErrors());
    $this->get(HOLIDAY_IMPORT_URL.'?preview='.$token)
        ->assertInertia(fn (Assert $page) => $page->component('panel/admin/holiday-import')
            ->where('preview.totals.create', 1)->where('preview.totals.update', 1)
            ->where('preview.rows.1.date', '2026-11-20'));
    $this->assertDatabaseCount('holidays', 1);
    $this->assertDatabaseCount('audit_logs', 0);

    $this->post(HOLIDAY_IMPORT_URL.'/confirm', ['token' => $token])->assertRedirect('/panel/admin/holidays')->assertSessionHasNoErrors();
    $this->post(HOLIDAY_IMPORT_URL.'/confirm', ['token' => $token])->assertRedirect('/panel/admin/holidays')->assertSessionHasNoErrors();
    $this->assertDatabaseCount('holidays', 2);
    expect($pending->refresh()->day_type)->toBe(DayType::HARI_LIBUR)
        ->and($renameOnly->refresh()->day_type)->toBe(DayType::HARI_KERJA)
        ->and(AuditLog::query()->where('action', 'holiday.imported')->count())->toBe(1);
});

it('reports duplicates, formulas, invalid dates, plain numbers and missing names by row', function () {
    $this->actingAs(User::factory()->create());
    $token = holidayPreviewToken($this->post(HOLIDAY_IMPORT_URL.'/preview', [
        'file' => holidayWorkbook([
            ['2026-11-19', 'Satu'], [new DateTimeImmutable('2026-11-19'), 'Dua'],
            ['2026-02-30', 'Tidak valid'], ['=TODAY()', 'Formula'], [46000, 'Angka'], ['2026-11-20', null],
        ]),
    ])->assertSessionHasNoErrors());
    $this->get(HOLIDAY_IMPORT_URL.'?preview='.$token)
        ->assertInertia(fn (Assert $page) => $page->where('preview.totals.invalid', 6)->has('preview.rows', 6)
            ->where('preview.rows.0.row', 2)->where('preview.rows.5.row', 7));
    $this->post(HOLIDAY_IMPORT_URL.'/confirm', ['token' => $token])->assertSessionHasErrors('import');
    $this->assertDatabaseCount('holidays', 0);
});

it('rejects an invalid workbook and requires a fresh preview if calendar data changes', function () {
    $actor = User::factory()->create();
    $this->actingAs($actor)->post(HOLIDAY_IMPORT_URL.'/preview', ['file' => File::createWithContent('bad.xlsx', 'invalid')])
        ->assertSessionHasErrors('file');
    $token = holidayPreviewToken($this->post(HOLIDAY_IMPORT_URL.'/preview', [
        'file' => holidayWorkbook([['2026-11-19', 'Impor']]),
    ])->assertSessionHasNoErrors());
    $this->actingAs(User::factory()->create())->get(HOLIDAY_IMPORT_URL.'?preview='.$token)->assertNotFound();
    $this->post(HOLIDAY_IMPORT_URL.'/confirm', ['token' => $token])->assertNotFound();
    Holiday::factory()->create(['date' => '2026-11-19', 'name' => 'Baru dibuat']);
    $this->actingAs($actor)->post(HOLIDAY_IMPORT_URL.'/confirm', ['token' => $token])->assertSessionHasErrors('import');
    expect(Holiday::query()->sole()->name)->toBe('Baru dibuat');

    $this->travel(31)->minutes();
    $this->post(HOLIDAY_IMPORT_URL.'/confirm', ['token' => $token])->assertSessionHasErrors('import');
    $this->travelBack();
});

it('keeps a failed batch retryable and rolls back all dates and overtime changes', function () {
    $this->actingAs(User::factory()->create());
    $pending = Overtime::factory()->create(['overtime_date' => '2026-11-19']);
    $token = holidayPreviewToken($this->post(HOLIDAY_IMPORT_URL.'/preview', [
        'file' => holidayWorkbook([['2026-11-19', 'Satu'], ['2026-11-20', 'Dua']]),
    ])->assertSessionHasNoErrors());
    $failAudit = true;
    AuditLog::creating(function (AuditLog $log) use (&$failAudit) {
        if ($failAudit && $log->action === 'holiday.imported') {
            throw new RuntimeException('Audit unavailable');
        }
    });
    $this->withoutExceptionHandling();
    expect(fn () => $this->post(HOLIDAY_IMPORT_URL.'/confirm', ['token' => $token]))
        ->toThrow(RuntimeException::class, 'Audit unavailable');

    $this->assertDatabaseCount('holidays', 0);
    expect($pending->refresh()->day_type)->toBe(DayType::HARI_KERJA);
    $failAudit = false;
    $this->post(HOLIDAY_IMPORT_URL.'/confirm', ['token' => $token])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('holidays', 2);
});
