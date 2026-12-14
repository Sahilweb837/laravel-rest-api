<?php

namespace App\Policies;

use App\Models\LiveClass;
use App\Models\User;

class LiveClassPolicy
{
    public function view(User $user, LiveClass $liveClass): bool
    {
        if ($user->isAdminLevel()) {
            return true;
        }

        if ($user->role === User::ROLE_INSTRUCTOR) {
            return (int) $liveClass->instructor_id === (int) $user->id;
        }

        return $liveClass->course->enrollments()->where('user_id', $user->id)->exists();
    }

    public function manage(User $user, LiveClass $liveClass): bool
    {
        return $user->isAdminLevel() || (int) $liveClass->instructor_id === (int) $user->id;
    }
}
