<?php

declare(strict_types=1);

namespace App\Http\Requests\Panel\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class ListAuditLogsRequest extends FormRequest
{
    protected $redirectRoute = 'panel.admin.audit-logs.index';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $date = ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'];
        $from = $this->input('from');

        return [
            'action' => ['nullable', 'string', 'regex:/\A[a-z][a-z0-9_.-]{0,63}\z/'],
            'actor' => ['nullable', 'regex:/\A(?:none|[1-9][0-9]{0,18})\z/'],
            'from' => $date,
            'to' => is_string($from) && $from !== '' ? [...$date, 'after_or_equal:from'] : $date,
            'page' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'action' => 'Pilih aksi yang valid.',
            'actor' => 'Pilih pelaku yang valid.',
            'from' => 'Pilih tanggal awal yang valid.',
            'to.date_format' => 'Pilih tanggal akhir yang valid.',
            'to.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
            'page' => 'Halaman tidak valid.',
        ];
    }

    /** @return array{action: string|null, actor: string|null, from: string|null, to: string|null} */
    public function filters(): array
    {
        return [
            'action' => $this->validated('action') === null ? null : (string) $this->string('action'),
            'actor' => $this->validated('actor') === null ? null : (string) $this->string('actor'),
            'from' => $this->validated('from') === null ? null : (string) $this->string('from'),
            'to' => $this->validated('to') === null ? null : (string) $this->string('to'),
        ];
    }
}
