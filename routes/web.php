<?php

declare(strict_types=1);

use App\Http\Controllers\Panel\Admin\AuditLogController;
use App\Http\Controllers\Panel\Admin\DepartmentController;
use App\Http\Controllers\Panel\Admin\EmployeeController;
use App\Http\Controllers\Panel\Admin\EmployeeImportController;
use App\Http\Controllers\Panel\Admin\HolidayController;
use App\Http\Controllers\Panel\Admin\HolidayImportController;
use App\Http\Controllers\Panel\Admin\OvertimeSettingsController;
use App\Http\Controllers\Panel\Admin\UserController;
use App\Http\Controllers\Panel\ApprovalController;
use App\Http\Controllers\Panel\DashboardController;
use App\Http\Controllers\Panel\OvertimeFormController as PanelOvertimeFormController;
use App\Http\Controllers\Panel\OvertimeHistoryController;
use App\Http\Controllers\Public\EmployeeLookupController;
use App\Http\Controllers\Public\OvertimeFormController;
use App\Http\Controllers\Public\StatusCheckController;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', [OvertimeFormController::class, 'show'])->name('home');
Route::post('/lembur/periksa', [OvertimeFormController::class, 'preview'])
    ->middleware('throttle:public-overtime-preview')
    ->name('public.overtime.preview');
Route::post('/lembur', [OvertimeFormController::class, 'submit'])
    ->middleware('throttle:public-overtime-submit')
    ->name('public.overtime.submit');
Route::get('/lembur/sukses/{number}', [OvertimeFormController::class, 'success'])
    ->middleware('signed')
    ->name('public.success');

Route::get('/status', [StatusCheckController::class, 'show'])->name('public.status');
Route::get('/api/status', [StatusCheckController::class, 'index'])
    ->middleware('throttle:public-overtime-status')
    ->name('public.status.index');

// ARCHITECTURE.md §5: endpoint publik 60/menit per IP.
Route::get('/api/departments/{department}/employees', EmployeeLookupController::class)
    ->middleware('throttle:public-employee-lookup')
    ->name('public.employees');

Route::middleware(['auth', 'role:ADMIN,SUPERVISOR'])->prefix('panel')->name('panel.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::prefix('approvals')->name('approvals.')->group(function () {
        Route::get('/', [ApprovalController::class, 'index'])->name('index');
        Route::post('/bulk-approve', [ApprovalController::class, 'bulkApprove'])->name('bulk-approve');
        Route::post('/{overtime}/approve', [ApprovalController::class, 'approve'])->can('approve', 'overtime')->name('approve');
        Route::post('/{overtime}/reject', [ApprovalController::class, 'reject'])->can('reject', 'overtime')->name('reject');
    });
    Route::get('/overtimes', [OvertimeHistoryController::class, 'index'])->name('overtimes.index');
    Route::get('/overtimes/create', [PanelOvertimeFormController::class, 'create'])->name('overtimes.create');
    Route::post('/overtimes', [PanelOvertimeFormController::class, 'store'])->name('overtimes.store');
    Route::get('/overtimes/{overtime}/edit', [PanelOvertimeFormController::class, 'edit'])->can('update', 'overtime')->name('overtimes.edit');
    Route::patch('/overtimes/{overtime}', [PanelOvertimeFormController::class, 'update'])->can('update', 'overtime')->name('overtimes.update');
    Route::post('/overtimes/{overtime}/cancel-approval', [OvertimeHistoryController::class, 'cancelApproval'])
        ->can('cancelApproval', 'overtime')
        ->name('overtimes.cancel-approval');
});

Route::middleware(['auth', 'role:ADMIN'])->prefix('panel/admin')->name('panel.admin.')->group(function () {
    Route::get('/departments', [DepartmentController::class, 'index'])->can('viewAny', Department::class)->name('departments.index');
    Route::post('/departments', [DepartmentController::class, 'store'])->can('create', Department::class)->name('departments.store');
    Route::patch('/departments/{department}', [DepartmentController::class, 'update'])->can('update', 'department')->name('departments.update');
    Route::patch('/departments/{department}/status', [DepartmentController::class, 'status'])->can('update', 'department')->name('departments.status');

    Route::get('/employees', [EmployeeController::class, 'index'])->can('viewMaster', Employee::class)->name('employees.index');
    Route::post('/employees', [EmployeeController::class, 'store'])->can('create', Employee::class)->name('employees.store');
    Route::get('/employees/import', [EmployeeImportController::class, 'index'])->can('viewMaster', Employee::class)->name('employees.import.index');
    Route::post('/employees/import/preview', [EmployeeImportController::class, 'preview'])->can('create', Employee::class)->name('employees.import.preview');
    Route::post('/employees/import/confirm', [EmployeeImportController::class, 'confirm'])->can('create', Employee::class)->name('employees.import.confirm');
    Route::patch('/employees/{employee}', [EmployeeController::class, 'update'])->can('update', 'employee')->name('employees.update');
    Route::patch('/employees/{employee}/status', [EmployeeController::class, 'status'])->can('update', 'employee')->name('employees.status');

    Route::get('/users', [UserController::class, 'index'])->can('viewAny', User::class)->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->can('create', User::class)->name('users.store');
    Route::patch('/users/{account}', [UserController::class, 'update'])->can('update', 'account')->name('users.update');
    Route::patch('/users/{account}/status', [UserController::class, 'status'])->can('update', 'account')->name('users.status');
    Route::patch('/users/{account}/password', [UserController::class, 'password'])->can('update', 'account')->name('users.password');

    Route::get('/holidays', [HolidayController::class, 'index'])->can('viewAny', Holiday::class)->name('holidays.index');
    Route::post('/holidays', [HolidayController::class, 'store'])->can('create', Holiday::class)->name('holidays.store');
    Route::patch('/holidays/weekly-rest', [HolidayController::class, 'weeklyRest'])
        ->can('manageWeeklyRest', Holiday::class)->name('holidays.weekly-rest');
    Route::get('/holidays/import', [HolidayImportController::class, 'index'])->can('viewAny', Holiday::class)->name('holidays.import.index');
    Route::post('/holidays/import/preview', [HolidayImportController::class, 'preview'])
        ->can('create', Holiday::class)->middleware('throttle:12,1,holiday-import')->name('holidays.import.preview');
    Route::post('/holidays/import/confirm', [HolidayImportController::class, 'confirm'])
        ->can('create', Holiday::class)->middleware('throttle:12,1,holiday-import')->name('holidays.import.confirm');
    Route::patch('/holidays/{holiday}', [HolidayController::class, 'update'])->can('update', 'holiday')->name('holidays.update');
    Route::delete('/holidays/{holiday}', [HolidayController::class, 'delete'])->can('delete', 'holiday')->name('holidays.delete');

    Route::get('/settings', [OvertimeSettingsController::class, 'index'])->can('viewAny', Setting::class)->name('settings.index');
    Route::patch('/settings', [OvertimeSettingsController::class, 'update'])->can('update', Setting::class)->name('settings.update');

    Route::get('/audit-logs', [AuditLogController::class, 'index'])->can('viewAny', AuditLog::class)->name('audit-logs.index');
    Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])->whereNumber('auditLog')->can('view', 'auditLog')->name('audit-logs.show');
});

require __DIR__.'/auth.php';
