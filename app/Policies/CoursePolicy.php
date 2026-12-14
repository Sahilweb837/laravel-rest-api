<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Course $course): bool
    {
        if ($user->isAdminLevel()) {
            return true;
        }

        if ($user->role === User::ROLE_INSTRUCTOR) {
            return (int) $course->instructor_id === (int) $user->id || $course->status === 'published';
        }

        return $course->status === 'published' || $course->enrollments()->where('user_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->isAdminLevel() || $user->role === User::ROLE_INSTRUCTOR;
    }

    public function update(User $user, Course $course): bool
    {
        return $user->isAdminLevel() || (int) $course->instructor_id === (int) $user->id;
    }

    public function delete(User $user, Course $course): bool
    {
        return $user->isAdminLevel();
    }
}
