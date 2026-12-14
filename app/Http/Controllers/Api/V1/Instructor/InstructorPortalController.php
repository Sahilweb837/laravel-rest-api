<?php

namespace App\Http\Controllers\Api\V1\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Lesson;
use App\Models\LiveClass;
use App\Models\QuestionBank;
use App\Models\StudyMaterial;
use App\Services\AuditLogger;
use App\Services\ExamGradingService;
use App\Services\LiveClassService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InstructorPortalController extends Controller
{
    public function __construct(
        private readonly LiveClassService $liveClasses,
        private readonly ExamGradingService $grading,
        private readonly NotificationService $notifications,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $instructor = $request->user();
        $courseIds = Course::query()->where('instructor_id', $instructor->id)->pluck('id');

        return response()->json([
            'data' => [
                'assigned_courses_count' => $courseIds->count(),
                'students_count' => Enrollment::query()->whereIn('course_id', $courseIds)->distinct('user_id')->count('user_id'),
                'upcoming_live_classes' => LiveClass::query()
                    ->where('instructor_id', $instructor->id)
                    ->whereIn('status', ['scheduled', 'live', 'rescheduled'])
                    ->with(['course:id,title', 'batch:id,name'])
                    ->orderBy('scheduled_at')
                    ->limit(5)
                    ->get(),
                'pending_submissions_count' => AssignmentSubmission::query()
                    ->whereHas('assignment', fn ($q) => $q->where('instructor_id', $instructor->id))
                    ->where('status', 'submitted')
                    ->count(),
                'recent_courses' => Course::query()
                    ->where('instructor_id', $instructor->id)
                    ->withCount(['lessons', 'enrollments'])
                    ->latest()
                    ->limit(4)
                    ->get(),
            ],
        ]);
    }

    public function courses(Request $request): JsonResponse
    {
        $courses = Course::query()
            ->where('instructor_id', $request->user()->id)
            ->with(['category:id,name', 'modules.lessons', 'studyMaterials', 'batches'])
            ->withCount(['enrollments', 'lessons'])
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($courses);
    }

    public function storeModule(Request $request, int $courseId): JsonResponse
    {
        $course = Course::query()->where('instructor_id', $request->user()->id)->findOrFail($courseId);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $module = CourseModule::query()->create([
            'course_id' => $course->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'sort_order' => $validated['sort_order'] ?? ($course->modules()->count() + 1),
        ]);

        return response()->json(['data' => $module], 201);
    }

    public function storeLesson(Request $request, int $courseId): JsonResponse
    {
        $course = Course::query()->where('instructor_id', $request->user()->id)->findOrFail($courseId);
        $validated = $request->validate([
            'module_id' => ['required', 'integer', 'exists:course_modules,id'],
            'title' => ['required', 'string', 'max:200'],
            'type' => ['nullable', Rule::in(['video', 'article', 'quiz', 'resource', 'live'])],
            'video_url' => ['nullable', 'string', 'max:255'],
            'video_duration_seconds' => ['nullable', 'integer', 'min:0'],
            'content' => ['nullable', 'string'],
            'attachment_url' => ['nullable', 'string', 'max:255'],
            'is_free_preview' => ['nullable', 'boolean'],
        ]);

        $lesson = Lesson::query()->create([
            ...$validated,
            'course_id' => $course->id,
            'slug' => Str::slug($validated['title']).'-'.Str::lower(Str::random(4)),
            'type' => $validated['type'] ?? 'video',
            'sort_order' => $course->lessons()->count() + 1,
        ]);

        return response()->json(['data' => $lesson], 201);
    }

    public function uploadMaterial(Request $request, int $courseId): JsonResponse
    {
        $course = Course::query()->where('instructor_id', $request->user()->id)->findOrFail($courseId);
        $validated = $request->validate([
            'lesson_id' => ['nullable', 'integer', 'exists:lessons,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'file_path' => ['required', 'string', 'max:255'],
            'file_name' => ['required', 'string', 'max:255'],
            'file_type' => ['nullable', 'string', 'max:64'],
            'file_size' => ['nullable', 'integer', 'min:0'],
        ]);

        $material = StudyMaterial::query()->create([
            ...$validated,
            'course_id' => $course->id,
            'uploaded_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $material], 201);
    }

    public function liveClasses(Request $request): JsonResponse
    {
        $items = LiveClass::query()
            ->where('instructor_id', $request->user()->id)
            ->with(['course:id,title', 'batch:id,name'])
            ->withCount('attendances')
            ->orderByDesc('scheduled_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json($items);
    }

    public function scheduleLiveClass(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'provider' => ['required', Rule::in(['jitsi', 'zoom', 'google_meet', 'custom'])],
            'meeting_url' => ['nullable', 'url', 'max:500'],
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:10', 'max:600'],
        ]);

        Course::query()->where('instructor_id', $request->user()->id)->findOrFail($validated['course_id']);
        $validated['instructor_id'] = $request->user()->id;

        $liveClass = $this->liveClasses->schedule($validated, $request->user()->id);

        return response()->json(['message' => 'Live class scheduled.', 'data' => $liveClass], 201);
    }

    public function rescheduleLiveClass(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->where('instructor_id', $request->user()->id)->findOrFail($id);
        $validated = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:10', 'max:600'],
        ]);

        return response()->json(['data' => $this->liveClasses->reschedule($liveClass, $validated['scheduled_at'], $validated['duration_minutes'] ?? null, $request->user()->id)]);
    }

    public function cancelLiveClass(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->where('instructor_id', $request->user()->id)->findOrFail($id);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return response()->json(['data' => $this->liveClasses->cancel($liveClass, $validated['reason'] ?? null, $request->user()->id)]);
    }

    public function attachRecording(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->where('instructor_id', $request->user()->id)->findOrFail($id);
        $validated = $request->validate([
            'recording_url' => ['required', 'string', 'max:500'],
            'recording_duration_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        $liveClass->update([...$validated, 'status' => 'completed']);

        return response()->json(['data' => $liveClass->fresh()]);
    }

    public function recordings(Request $request): JsonResponse
    {
        $items = LiveClass::query()
            ->where('instructor_id', $request->user()->id)
            ->whereNotNull('recording_url')
            ->with(['course:id,title', 'batch:id,name'])
            ->latest('scheduled_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json($items);
    }

    public function students(Request $request): JsonResponse
    {
        $courseIds = Course::query()->where('instructor_id', $request->user()->id)->pluck('id');
        $enrollments = Enrollment::query()
            ->whereIn('course_id', $courseIds)
            ->with(['student:id,name,email,avatar_url,streak_days,points', 'course:id,title', 'batch:id,name'])
            ->latest()
            ->paginate($request->integer('per_page', 20));

        return response()->json($enrollments);
    }

    public function attendance(Request $request): JsonResponse
    {
        $courseIds = Course::query()->where('instructor_id', $request->user()->id)->pluck('id');
        $items = Attendance::query()
            ->whereIn('course_id', $courseIds)
            ->with(['student:id,name,email', 'course:id,title', 'liveClass:id,title'])
            ->latest('attendance_date')
            ->paginate($request->integer('per_page', 20));

        return response()->json($items);
    }

    public function markAttendance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'live_class_id' => ['nullable', 'integer', 'exists:live_classes,id'],
            'attendance_date' => ['required', 'date'],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'integer', 'exists:users,id'],
            'records.*.status' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
        ]);

        Course::query()->where('instructor_id', $request->user()->id)->findOrFail($validated['course_id']);

        foreach ($validated['records'] as $rec) {
            Attendance::query()->updateOrCreate(
                [
                    'course_id' => $validated['course_id'],
                    'student_id' => $rec['student_id'],
                    'attendance_date' => $validated['attendance_date'],
                    'live_class_id' => $validated['live_class_id'] ?? null,
                ],
                ['marked_by' => $request->user()->id, 'status' => $rec['status']]
            );
        }

        return response()->json(['message' => 'Attendance saved.']);
    }

    public function assignments(Request $request): JsonResponse
    {
        $items = Assignment::query()
            ->where('instructor_id', $request->user()->id)
            ->with(['course:id,title', 'batch:id,name'])
            ->withCount('submissions')
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($items);
    }

    public function storeAssignment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'instructions' => ['nullable', 'string'],
            'max_score' => ['nullable', 'numeric', 'min:1'],
            'passing_score' => ['nullable', 'numeric', 'min:0'],
            'due_at' => ['nullable', 'date'],
        ]);

        Course::query()->where('instructor_id', $request->user()->id)->findOrFail($validated['course_id']);

        $assignment = Assignment::query()->create([
            ...$validated,
            'instructor_id' => $request->user()->id,
            'status' => 'published',
        ]);

        return response()->json(['data' => $assignment], 201);
    }

    public function assignmentSubmissions(Request $request, int $assignmentId): JsonResponse
    {
        $assignment = Assignment::query()->where('instructor_id', $request->user()->id)->findOrFail($assignmentId);

        return response()->json([
            'data' => $assignment->submissions()->with('student:id,name,email')->latest('submitted_at')->get(),
        ]);
    }

    public function gradeSubmission(Request $request, int $submissionId): JsonResponse
    {
        $submission = AssignmentSubmission::query()
            ->whereHas('assignment', fn ($q) => $q->where('instructor_id', $request->user()->id))
            ->with('assignment')
            ->findOrFail($submissionId);

        $validated = $request->validate([
            'score' => ['required', 'numeric', 'min:0', 'max:'.$submission->assignment->max_score],
            'feedback' => ['nullable', 'string'],
        ]);

        $submission->update([
            'score' => $validated['score'],
            'feedback' => $validated['feedback'] ?? null,
            'graded_by' => $request->user()->id,
            'graded_at' => now(),
            'status' => 'graded',
        ]);

        $this->notifications->sendToUser(
            $submission->student_id,
            'Assignment Graded',
            "Your submission for '{$submission->assignment->title}' was graded: {$validated['score']}.",
            'assignment',
            '/assignments',
            null,
            $request->user()->id,
        );

        return response()->json(['data' => $submission->fresh()]);
    }

    public function exams(Request $request): JsonResponse
    {
        $exams = Exam::query()
            ->where('instructor_id', $request->user()->id)
            ->with('course:id,title')
            ->withCount(['questions', 'attempts'])
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($exams);
    }

    public function storeExam(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'duration_minutes' => ['nullable', 'integer', 'min:5'],
            'total_marks' => ['nullable', 'numeric', 'min:1'],
            'passing_marks' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['draft', 'published'])],
        ]);

        Course::query()->where('instructor_id', $request->user()->id)->findOrFail($validated['course_id']);

        $exam = Exam::query()->create([
            ...$validated,
            'instructor_id' => $request->user()->id,
            'status' => $validated['status'] ?? 'published',
        ]);

        return response()->json(['data' => $exam], 201);
    }

    public function results(Request $request): JsonResponse
    {
        $examIds = Exam::query()->where('instructor_id', $request->user()->id)->pluck('id');
        $attempts = ExamAttempt::query()
            ->whereIn('exam_id', $examIds)
            ->with(['exam:id,title', 'student:id,name,email'])
            ->latest('submitted_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json($attempts);
    }

    public function gradeAttempt(Request $request, int $attemptId): JsonResponse
    {
        $attempt = ExamAttempt::query()
            ->whereHas('exam', fn ($q) => $q->where('instructor_id', $request->user()->id))
            ->with('exam')
            ->findOrFail($attemptId);

        $validated = $request->validate([
            'obtained_marks' => ['required', 'numeric', 'min:0', 'max:'.$attempt->total_marks],
            'remarks' => ['nullable', 'string'],
        ]);

        return response()->json([
            'data' => $this->grading->manualGrade($attempt, (float) $validated['obtained_marks'], $validated['remarks'] ?? null, true, $request->user()->id),
        ]);
    }

    public function announcements(Request $request): JsonResponse
    {
        $courseIds = Course::query()->where('instructor_id', $request->user()->id)->pluck('id');
        $items = Announcement::query()
            ->where('author_id', $request->user()->id)
            ->orWhereIn('course_id', $courseIds)
            ->with('course:id,title')
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($items);
    }

    public function storeAnnouncement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string'],
            'priority' => ['nullable', Rule::in(['normal', 'important', 'urgent'])],
        ]);

        Course::query()->where('instructor_id', $request->user()->id)->findOrFail($validated['course_id']);

        $announcement = Announcement::query()->create([
            ...$validated,
            'author_id' => $request->user()->id,
            'target_role' => 'student',
            'priority' => $validated['priority'] ?? 'normal',
            'published_at' => now(),
        ]);

        AuditLogger::log('instructor.announcement', "Instructor published '{$announcement->title}'", $announcement, null, null, $request->user()->id, $request);

        return response()->json(['data' => $announcement], 201);
    }

    public function reports(Request $request): JsonResponse
    {
        $courseIds = Course::query()->where('instructor_id', $request->user()->id)->pluck('id');

        return response()->json([
            'data' => [
                'courses_count' => $courseIds->count(),
                'enrollments_count' => Enrollment::query()->whereIn('course_id', $courseIds)->count(),
                'average_progress' => round((float) Enrollment::query()->whereIn('course_id', $courseIds)->avg('progress_percent'), 1),
                'attendance_present' => Attendance::query()->whereIn('course_id', $courseIds)->where('status', 'present')->count(),
                'attendance_total' => Attendance::query()->whereIn('course_id', $courseIds)->count(),
            ],
        ]);
    }
}
