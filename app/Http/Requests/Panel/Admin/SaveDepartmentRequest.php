<?php

declare(strict_types=1);

namespace App\Http\Requests\Panel\Admin;

use App\Models\Department;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class SaveDepartmentRequest extends FormRequest
{
    protected $redirectRoute = 'panel.admin.departments.index';

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');

        if (is_string($code)) {
            $this->merge(['code' => Str::upper(trim($code))]);
        }
    }

    /** @return array<string, array<int, string|Closure>> */
    public function rules(): array
    {
        if ($this->routeIs('panel.admin.departments.status')) {
            return ['is_active' => ['required', 'boolean']];
        }

        return [
            'code' => ['bail', 'required', 'string', 'max:20', $this->uniqueCode(...)],
            'name' => ['required', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.required' => 'Isi kode departemen.',
            'code.string' => 'Kode departemen harus berupa teks.',
            'code.max' => 'Kode departemen maksimal 20 karakter.',
            'name.required' => 'Isi nama departemen.',
            'name.string' => 'Nama departemen harus berupa teks.',
            'name.max' => 'Nama departemen maksimal 100 karakter.',
            'is_active' => 'Pilih status departemen yang valid.',
        ];
    }

    private function uniqueCode(string $attribute, string $value, Closure $fail): void
    {
        $department = $this->route('department');
        $query = Department::query()->whereRaw('UPPER(code) = ?', [$value]);

        if ($department instanceof Department) {
            $query->whereKeyNot($department->id);
        }

        if ($query->exists()) {
            $fail('Kode departemen sudah digunakan.');
        }
    }
}
