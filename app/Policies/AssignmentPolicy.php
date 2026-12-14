<?php

namespace App\Policies;

use App\Models\Assignment;
use App\Models\User;

class AssignmentPolicy
{
    public function manage(User $user, Assignment $assignment): bool
    {
        return $user->isAdminLevel() || (int) $assignment->instructor_id === (int) $user->id;
    }

    public function view(User $user, Assignment $assignment): bool
    {
        if ($this->manage($user, $assignment)) {
            return true;
        }

        return $assignment->course->enrollments()->where('user_id', $user->id)->exists();
    }
}
