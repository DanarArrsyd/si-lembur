<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Overtime;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

const EMPLOYEE_IMPORT_URL = '/panel/admin/employees/import';

/** @param list<list<string|int|float|null>> $rows */
function employeeImportWorkbook(array $rows): UploadedFile
{
    $file = tempnam(sys_get_temp_dir(), 'si-lembur-employee-');
    $sheet = new Spreadsheet;

    try {
        foreach ($rows as $index => $values) {
            foreach ($values as $column => $value) {
                if ($value !== null) {
                    $coordinate = chr(65 + $column).($index + 1);
                    $sheet->getActiveSheet()->setCellValueExplicit($coordinate, $value, match (true) {
                        is_int($value), is_float($value) => DataType::TYPE_NUMERIC,
                        str_starts_with($value, '=') => DataType::TYPE_FORMULA,
                        default => DataType::TYPE_STRING,
                    });
                }
            }
        }
        (new Xlsx($sheet))->setPreCalculateFormulas(false)->save($file);
        $content = file_get_contents($file);
        expect($content)->toBeString();

        return UploadedFile::fake()->createWithContent('karyawan.xlsx', $content);
    } finally {
        $sheet->disconnectWorksheets();
        unlink($file);
    }
}

function employeeImportToken(TestResponse $response): string
{
    $response->assertRedirect();
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $parameters);
    expect($parameters)->toHaveKey('preview');

    return $parameters['preview'];
}

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->department = Department::factory()->create(['code' => 'PRD', 'name' => 'Produksi']);
    $this->heading = ['NIK', 'Nama', 'Departemen'];
});

it('requires administrator access on the import page, preview, and confirmation', function () {
    $this->get(EMPLOYEE_IMPORT_URL)->assertRedirect('/login');
    $this->actingAs(User::factory()->supervisor($this->department)->create())
        ->get(EMPLOYEE_IMPORT_URL)->assertForbidden();
    $this->post(EMPLOYEE_IMPORT_URL.'/preview')->assertForbidden();
    $this->post(EMPLOYEE_IMPORT_URL.'/confirm')->assertForbidden();
});

it('previews without mutating then upserts text NIKs with status, history, and one audit per change', function () {
    $previous = Department::factory()->create(['code' => 'QC']);
    $existing = Employee::factory()->for($previous)->create(['nik' => 'KMI01', 'is_active' => false]);
    $overtime = Overtime::factory()->for($existing)->create();
    Employee::factory()->for($this->department)->create(['nik' => '0002', 'name' => 'Tetap']);
    $this->actingAs($this->admin);
    $token = employeeImportToken($this->post(EMPLOYEE_IMPORT_URL.'/preview', ['file' => employeeImportWorkbook([
        $this->heading,
        ['0001', 'Ayu Baru', 'PRD'],
        ['kmi01', 'Nama Dikoreksi', 'Produksi'],
        ['0002', 'Tetap', 'PRD'],
    ])]));
    $this->assertDatabaseCount('employees', 2);
    $this->assertDatabaseCount('audit_logs', 0);
    $this->get(EMPLOYEE_IMPORT_URL.'?preview='.$token)->assertInertia(fn (Assert $page) => $page
        ->component('panel/admin/employee-import')
        ->where('preview.token', $token)
        ->where('preview.totals', ['create' => 1, 'update' => 1, 'unchanged' => 1, 'invalid' => 0])
        ->where('preview.rows.0.nik', '0001')
        ->where('preview.rows.1.action', 'update')
        ->where('preview.rows.2.action', 'unchanged'));

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->post(EMPLOYEE_IMPORT_URL.'/confirm', ['token' => $token])->assertRedirect('/panel/admin/employees')->assertSessionHasNoErrors();
    }
    $this->assertDatabaseCount('employees', 3);
    $this->assertDatabaseHas('employees', ['nik' => '0001', 'is_active' => true]);
    expect($existing->fresh())->nik->toBe('KMI01')->name->toBe('Nama Dikoreksi')->is_active->toBeFalse()
        ->department_id->toBe($this->department->id)
        ->and($overtime->fresh()->department_id)->toBe($previous->id);
    $this->assertDatabaseCount('audit_logs', 3);
    expect(AuditLog::query()->where('action', 'employee.imported')->sole()->after)->toMatchArray(['created' => 1, 'updated' => 1, 'unchanged' => 1]);
});

it('reports formula, numeric NIK, duplicate NIK, ambiguous and inactive departments by row', function () {
    Department::factory()->create(['code' => 'PRD2', 'name' => 'Produksi']);
    Department::factory()->create(['code' => 'NON', 'name' => 'Arsip', 'is_active' => false]);
    $this->actingAs($this->admin);
    $token = employeeImportToken($this->post(EMPLOYEE_IMPORT_URL.'/preview', ['file' => employeeImportWorkbook([
        $this->heading,
        ['FORMULA', '=1+1', 'PRD'],
        [123, 'NIK angka', 'PRD'],
        ['DUP1', 'Duplikat satu', 'PRD'],
        ['dup1', 'Duplikat dua', 'PRD'],
        ['AMB', 'Departemen ambigu', 'Produksi'],
        ['OFF', 'Departemen nonaktif', 'NON'],
        ['OK', 'Baris valid', 'PRD'],
    ])]));
    $this->get(EMPLOYEE_IMPORT_URL.'?preview='.$token)->assertInertia(fn (Assert $page) => $page
        ->where('preview.totals.invalid', 6)
        ->where('preview.totals.create', 1)
        ->where('preview.rows.0.row', 2)->where('preview.rows.0.errors.0', 'Gunakan nilai teks, bukan formula.')
        ->where('preview.rows.1.row', 3)->where('preview.rows.1.errors.0', 'NIK harus berformat teks.')
        ->where('preview.rows.2.errors.0', 'NIK muncul lebih dari sekali di file.')
        ->where('preview.rows.3.errors.0', 'NIK muncul lebih dari sekali di file.')
        ->where('preview.rows.4.errors.0', 'Departemen cocok dengan lebih dari satu data. Gunakan kode departemen.')
        ->where('preview.rows.5.errors.0', 'Departemen tidak aktif.'));
    $this->from(EMPLOYEE_IMPORT_URL.'?preview='.$token)
        ->post(EMPLOYEE_IMPORT_URL.'/confirm', ['token' => $token])
        ->assertSessionHasErrors('import');
    $this->assertDatabaseCount('employees', 0);
    $this->assertDatabaseCount('audit_logs', 0);
});

