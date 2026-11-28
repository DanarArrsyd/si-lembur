<?php

declare(strict_types=1);

namespace App\Http\Requests\Panel\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

final class SaveUserRequest extends FormRequest
{
    protected $redirectRoute = 'panel.admin.users.index';

    protected function prepareForValidation(): void
    {
        $username = $this->input('username');

        if (is_string($username)) {
            $this->merge(['username' => Str::lower(trim($username))]);
        }
    }

    /** @return array<string, list<string|Closure|Enum>> */
    public function rules(): array
    {
        if ($this->routeIs('panel.admin.users.status')) {
            return ['is_active' => ['required', 'boolean']];
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['bail', 'required', 'string', 'max:255', $this->uniqueUsername(...)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'department_id' => ['exclude_unless:role,SUPERVISOR', 'required', 'integer', 'min:1'],
        ];

        if ($this->routeIs('panel.admin.users.store')) {
            $rules['password'] = ResetUserPasswordRequest::passwordRules();
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Isi nama pengguna.',
            'name.string' => 'Nama harus berupa teks.',
            'name.max' => 'Nama maksimal 255 karakter.',
            'username.required' => 'Isi nama pengguna untuk login.',
            'username.string' => 'Nama pengguna untuk login harus berupa teks.',
            'username.max' => 'Nama pengguna untuk login maksimal 255 karakter.',
            'role' => 'Pilih Admin atau Supervisor.',
            'department_id' => 'Pilih departemen Supervisor.',
            'is_active' => 'Pilih status akun yang valid.',
            ...ResetUserPasswordRequest::passwordMessages(),
        ];
    }

    private function uniqueUsername(string $attribute, string $value, Closure $fail): void
    {
        $account = $this->route('account');
        $query = User::query()->whereRaw('LOWER(username) = ?', [$value]);

        if ($account instanceof User) {
            $query->whereKeyNot($account->id);
        }

        if ($query->exists()) {
            $fail('Nama pengguna sudah digunakan.');
        }
    }
}
