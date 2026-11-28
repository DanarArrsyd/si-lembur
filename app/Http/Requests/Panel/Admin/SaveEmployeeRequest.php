<?php

declare(strict_types=1);

namespace App\Http\Requests\Panel\Admin;

use App\Models\Employee;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class SaveEmployeeRequest extends FormRequest
{
    /** @return array<string, list<string|Closure>> */
    public function rules(): array
    {
        if ($this->routeIs('panel.admin.employees.status')) {
            return ['is_active' => ['required', 'boolean']];
        }

        return [
            'nik' => ['bail', 'required', 'string', 'max:30', $this->uniqueNik(...)],
            'name' => ['required', 'string', 'max:150'],
            'department_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nik.required' => 'Isi NIK karyawan.',
            'nik.string' => 'NIK harus berupa teks.',
            'nik.max' => 'NIK maksimal 30 karakter.',
            'name.required' => 'Isi nama karyawan.',
            'name.string' => 'Nama harus berupa teks.',
            'name.max' => 'Nama maksimal 150 karakter.',
            'department_id' => 'Pilih departemen.',
            'is_active' => 'Pilih status karyawan yang valid.',
        ];
    }

    private function uniqueNik(string $attribute, string $value, Closure $fail): void
    {
        $employee = $this->route('employee');
        $query = Employee::query()->whereRaw('LOWER(nik) = ?', [Str::lower($value)]);

        if ($employee instanceof Employee) {
            $query->whereKeyNot($employee->id);
        }

        if ($query->exists()) {
            $fail('NIK sudah digunakan.');
        }
    }
}