it('rejects broken workbooks, incorrect headers, and oversized uploads', function () {
    $this->actingAs($this->admin)->from(EMPLOYEE_IMPORT_URL);
    foreach ([
        UploadedFile::fake()->createWithContent('rusak.xlsx', 'invalid'),
        employeeImportWorkbook([['No', 'Nama', 'Departemen'], ['A', 'Nama', 'PRD']]),
        UploadedFile::fake()->create('besar.xlsx', 2049),
    ] as $file) {
        $this->post(EMPLOYEE_IMPORT_URL.'/preview', ['file' => $file])->assertSessionHasErrors('file');
    }
    $this->assertDatabaseCount('employees', 0);
});

it('revalidates the entire batch when the department or an employee changes after preview', function () {
    $second = Department::factory()->create(['code' => 'QC']);
    $employee = Employee::factory()->for($this->department)->create(['nik' => 'EDIT']);
    $this->actingAs($this->admin);
    $rows = [$this->heading, ['NEW', 'Baru', 'QC'], ['EDIT', 'Dari file', 'PRD']];
    $first = employeeImportToken($this->post(EMPLOYEE_IMPORT_URL.'/preview', ['file' => employeeImportWorkbook($rows)]));
    $employee->update(['name' => 'Dari Admin lain']);
    $this->from(EMPLOYEE_IMPORT_URL.'?preview='.$first)->post(EMPLOYEE_IMPORT_URL.'/confirm', ['token' => $first])->assertSessionHasErrors('import');

    $secondToken = employeeImportToken($this->post(EMPLOYEE_IMPORT_URL.'/preview', ['file' => employeeImportWorkbook($rows)]));
    $second->update(['is_active' => false]);
    $this->from(EMPLOYEE_IMPORT_URL.'?preview='.$secondToken)->post(EMPLOYEE_IMPORT_URL.'/confirm', ['token' => $secondToken])->assertSessionHasErrors('import');
    expect($employee->fresh()->name)->toBe('Dari Admin lain');
    $this->assertDatabaseCount('employees', 1);
    $this->assertDatabaseCount('audit_logs', 0);
});

it('binds a preview to the uploader and expires it after 30 minutes', function () {
    $this->actingAs($this->admin);
    $token = employeeImportToken($this->post(EMPLOYEE_IMPORT_URL.'/preview', ['file' => employeeImportWorkbook([
        $this->heading, ['A', 'Ayu', 'PRD'],
    ])]));
    $this->actingAs(User::factory()->admin()->create())->get(EMPLOYEE_IMPORT_URL.'?preview='.$token)->assertNotFound();
    $this->post(EMPLOYEE_IMPORT_URL.'/confirm', ['token' => $token])->assertNotFound();

    $this->actingAs($this->admin)->travel(31)->minutes();
    $this->from(EMPLOYEE_IMPORT_URL)->post(EMPLOYEE_IMPORT_URL.'/confirm', ['token' => $token])->assertSessionHasErrors('import');
    $this->assertDatabaseCount('employees', 0);
});

it('limits data rows before staging any preview', function () {
    $rows = array_fill(0, 502, []);
    $rows[0] = $this->heading;
    $rows[501] = ['TOOFAR', 'Lewat batas baris', 'PRD'];

    $this->actingAs($this->admin)->from(EMPLOYEE_IMPORT_URL)
        ->post(EMPLOYEE_IMPORT_URL.'/preview', ['file' => employeeImportWorkbook($rows)])
        ->assertSessionHasErrors(['file' => 'File boleh berisi paling banyak 500 baris data setelah judul.']);
    $this->assertDatabaseCount('employee_import_previews', 0);
});

it('rolls back all changes and leaves the preview retryable if the import audit fails', function () {
    $this->actingAs($this->admin);
    $token = employeeImportToken($this->post(EMPLOYEE_IMPORT_URL.'/preview', ['file' => employeeImportWorkbook([
        $this->heading, ['A1', 'Ayu', 'PRD'], ['A2', 'Ani', 'PRD'],
    ])]));
    $this->partialMock(AuditLogger::class, function ($mock) {
        $mock->shouldReceive('log')->withArgs(fn (string $action) => $action === 'employee.imported')
            ->once()->andThrow(new RuntimeException('Simulated audit failure'));
        $mock->shouldReceive('log')->withArgs(fn (string $action) => $action === 'employee.imported')
            ->once()->passthru();
    });

    $this->post(EMPLOYEE_IMPORT_URL.'/confirm', ['token' => $token])->assertInternalServerError();
    $this->assertDatabaseCount('employees', 0);
    $this->assertDatabaseCount('audit_logs', 0);
    $this->assertDatabaseHas('employee_import_previews', ['id' => $token, 'confirmed_at' => null]);

    $this->post(EMPLOYEE_IMPORT_URL.'/confirm', ['token' => $token])->assertRedirect('/panel/admin/employees');
    $this->assertDatabaseCount('employees', 2);
    $this->assertDatabaseCount('audit_logs', 3);
});
