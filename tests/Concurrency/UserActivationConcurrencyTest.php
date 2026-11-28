<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\Process;

it('activates at most one of two supervisors in the same department concurrently', function () {
    $admins = User::factory()->admin()->count(2)->create();
    $department = Department::factory()->create();
    $targets = User::factory()->supervisor($department)->count(2)->create(['is_active' => false]);
    $connection = 'database.connections.'.config('database.default');
    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => config('database.default'),
        'DB_HOST' => config("$connection.host"),
        'DB_PORT' => (string) config("$connection.port"),
        'DB_DATABASE' => config("$connection.database"),
        'DB_USERNAME' => config("$connection.username"),
        'DB_PASSWORD' => config("$connection.password"),
    ];

    $results = Process::concurrently(function ($pool) use ($env, $admins, $targets) {
        foreach ($targets as $index => $target) {
            $pool->path(base_path())->env($env)->command([
                PHP_BINARY, 'tests/Concurrency/scripts/activate-supervisor.php', (string) $admins[$index]->id, (string) $target->id,
            ]);
        }
    });

    foreach ($results as $result) {
        expect($result->successful())->toBeTrue($result->errorOutput());
    }

    $outcomes = array_map(fn ($result) => trim($result->output()), iterator_to_array($results));
    expect($outcomes)->toEqualCanonicalizing(['activated', 'conflict'])
        ->and($department->activeSupervisors()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'user.reactivated')->count())->toBe(1);
});
