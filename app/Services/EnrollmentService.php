<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnrollmentService
{
    public function __construct(private readonly CertificateService $certificates) {}

    public function enrollStudent(int $studentId, int $courseId, ?int $batchId = null, ?int $actorId = null): Enrollment
    {
        return DB::transaction(function () use ($studentId, $courseId, $batchId, $actorId) {
            Course::query()->findOrFail($courseId);

            if ($batchId) {
                $batch = Batch::query()->lockForUpdate()->findOrFail($batchId);
                if ((int) $batch->course_id !== $courseId) {
                    throw ValidationException::withMessages([
                        'batch_id' => ['Selected batch does not belong to the chosen course.'],
                    ]);
                }

                $currentCount = Enrollment::query()
                    ->where('batch_id', $batchId)
                    ->whereIn('status', ['active', 'completed'])
                    ->count();

                if ($currentCount >= $batch->max_students) {
                    throw ValidationException::withMessages([
                        'batch_id' => ['This batch has reached maximum student capacity.'],
                    ]);
                }
            }

            $existing = Enrollment::query()
                ->where('user_id', $studentId)
                ->where('course_id', $courseId)
                ->first();

            if ($existing) {
                if ($batchId && $existing->batch_id !== $batchId) {
                    $existing->update(['batch_id' => $batchId, 'status' => 'active']);
                }

                return $existing->fresh(['student', 'course', 'batch']);
            }

            $enrollment = Enrollment::query()->create([
                'user_id' => $studentId,
                'course_id' => $courseId,
                'batch_id' => $batchId,
                'enrolled_by' => $actorId,
                'status' => 'active',
                'progress_percent' => 0,
                'completed_lessons_count' => 0,
                'total_watch_seconds' => 0,
                'enrolled_at' => now(),
            ]);

            AuditLogger::log('enrollment.created', "Enrolled student #{$studentId} into course #{$courseId}", $enrollment, null, $enrollment->toArray(), $actorId);

            return $enrollment->fresh(['student', 'course', 'batch']);
        });
    }

    public function recordLessonProgress(int $studentId, Lesson $lesson, int $watchedSeconds, bool $completed = false): array
    {
        return DB::transaction(function () use ($studentId, $lesson, $watchedSeconds, $completed) {
            $enrollment = Enrollment::query()
                ->where('user_id', $studentId)
                ->where('course_id', $lesson->course_id)
                ->firstOrFail();

            $progress = LessonProgress::query()->firstOrNew([
                'user_id' => $studentId,
                'lesson_id' => $lesson->id,
            ]);

            $prevSeconds = (int) ($progress->watched_seconds ?? 0);
            $newSeconds = max($prevSeconds, $watchedSeconds);

            $progress->enrollment_id = $enrollment->id;
            $progress->watched_seconds = $newSeconds;
            $progress->is_completed = (bool) ($progress->is_completed || $completed);
            $progress->last_watched_at = now();
            $progress->save();

            $totalLessons = max(1, Lesson::query()->where('course_id', $lesson->course_id)->where('is_published', true)->count());
            $completedLessons = LessonProgress::query()
                ->where('enrollment_id', $enrollment->id)
                ->where('is_completed', true)
                ->count();

            $totalWatch = LessonProgress::query()
                ->where('enrollment_id', $enrollment->id)
                ->sum('watched_seconds');

            $percent = min(100, round(($completedLessons / $totalLessons) * 100, 2));
            $isFinished = $completedLessons >= $totalLessons && $totalLessons > 0;

            $enrollment->update([
                'completed_lessons_count' => $completedLessons,
                'total_watch_seconds' => $totalWatch,
                'progress_percent' => $percent,
                'status' => $isFinished ? 'completed' : $enrollment->status,
                'completed_at' => $isFinished ? ($enrollment->completed_at ?? now()) : null,
            ]);

            $certificate = null;
            if ($isFinished) {
                $certificate = $this->certificates->issueForEnrollment($enrollment->fresh(), null);
            }

            return [
                'lesson_progress' => $progress->fresh(),
                'enrollment' => $enrollment->fresh(),
                'certificate' => $certificate,
            ];
        });
    }
}
