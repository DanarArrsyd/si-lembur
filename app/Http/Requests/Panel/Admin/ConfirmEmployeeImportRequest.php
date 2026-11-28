<?php

declare(strict_types=1);

namespace App\Http\Requests\Panel\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class ConfirmEmployeeImportRequest extends FormRequest
{
    protected $redirectRoute = 'panel.admin.employees.import.index';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['token' => ['required', 'uuid']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['token' => 'Pratinjau tidak valid. Unggah file kembali.'];
    }
}
