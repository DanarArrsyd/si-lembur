<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Holiday;
use App\Models\User;

final class HolidayPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Holiday $holiday): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Holiday $holiday): bool
    {
        return $this->viewAny($user);
    }

    public function manageWeeklyRest(User $user): bool
    {
        return $this->viewAny($user);
    }
}
