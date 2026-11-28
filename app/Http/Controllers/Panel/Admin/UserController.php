<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel\Admin;

use App\Enums\UserRole;
use App\Http\Requests\Panel\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Panel\Admin\SaveUserRequest;
use App\Models\Department;
use App\Models\User;
use App\Services\Admin\UserManagement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class UserController
{
    public function __construct(private readonly UserManagement $users) {}

    public function index(): Response
    {
        return Inertia::render('panel/admin/users', [
            'users' => User::query()->select('id', 'name', 'username', 'role', 'department_id', 'is_active')
                ->with('department:id,name')->orderBy('name')->orderBy('id')->get(),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        $role = $request->enum('role', UserRole::class);
        abort_unless($role instanceof UserRole, 422);

        return $this->apply(fn () => $this->users->create(
            $this->actor($request),
            (string) $request->string('name'),
            (string) $request->string('username'),
            $role,
            $role === UserRole::SUPERVISOR ? $request->integer('department_id') : null,
            (string) $request->string('password'),
        ), 'Akun pengguna ditambahkan.');
    }

    public function update(SaveUserRequest $request, User $account): RedirectResponse
    {
        $role = $request->enum('role', UserRole::class);
        abort_unless($role instanceof UserRole, 422);
        $actor = $this->actor($request);
        $destination = $actor->is($account) && $role === UserRole::SUPERVISOR
            ? 'panel.dashboard'
            : 'panel.admin.users.index';

        return $this->apply(fn () => $this->users->update(
            $actor,
            $account,
            (string) $request->string('name'),
            (string) $request->string('username'),
            $role,
            $role === UserRole::SUPERVISOR ? $request->integer('department_id') : null,
        ), 'Akun pengguna disimpan.', $destination);
    }

    public function status(SaveUserRequest $request, User $account): RedirectResponse
    {
        $actor = $this->actor($request);
        $active = $request->boolean('is_active');

        return $this->apply(function () use ($actor, $account, $active, $request) {
            $this->users->setActive($actor, $account, $active);
            if (! $active && $actor->is($account)) {
                return $this->endCurrentSession($request, 'Akun ini sudah tidak aktif. Hubungi admin.');
            }

            return null;
        }, $active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }

    public function password(ResetUserPasswordRequest $request, User $account): RedirectResponse
    {
        $actor = $this->actor($request);

        return $this->apply(function () use ($actor, $account, $request) {
            $this->users->resetPassword($actor, $account, (string) $request->string('password'));

            return $actor->is($account)
                ? $this->endCurrentSession($request, 'Kata sandi diubah. Masuk kembali dengan kata sandi baru.')
                : null;
        }, 'Kata sandi diubah dan sesi akun diakhiri.');
    }

    /** @param callable(): (RedirectResponse|void|null) $mutation */
    private function apply(callable $mutation, string $message, string $destination = 'panel.admin.users.index'): RedirectResponse
    {
        try {
            $redirect = $mutation();
        } catch (ValidationException $exception) {
            return to_route('panel.admin.users.index', status: 303)->withErrors($exception->errors());
        }

        if ($redirect instanceof RedirectResponse) {
            return $redirect;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route($destination, status: 303);
    }

    private function endCurrentSession(FormRequest $request, string $message): RedirectResponse
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login', status: 303)->with('status', $message);
    }

    private function actor(FormRequest $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
