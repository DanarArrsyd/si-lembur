<?php

declare(strict_types=1);

namespace App\Http\Requests\Panel\Admin;

use App\Services\Settings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class SaveOvertimeSettingsRequest extends FormRequest
{
    protected $redirectRoute = 'panel.admin.settings.index';

    protected function prepareForValidation(): void
    {
        foreach (['daily_limit_hours', 'weekly_limit_hours', 'max_gross_hours'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([$field => str_replace(',', '.', $value)]);
            }
        }
    }

    /** @return array<string, list<string|Closure>> */
    public function rules(): array
    {
        $hours = ['bail', 'required', 'numeric', $this->validateHours(...)];

        return [
            'yesterday_cutoff_time' => ['bail', 'required', 'date_format:H:i'],
            'daily_limit_hours' => $hours,
            'weekly_limit_hours' => $hours,
            'max_gross_hours' => $hours,
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'yesterday_cutoff_time' => 'Isi jam yang valid antara 00:00 dan 23:59 (WIB).',
            'daily_limit_hours.required' => 'Isi batas harian dalam jam, misalnya 3,5.',
            'daily_limit_hours.numeric' => 'Isi batas harian dalam jam, misalnya 3,5.',
            'weekly_limit_hours.required' => 'Isi batas mingguan dalam jam, misalnya 18.',
            'weekly_limit_hours.numeric' => 'Isi batas mingguan dalam jam, misalnya 18.',
            'max_gross_hours.required' => 'Isi durasi maksimal dalam jam, misalnya 16.',
            'max_gross_hours.numeric' => 'Isi durasi maksimal dalam jam, misalnya 16.',
        ];
    }

    /** @return array{yesterday_cutoff_time: string, daily_limit_hours: float, weekly_limit_hours: float, max_gross_hours: float} */
    public function settings(): array
    {
        return [
            'yesterday_cutoff_time' => (string) $this->string('yesterday_cutoff_time'),
            'daily_limit_hours' => $this->float('daily_limit_hours'),
            'weekly_limit_hours' => $this->float('weekly_limit_hours'),
            'max_gross_hours' => $this->float('max_gross_hours'),
        ];
    }

    private function validateHours(string $attribute, float|int|string $value, Closure $fail): void
    {
        $hours = (float) $value;
        $minutes = Settings::roundedMinutes($hours);

        if (! is_finite($minutes) || $minutes >= (float) PHP_INT_MAX) {
            $fail('Masukkan jumlah jam yang lebih kecil.');

            return;
        }
        if ($minutes < 1) {
            $fail('Masukkan jumlah jam yang setara dengan minimal satu menit.');

            return;
        }
        if ($attribute === 'max_gross_hours' && ($hours >= 24 || $minutes >= 24 * 60)) {
            $fail('Durasi maksimal harus kurang dari 24 jam setelah dibulatkan ke menit.');
        }
    }
}
