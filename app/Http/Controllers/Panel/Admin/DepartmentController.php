<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel\Admin;

use App\Http\Requests\Panel\Admin\SaveDepartmentRequest;
use App\Models\Department;
use App\Models\User;
use App\Services\Admin\DepartmentManagement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class DepartmentController
{
    public function __construct(private readonly DepartmentManagement $departments) {}

    public function index(): Response
    {
        return Inertia::render('panel/admin/departments', [
            'departments' => Department::query()
                ->select('id', 'code', 'name', 'is_active')
                ->withCount(['activeEmployees', 'activeSupervisors'])
                ->orderBy('name')->orderBy('id')
                ->get(),
        ]);
    }

    public function store(SaveDepartmentRequest $request): RedirectResponse
    {
        return $this->apply(function () use ($request) {
            $this->departments->save($this->actor($request), (string) $request->string('code'), (string) $request->string('name'));
        }, 'Departemen ditambahkan.');
    }

    public function update(SaveDepartmentRequest $request, Department $department): RedirectResponse
    {
        return $this->apply(function () use ($request, $department) {
            $this->departments->save($this->actor($request), (string) $request->string('code'), (string) $request->string('name'), $department);
        }, 'Departemen disimpan.');
    }

    public function status(SaveDepartmentRequest $request, Department $department): RedirectResponse
    {
        $active = $request->boolean('is_active');

        return $this->apply(function () use ($request, $department, $active) {
            $this->departments->setActive($this->actor($request), $department, $active);
        }, $active ? 'Departemen diaktifkan.' : 'Departemen dinonaktifkan.');
    }

    /** @param callable(): void $mutation */
    private function apply(callable $mutation, string $message): RedirectResponse
    {
        $redirect = to_route('panel.admin.departments.index', status: 303);

        try {
            $mutation();
        } catch (ValidationException $exception) {
            return $redirect->withErrors($exception->errors());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return $redirect;
    }

    private function actor(SaveDepartmentRequest $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
