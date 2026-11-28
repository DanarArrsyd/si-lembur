<?php

declare(strict_types=1);

namespace App\Http\Requests\Panel\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class SaveHolidayRequest extends FormRequest
{
    protected $redirectRoute = 'panel.admin.holidays.index';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        if ($this->routeIs('panel.admin.holidays.weekly-rest')) {
            return ['days' => ['present', 'array', 'list', 'max:7'], 'days.*' => ['required', 'integer', 'between:1,7', 'distinct']];
        }

        return [
            'date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'name' => ['required', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date' => 'Isi tanggal libur yang valid dengan format YYYY-MM-DD.',
            'name.required' => 'Isi nama hari libur.',
            'name.string' => 'Nama hari libur harus berupa teks.',
            'name.max' => 'Nama hari libur maksimal 150 karakter.',
            'days' => 'Pilih hari istirahat mingguan yang valid.',
            'days.*' => 'Pilih setiap hari paling banyak sekali.',
        ];
    }

    /** @return list<int> */
    public function days(): array
    {
        /** @var list<int|string> $days */
        $days = $this->validated('days');

        return array_map('intval', $days);
    }
}
