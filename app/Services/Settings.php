<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Akses bertipe ke tabel settings. Semua baris di-cache sebagai satu entri;
 * key yang belum tersimpan memakai DEFAULTS.
 */
class Settings
{
    private const CACHE_KEY = 'settings.all';

    /**
     * Nilai default (BUSINESS_RULES.md §1, §2.1 R4, §3, §4).
     * weekly_rest_days memakai nomor hari ISO-8601: 1 = Senin ... 7 = Minggu.
     *
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        'weekly_rest_days' => [7],
        'yesterday_cutoff_time' => '12:00',
        'daily_limit_hours' => 4,
        'weekly_limit_hours' => 18,
        'max_gross_hours' => 16,
    ];

    /**
     * @return list<int>
     */
    public function weeklyRestDays(): array
    {
        $days = $this->get('weekly_rest_days');

        return array_values(array_map('intval', is_array($days) ? $days : []));
    }

    /** Jam batas pilihan "Kemarin", format "H:i". */
    public function yesterdayCutoff(): string
    {
        return (string) $this->get('yesterday_cutoff_time');
    }

    public function dailyLimitMinutes(): int
    {
        return $this->hoursToMinutes('daily_limit_hours');
    }

    public function weeklyLimitMinutes(): int
    {
        return $this->hoursToMinutes('weekly_limit_hours');
    }

    public function maxGrossMinutes(): int
    {
        return $this->hoursToMinutes('max_gross_hours');
    }

    /** @return array{yesterday_cutoff_time: string, daily_limit_hours: float, weekly_limit_hours: float, max_gross_hours: float} */
    public function overtimeRules(): array
    {
        $values = $this->storedValues();

        return [
            'yesterday_cutoff_time' => (string) ($values['yesterday_cutoff_time'] ?? self::DEFAULTS['yesterday_cutoff_time']),
            'daily_limit_hours' => (float) ($values['daily_limit_hours'] ?? self::DEFAULTS['daily_limit_hours']),
            'weekly_limit_hours' => (float) ($values['weekly_limit_hours'] ?? self::DEFAULTS['weekly_limit_hours']),
            'max_gross_hours' => (float) ($values['max_gross_hours'] ?? self::DEFAULTS['max_gross_hours']),
        ];
    }

    public function set(string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
    }

    public function lockOvertimeRules(bool $exclusive = false): void
    {
        // Kalender mengambil lock eksklusif; transaksi lembur mengambil lock bersama.
        // Instalasi yang belum di-seed tetap memakai nilai default ketika membuat baris ini.
        $query = Setting::query()->whereKey('weekly_rest_days');
        $locked = $exclusive ? $query->lockForUpdate() : $query->sharedLock();

        if ($locked->first() === null) {
            Setting::query()->insertOrIgnore([
                'key' => 'weekly_rest_days',
                'value' => json_encode(self::DEFAULTS['weekly_rest_days'], JSON_THROW_ON_ERROR),
            ]);
            $locked->firstOrFail();
        }
    }

    private function get(string $key): mixed
    {
        if (DB::transactionLevel() > 0) {
            // Baca perubahan lokal untuk rekalkulasi tanpa memasukkannya ke cache bersama.
            return Setting::query()->find($key)->value ?? self::DEFAULTS[$key] ?? null;
        }

        return $this->storedValues()[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    /** @return array<string, mixed> */
    private function storedValues(): array
    {
        if (DB::transactionLevel() > 0) {
            return Setting::query()->pluck('value', 'key')->all();
        }

        return Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => Setting::query()->pluck('value', 'key')->all(),
        );
    }

    private function hoursToMinutes(string $key): int
    {
        $hours = $this->get($key);

        // Jam bisa pecahan (mis. 3.5) dari pengaturan admin; dibulatkan ke menit.
        return (int) self::roundedMinutes(is_numeric($hours) ? (float) $hours : 0.0);
    }

    public static function roundedMinutes(float $hours): float
    {
        return round($hours * 60);
    }
}
