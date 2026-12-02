<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Collection;
use App\Models\User;

final class CollectionPolicy
{
    public function view(?User $user, Collection $collection): bool
    {
        if ($collection->estVisiblePubliquement()) {
            return true;
        }

        return $user !== null
            && $collection->masque_le === null
            && $collection->utilisateur_id === $user->id;
    }

    public function update(User $user, Collection $collection): bool
    {
        return $collection->utilisateur_id === $user->id;
    }

    public function delete(User $user, Collection $collection): bool
    {
        return $collection->utilisateur_id === $user->id;
    }
}
