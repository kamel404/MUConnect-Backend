<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Any user can update their own profile; admins and moderators can update anyone's.
     */
    public function update(User $authUser, User $targetUser): bool
    {
        return $authUser->id === $targetUser->id
            || $authUser->hasAnyRole(['admin', 'moderator']);
    }

    /**
     * Users can delete their own account; only admins can delete others.
     */
    public function delete(User $authUser, User $targetUser): bool
    {
        return $authUser->id === $targetUser->id
            || $authUser->hasRole('admin');
    }
}
