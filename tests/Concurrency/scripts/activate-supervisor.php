<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Admin\UserManagement;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$actor = User::query()->findOrFail((int) $argv[1]);
$target = User::query()->findOrFail((int) $argv[2]);

try {
    $app->make(UserManagement::class)->setActive($actor, $target, true);
    echo 'activated'.PHP_EOL;
} catch (ValidationException $exception) {
    if (! isset($exception->errors()['is_active'])) {
        throw $exception;
    }

    echo 'conflict'.PHP_EOL;
}
