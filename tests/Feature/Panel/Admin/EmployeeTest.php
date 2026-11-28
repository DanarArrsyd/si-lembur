<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Overtime;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

const EMPLOYEES_URL = '/panel/admin/employees';

it('limits the employee master and its mutations to active administrators', function () {
    $employee = Employee::factory()->create();
    $target = EMPLOYEES_URL.'/'.$employee->id;

    $this->get(EMPLOYEES_URL)->assertRedirect('/login');
    $supervisor = User::factory()->supervisor($employee->department)->create();
    $this->actingAs($supervisor)->get(EMPLOYEES_URL)->assertForbidden();
    $this->post(EMPLOYEES_URL, [])->assertForbidden();
    $this->patch($target, [])->assertForbidden();
    $this->patch($target.'/status', [])->assertForbidden();
    $this->get('/api/departments/'.$employee->department_id.'/employees')->assertOk();
});

it('combines name or NIK, status, and department filters and keeps them in pagination', function () {
    $production = Department::factory()->create();
    $archive = Department::factory()->create(['is_active' => false]);
    $matching = Employee::factory()->for($production)->create(['nik' => '0000123', 'name' => 'Ana']);
    Employee::factory()->count(25)->for($production)->sequence(fn ($sequence) => ['name' => 'Ana '.($sequence->index + 1)])->create();
    Employee::factory()->for($archive)->create(['name' => 'Ana', 'is_active' => false]);
    Employee::factory()->for($production)->create(['name' => 'Ana', 'is_active' => false]);

    $this->actingAs(User::factory()->admin()->create());
    $this->get(EMPLOYEES_URL.'?q=Ana&department_id='.$production->id.'&status=active')
        ->assertInertia(fn (Assert $page) => $page->component('panel/admin/employees')
            ->where('filters', ['q' => 'Ana', 'department_id' => $production->id, 'status' => 'active'])
            ->has('employees.data', 25)->where('employees.total', 26)
            ->where('employees.next_page_url', fn ($url) => str_contains($url, 'q=Ana') && str_contains($url, 'status=active'))
            ->has('departments', 2));
    $this->get(EMPLOYEES_URL.'?q=00123&status=active')->assertInertia(fn (Assert $page) => $page
        ->has('employees.data', 1)->where('employees.data.0.id', $matching->id));
});

it('creates employees with a text NIK and rejects duplicate or inactive department details', function () {
    $active = Department::factory()->create();
    $inactive = Department::factory()->create(['is_active' => false]);
    $admin = User::factory()->admin()->create();
    $input = ['nik' => '0000123', 'name' => 'Dwi', 'department_id' => $active->id];

    $this->actingAs($admin)->from(EMPLOYEES_URL)->post(EMPLOYEES_URL, [...$input, 'is_active' => false])
        ->assertRedirect(EMPLOYEES_URL)->assertSessionHasNoErrors();
    $employee = Employee::query()->sole();
    expect($employee)->nik->toBe('0000123')->is_active->toBeTrue();
    $this->post(EMPLOYEES_URL, $input)->assertSessionHasErrors('nik');
    $this->post(EMPLOYEES_URL, [...$input, 'nik' => '0000124', 'department_id' => $inactive->id])
        ->assertSessionHasErrors('department_id');
    $this->post(EMPLOYEES_URL, [...$input, 'nik' => 12345])->assertSessionHasErrors('nik');
    $this->assertDatabaseCount('employees', 1);

    $log = AuditLog::query()->where('action', 'employee.created')->sole();
    expect($log->user_id)->toBe($admin->id)->and($log->after)->toMatchArray($input);
});

it('moves a worker in the public lookup and preserves their historical department and audit', function () {
    $old = Department::factory()->create();
    $new = Department::factory()->create();
    $employee = Employee::factory()->for($old)->create(['nik' => 'NIK-A1']);
    $overtime = Overtime::factory()->for($employee)->create();
    $admin = User::factory()->admin()->create();
    $other = Employee::factory()->for($new)->create(['nik' => 'NIK-B1']);
    $input = ['nik' => $employee->nik, 'name' => 'Nama baru', 'department_id' => $new->id];

    $target = EMPLOYEES_URL.'/'.$employee->id.'?status=active&department_id='.$old->id;
    $this->actingAs($admin)->from(EMPLOYEES_URL)->patch($target, [...$input, 'nik' => strtolower($other->nik)])
        ->assertSessionHasErrors('nik');
    $this->patch($target, $input)->assertRedirect(EMPLOYEES_URL.'?department_id='.$old->id.'&status=active');
    $this->get('/api/departments/'.$old->id.'/employees')->assertExactJson([]);
    $this->get('/api/departments/'.$new->id.'/employees')->assertJsonFragment(['id' => $employee->id, 'name' => 'Nama baru']);

    expect($overtime->fresh()->department_id)->toBe($old->id)
        ->and($employee->fresh()->department_id)->toBe($new->id);
    $this->get('/panel/overtimes?month=2026-11')->assertInertia(fn (Assert $page) => $page
        ->where('history.data.0.id', $overtime->id)
        ->where('history.data.0.department.id', $old->id));
    $log = AuditLog::query()->where('action', 'employee.updated')->sole();
    expect($log->before)->toMatchArray(['department_id' => $old->id])
        ->and($log->after)->toMatchArray(['department_id' => $new->id]);
});

it('rejects a transfer or reactivation into an inactive department but permits a historical name correction', function () {
    $active = Department::factory()->create();
    $archive = Department::factory()->create(['is_active' => false]);
    $worker = Employee::factory()->for($active)->create();
    $archived = Employee::factory()->for($archive)->create(['is_active' => false]);
    $this->actingAs(User::factory()->admin()->create())->from(EMPLOYEES_URL);
    $this->patch(EMPLOYEES_URL.'/'.$worker->id, ['nik' => $worker->nik, 'name' => $worker->name, 'department_id' => $archive->id])
        ->assertSessionHasErrors('department_id');
    $this->patch(EMPLOYEES_URL.'/'.$archived->id.'/status', ['is_active' => true])
        ->assertSessionHasErrors('is_active');
    $this->patch(EMPLOYEES_URL.'/'.$archived->id, ['nik' => $archived->nik, 'name' => 'Nama diperbaiki', 'department_id' => $archive->id])
        ->assertSessionHasNoErrors();
    expect($archived->fresh())->is_active->toBeFalse()->name->toBe('Nama diperbaiki');
});

it('deactivates and reactivates without deleting history or duplicating audit on retries', function () {
    $employee = Employee::factory()->create();
    $overtime = Overtime::factory()->for($employee)->create();
    $this->actingAs(User::factory()->admin()->create());
    $url = EMPLOYEES_URL.'/'.$employee->id.'/status';
    $public = '/api/departments/'.$employee->department_id.'/employees';

    $this->patch($url, ['is_active' => false])->assertRedirect(EMPLOYEES_URL);
    $this->patch($url, ['is_active' => false])->assertRedirect(EMPLOYEES_URL);
    $this->get($public)->assertExactJson([]);
    $this->patch($url, ['is_active' => true])->assertRedirect(EMPLOYEES_URL);
    $this->get($public)->assertJsonFragment(['id' => $employee->id]);

    expect($overtime->fresh()->employee_id)->toBe($employee->id);
    expect(AuditLog::query()->where('action', 'employee.deactivated')->sole()->after)->toMatchArray(['is_active' => false])
        ->and(AuditLog::query()->where('action', 'employee.reactivated')->sole()->after)->toMatchArray(['is_active' => true]);
});
