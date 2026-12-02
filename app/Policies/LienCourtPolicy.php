<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LienCourt;
use App\Models\User;

final class LienCourtPolicy
{
    public function delete(User $user, LienCourt $lienCourt): bool
    {
        return $lienCourt->utilisateur_id === $user->id;
    }
}
