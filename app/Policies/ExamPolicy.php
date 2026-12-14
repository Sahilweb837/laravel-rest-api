<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;

class ExamPolicy
{
    public function manage(User $user, Exam $exam): bool
    {
        return $user->isAdminLevel() || (int) $exam->instructor_id === (int) $user->id;
    }

    public function take(User $user, Exam $exam): bool
    {
        return $exam->status === 'published'
            && $exam->course->enrollments()->where('user_id', $user->id)->whereIn('status', ['active', 'completed'])->exists();
    }
}
