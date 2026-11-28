<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class SettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function update(User $user): bool
    {
        return $this->viewAny($user);
    }
}
