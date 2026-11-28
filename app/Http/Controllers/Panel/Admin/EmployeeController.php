<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel\Admin;

use App\Http\Requests\Panel\Admin\SaveEmployeeRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\Admin\EmployeeManagement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class EmployeeController
{
    public function __construct(private readonly EmployeeManagement $employees) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $filters = $this->filters($request);
        $search = $filters['q'];
        $department = $filters['department_id'];
        $status = $filters['status'];

        $employees = Employee::query()
            ->select('id', 'nik', 'name', 'department_id', 'is_active')
            ->with('department:id,name,is_active')
            ->when($search !== null, fn ($query) => $query->where(
                fn ($query) => $query->whereLike('name', '%'.$search.'%')->orWhereLike('nik', '%'.$search.'%'),
            ))
            ->when($department !== null, fn ($query) => $query->where('department_id', $department))
            ->when($status !== null, fn ($query) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')->orderBy('id')
            ->paginate(25)
            ->appends($filters);

        if ($employees->currentPage() > $employees->lastPage()) {
            $request->session()->reflash();

            return redirect()->to($employees->url($employees->lastPage()));
        }

        return Inertia::render('panel/admin/employees', [
            'employees' => $employees,
            'departments' => Department::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'is_active']),
            'filters' => $filters,
        ]);
    }

    public function store(SaveEmployeeRequest $request): RedirectResponse
    {
        return $this->save($request);
    }

    public function update(SaveEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        return $this->save($request, $employee);
    }

    public function status(SaveEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $active = $request->boolean('is_active');

        return $this->apply(
            $request,
            fn () => $this->employees->setActive($this->actor($request), $employee, $active),
            $active ? 'Karyawan diaktifkan.' : 'Karyawan dinonaktifkan.',
        );
    }

    private function save(SaveEmployeeRequest $request, ?Employee $employee = null): RedirectResponse
    {
        return $this->apply(
            $request,
            fn () => $this->employees->save(
                $this->actor($request),
                (string) $request->string('nik'),
                (string) $request->string('name'),
                $request->integer('department_id'),
                $employee,
            ),
            $employee === null ? 'Karyawan ditambahkan.' : 'Data karyawan disimpan.',
        );
    }

    /** @param callable(): void $mutation */
    private function apply(SaveEmployeeRequest $request, callable $mutation, string $message): RedirectResponse
    {
        $params = $this->filters($request);
        $page = $request->integer('page', 1, strict: true);
        if ($page > 1) {
            $params['page'] = $page;
        }
        $redirect = to_route('panel.admin.employees.index', $params, 303);

        try {
            $mutation();
        } catch (ValidationException $exception) {
            return $redirect->withErrors($exception->errors());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return $redirect;
    }

    /** @return array{q: string|null, department_id: int|null, status: 'active'|'inactive'|null} */
    private function filters(Request $request): array
    {
        $search = $request->query('q');
        $status = $request->query('status');
        $department = filter_var($request->query('department_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $search = is_string($search) ? mb_substr(trim($search), 0, 150) : '';

        return [
            'q' => $search !== '' ? $search : null,
            'department_id' => $department === false ? null : $department,
            'status' => $status === 'active' || $status === 'inactive' ? $status : null,
        ];
    }

    private function actor(SaveEmployeeRequest $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
