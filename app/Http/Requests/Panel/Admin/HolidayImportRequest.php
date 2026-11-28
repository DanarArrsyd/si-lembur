<?php

declare(strict_types=1);

namespace App\Http\Requests\Panel\Admin;

use App\Services\Admin\BoundedXlsxReader;
use Illuminate\Foundation\Http\FormRequest;

final class HolidayImportRequest extends FormRequest
{
    protected $redirectRoute = 'panel.admin.holidays.import.index';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        if ($this->routeIs('panel.admin.holidays.import.confirm')) {
            return ['token' => ['required', 'uuid']];
        }

        return ['file' => ['bail', 'required', 'file', 'extensions:xlsx', 'max:'.BoundedXlsxReader::MAX_UPLOAD_KB]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file Excel untuk diperiksa.',
            'file.file' => 'Unggah file Excel yang valid.',
            'file.extensions' => 'Pilih file dengan ekstensi .xlsx.',
            'file.max' => 'Ukuran file maksimal 2 MB.',
            'token' => 'Pratinjau tidak tersedia. Unggah file kembali.',
        ];
    }
}
