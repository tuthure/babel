<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Annotation;
use App\Models\User;

final class AnnotationPolicy
{
    public function update(User $user, Annotation $annotation): bool
    {
        return $annotation->utilisateur_id === $user->id;
    }

    public function delete(User $user, Annotation $annotation): bool
    {
        return $annotation->utilisateur_id === $user->id;
    }
}
