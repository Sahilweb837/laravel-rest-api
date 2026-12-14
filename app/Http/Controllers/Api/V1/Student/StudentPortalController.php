<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Attendance;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LiveClass;
use App\Models\Payment;
use App\Models\StudyMaterial;
use App\Services\EnrollmentService;
use App\Services\ExamGradingService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StudentPortalController extends Controller
{
    public function __construct(
        private readonly EnrollmentService $enrollments,
        private readonly ExamGradingService $grading,
        private readonly PaymentService $payments,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $student = $request->user();
        $enrollments = Enrollment::query()
            ->where('user_id', $student->id)
            ->with(['course.category:id,name,color', 'course.instructor:id,name', 'course' => fn ($q) => $q->withCount('lessons')])
            ->latest('updated_at')
            ->get();

        $enrolledCourseIds = $enrollments->pluck('course_id');

        $recommendedCourses = Course::query()
            ->where('status', 'published')
            ->whereNotIn('id', $enrolledCourseIds)
            ->with(['category:id,name', 'instructor:id,name,avatar_url'])
            ->withCount('lessons')
            ->orderByDesc('is_featured')
            ->orderByDesc('rating_count')
            ->limit(6)
            ->get();

        $startOfWeek = now()->startOfWeek(Carbon::MONDAY);
        $weeklyActivity = collect(range(0, 6))->map(function (int $offset) use ($startOfWeek, $student) {
            $day = $startOfWeek->copy()->addDays($offset);
            $watchSeconds = (int) LessonProgress::query()
                ->where('user_id', $student->id)
                ->whereDate('last_watched_at', $day)
                ->sum('watched_seconds');

            return [
                'day_short' => $day->format('D'),
                'day_number' => (int) $day->format('j'),
                'date' => $day->toDateString(),
                'is_today' => $day->isToday(),
                'watch_minutes' => (int) round($watchSeconds / 60),
            ];
        });

        return response()->json([
            'data' => [
                'profile' => [
                    'name' => $student->name,
                    'email' => $student->email,
                    'phone' => $student->phone,
                    'headline' => $student->headline,
                    'avatar_url' => $student->avatar_url,
                    'points' => $student->points,
                    'streak_days' => $student->streak_days,
                    'goals_in_month' => $student->goals_in_month,
                ],
                'admission' => \Illuminate\Support\Facades\Schema::hasTable('student_admissions')
                    ? $student->studentAdmission()->with(['course:id,title', 'batch:id,name,code,schedule_summary'])->first()
                    : null,
                'fee_transactions' => \Illuminate\Support\Facades\Schema::hasTable('student_fee_transactions')
                    ? $student->studentFeeTransactions()->latest('payment_date')->limit(10)->get()
                    : [],
                'stats' => [
                    'in_progress_courses' => $enrollments->where('status', 'active')->count(),
                    'completed_courses' => $enrollments->where('status', 'completed')->count(),
                    'certificates_count' => Certificate::query()->where('user_id', $student->id)->where('status', 'issued')->count(),
                    'upcoming_live_classes' => LiveClass::query()
                        ->whereIn('course_id', $enrolledCourseIds)
                        ->whereIn('status', ['scheduled', 'live', 'rescheduled'])
                        ->where('scheduled_at', '>=', now()->subHour())
                        ->count(),
                ],
                'continue_learning' => $enrollments->where('status', 'active')->values()->take(4),
                'recommended_courses' => $recommendedCourses,
                'weekly_activity' => $weeklyActivity,
            ],
        ]);
    }

    public function courses(Request $request): JsonResponse
    {
        $enrollments = Enrollment::query()
            ->where('user_id', $request->user()->id)
            ->with(['course.category:id,name,color', 'course.instructor:id,name,avatar_url', 'batch:id,name,code,schedule_summary'])
            ->latest('enrolled_at')
            ->paginate($request->integer('per_page', 12));

        return response()->json($enrollments);
    }

    public function coursePlayer(Request $request, int $courseId): JsonResponse
    {
        $enrollment = Enrollment::query()
            ->where('user_id', $request->user()->id)
            ->where('course_id', $courseId)
            ->firstOrFail();

        $course = Course::query()
            ->with([
                'category:id,name',
                'instructor:id,name,avatar_url,headline',
                'modules' => fn ($q) => $q->where('is_published', true)->orderBy('sort_order'),
                'modules.lessons' => fn ($q) => $q->where('is_published', true)->orderBy('sort_order'),
                'studyMaterials',
            ])
            ->findOrFail($courseId);

        $progress = LessonProgress::query()
            ->where('user_id', $request->user()->id)
            ->where('enrollment_id', $enrollment->id)
            ->get()
            ->keyBy('lesson_id');

        return response()->json([
            'data' => [
                'enrollment' => $enrollment,
                'course' => $course,
                'lesson_progress' => $progress,
            ],
        ]);
    }

    public function recordLessonProgress(Request $request, int $lessonId): JsonResponse
    {
        $lesson = Lesson::query()->findOrFail($lessonId);
        $validated = $request->validate([
            'watched_seconds' => ['required', 'integer', 'min:0'],
            'is_completed' => ['nullable', 'boolean'],
        ]);

        $result = $this->enrollments->recordLessonProgress(
            $request->user()->id,
            $lesson,
            (int) $validated['watched_seconds'],
            (bool) ($validated['is_completed'] ?? false),
        );

        return response()->json(['message' => 'Progress saved.', 'data' => $result]);
    }

    public function studyMaterials(Request $request): JsonResponse
    {
        $courseIds = Enrollment::query()->where('user_id', $request->user()->id)->pluck('course_id');
        $materials = StudyMaterial::query()
            ->whereIn('course_id', $courseIds)
            ->with(['course:id,title', 'lesson:id,title'])
            ->latest()
            ->paginate($request->integer('per_page', 20));

        return response()->json($materials);
    }

    public function liveClasses(Request $request): JsonResponse
    {
        $courseIds = Enrollment::query()->where('user_id', $request->user()->id)->pluck('course_id');
        $classes = LiveClass::query()
            ->whereIn('course_id', $courseIds)
            ->with(['course:id,title', 'batch:id,name', 'instructor:id,name'])
            ->orderBy('scheduled_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json($classes);
    }

    public function joinLiveClass(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->findOrFail($id);
        $isEnrolled = Enrollment::query()
            ->where('user_id', $request->user()->id)
            ->where('course_id', $liveClass->course_id)
            ->whereIn('status', ['active', 'completed'])
            ->exists();

        if (! $isEnrolled) {
            return response()->json(['message' => 'You are not enrolled in this course.'], 403);
        }

        if ($liveClass->status === 'cancelled') {
            return response()->json(['message' => 'This live class has been cancelled.'], 422);
        }

        Attendance::query()->updateOrCreate(
            ['live_class_id' => $liveClass->id, 'student_id' => $request->user()->id],
            [
                'course_id' => $liveClass->course_id,
                'batch_id' => $liveClass->batch_id,
                'attendance_date' => $liveClass->scheduled_at->toDateString(),
                'status' => 'present',
                'joined_at' => now(),
            ]
        );

        return response()->json([
            'data' => [
                'id' => $liveClass->id,
                'title' => $liveClass->title,
                'provider' => $liveClass->provider,
                'meeting_url' => $liveClass->meeting_url,
                'passcode' => $liveClass->passcode,
            ],
        ]);
    }

    public function calendar(Request $request): JsonResponse
    {
        $courseIds = Enrollment::query()->where('user_id', $request->user()->id)->pluck('course_id');

        $liveClasses = LiveClass::query()
            ->whereIn('course_id', $courseIds)
            ->where('status', '!=', 'cancelled')
            ->with('course:id,title')
            ->get(['id', 'course_id', 'title', 'provider', 'scheduled_at', 'ends_at', 'status']);

        $assignments = Assignment::query()
            ->whereIn('course_id', $courseIds)
            ->where('status', 'published')
            ->whereNotNull('due_at')
            ->with('course:id,title')
            ->get(['id', 'course_id', 'title', 'due_at']);

        $exams = Exam::query()
            ->whereIn('course_id', $courseIds)
            ->where('status', 'published')
            ->with('course:id,title')
            ->get(['id', 'course_id', 'title', 'starts_at', 'ends_at']);

        return response()->json([
            'data' => [
                'live_classes' => $liveClasses,
                'assignments' => $assignments,
                'exams' => $exams,
            ],
        ]);
    }

    public function attendance(Request $request): JsonResponse
    {
        $items = Attendance::query()
            ->where('student_id', $request->user()->id)
            ->with(['course:id,title', 'liveClass:id,title,scheduled_at'])
            ->latest('attendance_date')
            ->paginate($request->integer('per_page', 20));

        return response()->json($items);
    }

    public function assignments(Request $request): JsonResponse
    {
        $studentId = $request->user()->id;
        $courseIds = Enrollment::query()->where('user_id', $studentId)->pluck('course_id');

        $assignments = Assignment::query()
            ->whereIn('course_id', $courseIds)
            ->where('status', 'published')
            ->with([
                'course:id,title',
                'submissions' => fn ($q) => $q->where('student_id', $studentId),
            ])
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($assignments);
    }

    public function submitAssignment(Request $request, int $assignmentId): JsonResponse
    {
        $assignment = Assignment::query()->findOrFail($assignmentId);
        $isEnrolled = Enrollment::query()->where('user_id', $request->user()->id)->where('course_id', $assignment->course_id)->exists();

        if (! $isEnrolled) {
            return response()->json(['message' => 'Not enrolled in this course.'], 403);
        }

        $isLate = $assignment->due_at && now()->gt($assignment->due_at);
        if ($isLate && ! $assignment->allow_late_submission) {
            return response()->json(['message' => 'Late submissions are not allowed for this assignment.'], 422);
        }

        $validated = $request->validate([
            'submission_text' => ['nullable', 'string'],
            'file_path' => ['nullable', 'string', 'max:255'],
            'file_name' => ['nullable', 'string', 'max:255'],
        ]);

        $submission = AssignmentSubmission::query()->updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_id' => $request->user()->id],
            [
                ...$validated,
                'submitted_at' => now(),
                'is_late' => $isLate,
                'status' => 'submitted',
            ]
        );

        return response()->json(['message' => 'Assignment submitted.', 'data' => $submission], 201);
    }

    public function exams(Request $request): JsonResponse
    {
        $studentId = $request->user()->id;
        $courseIds = Enrollment::query()->where('user_id', $studentId)->pluck('course_id');

        $exams = Exam::query()
            ->whereIn('course_id', $courseIds)
            ->where('status', 'published')
            ->with(['course:id,title', 'attempts' => fn ($q) => $q->where('student_id', $studentId)])
            ->withCount('questions')
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($exams);
    }

    public function startExam(Request $request, int $examId): JsonResponse
    {
        $exam = Exam::query()->with([
            'questions' => fn ($q) => $q->select(
                'question_bank.id',
                'question_bank.type',
                'question_bank.difficulty',
                'question_bank.question_text',
                'question_bank.options_json',
                'question_bank.marks',
            ),
        ])->findOrFail($examId);
        $isEnrolled = Enrollment::query()->where('user_id', $request->user()->id)->where('course_id', $exam->course_id)->exists();

        if (! $isEnrolled || $exam->status !== 'published') {
            return response()->json(['message' => 'Forbidden or exam unavailable.'], 403);
        }

        $attemptsCount = ExamAttempt::query()->where('exam_id', $exam->id)->where('student_id', $request->user()->id)->count();
        if ($attemptsCount >= $exam->max_attempts) {
            return response()->json(['message' => 'Maximum exam attempts reached.'], 422);
        }

        $attempt = ExamAttempt::query()->create([
            'exam_id' => $exam->id,
            'student_id' => $request->user()->id,
            'attempt_number' => $attemptsCount + 1,
            'started_at' => now(),
            'total_marks' => $exam->total_marks,
            'status' => 'in_progress',
        ]);

        return response()->json([
            'data' => [
                'attempt' => $attempt,
                'exam' => $exam,
            ],
        ], 201);
    }

    public function submitExam(Request $request, int $attemptId): JsonResponse
    {
        $attempt = ExamAttempt::query()->where('student_id', $request->user()->id)->findOrFail($attemptId);
        if ($attempt->status !== 'in_progress') {
            return response()->json(['message' => 'This attempt has already been submitted.'], 422);
        }

        $validated = $request->validate([
            'answers' => ['required', 'array'],
            'time_spent_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        $graded = $this->grading->submitAndGrade(
            $attempt,
            $validated['answers'],
            (int) ($validated['time_spent_seconds'] ?? 0),
        );

        return response()->json(['message' => 'Exam submitted.', 'data' => $graded]);
    }

    public function results(Request $request): JsonResponse
    {
        $attempts = ExamAttempt::query()
            ->where('student_id', $request->user()->id)
            ->with(['exam:id,title,course_id,passing_marks', 'exam.course:id,title'])
            ->latest('submitted_at')
            ->paginate($request->integer('per_page', 15));

        return response()->json($attempts);
    }

    public function certificates(Request $request): JsonResponse
    {
        $certs = Certificate::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'issued')
            ->with('course:id,title,slug')
            ->latest('issued_at')
            ->get();

        return response()->json(['data' => $certs]);
    }

    public function payments(Request $request): JsonResponse
    {
        $payments = Payment::query()
            ->where('user_id', $request->user()->id)
            ->with(['course:id,title', 'subscription.plan:id,name', 'coupon:id,code'])
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($payments);
    }

    public function checkoutCourse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'coupon_code' => ['nullable', 'string'],
            'payment_method' => ['required', Rule::in(['card', 'upi', 'bank_transfer', 'stripe', 'razorpay'])],
        ]);

        $payment = $this->payments->createCourseCheckout(
            $request->user()->id,
            (int) $validated['course_id'],
            $validated['coupon_code'] ?? null,
            $validated['payment_method'],
            $validated['batch_id'] ?? null,
            'paid',
            $request->user()->id,
        );

        return response()->json(['message' => 'Payment completed and course enrolled.', 'data' => $payment], 201);
    }

    public function checkoutSubscription(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'coupon_code' => ['nullable', 'string'],
            'payment_method' => ['required', Rule::in(['card', 'upi', 'stripe', 'razorpay'])],
        ]);

        $payment = $this->payments->createSubscriptionCheckout(
            $request->user()->id,
            (int) $validated['plan_id'],
            $validated['coupon_code'] ?? null,
            $validated['payment_method'],
            $request->user()->id,
        );

        return response()->json(['message' => 'Subscription activated.', 'data' => $payment], 201);
    }
}
