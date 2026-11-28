<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Overtime;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

const DEPARTMENTS_URL = '/panel/admin/departments';

it('limits the master list and every write to active admins', function () {
    $department = Department::factory()->create();
    $url = DEPARTMENTS_URL.'/'.$department->id;

    $this->get(DEPARTMENTS_URL)->assertRedirect('/login');
    $this->actingAs(User::factory()->supervisor($department)->create())
        ->get(DEPARTMENTS_URL)->assertForbidden();
    $this->post(DEPARTMENTS_URL, [])->assertForbidden();
    $this->patch($url, [])->assertForbidden();
    $this->patch($url.'/status', [])->assertForbidden();
});

it('lists active and inactive departments with active dependencies', function () {
    $production = Department::factory()->create(['code' => 'PRD', 'name' => 'Produksi']);
    $inactive = Department::factory()->create(['code' => 'OLD', 'name' => 'Arsip', 'is_active' => false]);
    Employee::factory()->for($production)->create();
    Employee::factory()->for($production)->create(['is_active' => false]);
    User::factory()->supervisor($production)->create();

    $this->actingAs(User::factory()->admin()->create())->get(DEPARTMENTS_URL)
        ->assertInertia(fn (Assert $page) => $page->component('panel/admin/departments')
            ->has('departments', 2)
            ->where('departments.0.id', $inactive->id)
            ->where('departments.0.is_active', false)
            ->where('departments.1.id', $production->id)
            ->where('departments.1.active_employees_count', 1)
            ->where('departments.1.active_supervisors_count', 1));
});

it('creates and edits normalized department records with before and after audit', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->post(DEPARTMENTS_URL, ['code' => ' qc ', 'name' => ' Quality Control ', 'is_active' => false])
        ->assertRedirect(DEPARTMENTS_URL);

    $department = Department::query()->sole();
    $this->assertDatabaseHas('departments', ['id' => $department->id, 'code' => 'QC', 'name' => 'Quality Control', 'is_active' => true]);
    $this->patch(DEPARTMENTS_URL.'/'.$department->id, ['code' => 'qc', 'name' => 'Quality Assurance', 'is_active' => false])
        ->assertRedirect(DEPARTMENTS_URL);
    $this->patch(DEPARTMENTS_URL.'/'.$department->id, ['code' => 'QC', 'name' => 'Quality Assurance'])
        ->assertRedirect(DEPARTMENTS_URL);
    $this->assertDatabaseCount('audit_logs', 2);
    $log = AuditLog::query()->where('action', 'department.updated')->sole();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->before)->toMatchArray(['code' => 'QC', 'name' => 'Quality Control', 'is_active' => true])
        ->and($log->after)->toMatchArray(['code' => 'QC', 'name' => 'Quality Assurance', 'is_active' => true]);
});

it('rejects duplicate codes and titles that exceed the schema limits', function () {
    $existing = Department::factory()->create(['code' => 'QC']);
    $other = Department::factory()->create(['code' => 'MTC']);
    $this->actingAs(User::factory()->admin()->create())->from(DEPARTMENTS_URL);
    $this->post(DEPARTMENTS_URL, ['code' => 'qc', 'name' => 'Quality'])
        ->assertSessionHasErrors('code');
    $this->post(DEPARTMENTS_URL, ['code' => str_repeat('X', 21), 'name' => str_repeat('X', 101)])
        ->assertSessionHasErrors(['code', 'name']);
    $this->patch(DEPARTMENTS_URL.'/'.$other->id, ['code' => $existing->code, 'name' => 'Quality'])
        ->assertSessionHasErrors('code');
    $this->assertDatabaseCount('audit_logs', 0);
});

it('blocks deactivation with fresh active employee and supervisor counts', function () {
    $department = Department::factory()->create();
    $employee = Employee::factory()->for($department)->create();
    User::factory()->supervisor($department)->create();

    $this->actingAs(User::factory()->admin()->create())->from(DEPARTMENTS_URL)
        ->patch(DEPARTMENTS_URL.'/'.$department->id.'/status', ['is_active' => false])
        ->assertSessionHasErrors(['is_active' => 'Masih ada 1 karyawan aktif dan 1 Supervisor aktif. Pindahkan atau nonaktifkan terlebih dahulu.']);
    $employee->update(['is_active' => false]);
    $this->patch(DEPARTMENTS_URL.'/'.$department->id.'/status', ['is_active' => false])
        ->assertSessionHasErrors(['is_active' => 'Masih ada 0 karyawan aktif dan 1 Supervisor aktif. Pindahkan atau nonaktifkan terlebih dahulu.']);

    expect($department->fresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('audit_logs', 0);
});

it('deactivates and reactivates the same department without removing historical overtime or double auditing', function () {
    $department = Department::factory()->create();
    $employee = Employee::factory()->for($department)->create(['is_active' => false]);
    $overtime = Overtime::factory()->for($employee)->create();
    User::factory()->supervisor($department)->create(['is_active' => false]);

    $url = DEPARTMENTS_URL.'/'.$department->id.'/status';
    $this->actingAs(User::factory()->admin()->create())
        ->patch($url, ['is_active' => false])->assertRedirect(DEPARTMENTS_URL);
    $this->patch($url, ['is_active' => false])->assertRedirect(DEPARTMENTS_URL);
    $this->get('/api/departments/'.$department->id.'/employees')->assertNotFound();
    $this->get('/panel/overtimes?month=2026-11')->assertInertia(fn (Assert $page) => $page
        ->where('history.data.0.id', $overtime->id)
        ->where('history.data.0.department.id', $department->id));
    $this->patch($url, ['is_active' => true])->assertRedirect(DEPARTMENTS_URL);
    $this->get('/api/departments/'.$department->id.'/employees')->assertOk()->assertExactJson([]);

    expect($department->fresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('departments', 1);
    $this->assertDatabaseCount('overtimes', 1);
    expect(AuditLog::query()->where('action', 'department.deactivated')->sole()->after)->toMatchArray(['is_active' => false])
        ->and(AuditLog::query()->where('action', 'department.reactivated')->sole()->after)->toMatchArray(['is_active' => true]);
});
