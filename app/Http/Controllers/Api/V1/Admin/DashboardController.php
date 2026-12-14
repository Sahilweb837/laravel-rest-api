<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\LiveClass;
use App\Models\Message;
use App\Models\Payment;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();

        $userCounts = User::query()
            ->whereIn('role', [User::ROLE_STUDENT, User::ROLE_INSTRUCTOR])
            ->selectRaw("SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) as students_count, SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) as instructors_count", [User::ROLE_STUDENT, User::ROLE_INSTRUCTOR])
            ->first();
        $totalStudents = (int) ($userCounts->students_count ?? 0);
        $totalInstructors = (int) ($userCounts->instructors_count ?? 0);

        $courseCounts = Course::query()
            ->selectRaw("COUNT(*) as total_count, SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published_count")
            ->first();
        $totalCourses = (int) ($courseCounts->total_count ?? 0);
        $publishedCourses = (int) ($courseCounts->published_count ?? 0);

        $enrollmentCounts = Enrollment::query()
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count")
            ->first();
        $activeEnrollments = (int) ($enrollmentCounts->active_count ?? 0);
        $completedEnrollments = (int) ($enrollmentCounts->completed_count ?? 0);

        $totalRevenue = (float) Payment::query()->where('status', 'paid')->sum('total_amount');
        $monthlyRevenue = (float) Payment::query()
            ->where('status', 'paid')
            ->whereMonth('paid_at', now()->month)
            ->whereYear('paid_at', now()->year)
            ->sum('total_amount');

        $openTickets = SupportTicket::query()->whereIn('status', ['open', 'in_progress'])->count();
        $upcomingLiveClassesCount = LiveClass::query()->whereIn('status', ['scheduled', 'live', 'rescheduled'])->where('scheduled_at', '>=', now()->subHours(2))->count();

        // Active Courses Progress (1 grouped aggregate query instead of 2 per course)
        $activeCourses = Course::query()
            ->with(['category:id,name,color', 'instructor:id,name'])
            ->withCount(['lessons' => fn ($q) => $q->where('is_published', true), 'enrollments'])
            ->orderByDesc('enrollments_count')
            ->limit(4)
            ->get();

        $courseProgressStats = $activeCourses->isEmpty()
            ? collect()
            : Enrollment::query()
                ->whereIn('course_id', $activeCourses->pluck('id'))
                ->selectRaw('course_id, AVG(progress_percent) as avg_progress, AVG(completed_lessons_count) as avg_completed')
                ->groupBy('course_id')
                ->get()
                ->keyBy('course_id');

        $activeCourseCards = $activeCourses->map(function (Course $course) use ($courseProgressStats) {
            $stats = $courseProgressStats->get($course->id);
            $avgProgress = (float) ($stats->avg_progress ?? 0);
            $completedLessonsAvg = (int) round((float) ($stats->avg_completed ?? 0));

            return [
                'id' => $course->id,
                'title' => $course->title,
                'slug' => $course->slug,
                'category' => $course->category?->name ?? 'General',
                'instructor_name' => $course->instructor?->name,
                'lessons_count' => $course->lessons_count,
                'completed_lessons_avg' => $completedLessonsAvg,
                'enrollments_count' => $course->enrollments_count,
                'progress_percent' => round($avgProgress, 1),
                'duration_minutes' => $course->duration_minutes,
            ];
        });

        // Top Performing / Recommended Courses grid
        $topCourses = Course::query()
            ->where('status', 'published')
            ->with(['category:id,name,color', 'instructor:id,name,avatar_url'])
            ->withCount(['enrollments', 'lessons'])
            ->orderByDesc('is_featured')
            ->orderByDesc('rating_count')
            ->limit(6)
            ->get();

        // Weekly Activity Strip (4 grouped range queries instead of 28 per-day queries)
        $startOfWeek = now()->startOfWeek(Carbon::MONDAY);
        $endOfWeek = $startOfWeek->copy()->addDays(6)->endOfDay();

        $enrollByDay = Enrollment::query()
            ->whereBetween('enrolled_at', [$startOfWeek, $endOfWeek])
            ->selectRaw('DATE(enrolled_at) as d, COUNT(*) as cnt')
            ->groupBy('d')
            ->pluck('cnt', 'd');

        $watchByDay = Enrollment::query()
            ->whereBetween('updated_at', [$startOfWeek, $endOfWeek])
            ->selectRaw('DATE(updated_at) as d, SUM(total_watch_seconds) as secs')
            ->groupBy('d')
            ->pluck('secs', 'd');

        $paymentsByDay = Payment::query()
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$startOfWeek, $endOfWeek])
            ->selectRaw('DATE(paid_at) as d, SUM(total_amount) as total')
            ->groupBy('d')
            ->pluck('total', 'd');

        $classesByDay = LiveClass::query()
            ->whereBetween('scheduled_at', [$startOfWeek, $endOfWeek])
            ->selectRaw('DATE(scheduled_at) as d, COUNT(*) as cnt')
            ->groupBy('d')
            ->pluck('cnt', 'd');

        $weeklyActivity = collect(range(0, 6))->map(function (int $offset) use ($startOfWeek, $enrollByDay, $watchByDay, $paymentsByDay, $classesByDay) {
            $day = $startOfWeek->copy()->addDays($offset);
            $dateStr = $day->toDateString();
            $enrollCount = (int) ($enrollByDay[$dateStr] ?? 0);
            $paymentSum = (float) ($paymentsByDay[$dateStr] ?? 0);
            $classesCount = (int) ($classesByDay[$dateStr] ?? 0);
            $watchSeconds = (int) ($watchByDay[$dateStr] ?? 0);

            return [
                'day_short' => $day->format('D'),
                'day_number' => (int) $day->format('j'),
                'date' => $dateStr,
                'is_today' => $day->isToday(),
                'is_active' => ($enrollCount + $classesCount + ($paymentSum > 0 ? 1 : 0)) > 0 || $day->isToday(),
                'enrollments' => $enrollCount,
                'revenue' => round($paymentSum, 2),
                'live_classes' => $classesCount,
                'watch_minutes' => (int) round($watchSeconds / 60),
            ];
        });

        $upcomingLiveClasses = LiveClass::query()
            ->with(['course:id,title', 'batch:id,name', 'instructor:id,name'])
            ->whereIn('status', ['scheduled', 'live', 'rescheduled'])
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get();

        $recentPayments = Payment::query()
            ->with(['user:id,name,email', 'course:id,title', 'subscription.plan:id,name'])
            ->latest()
            ->limit(5)
            ->get();

        $recentAuditLogs = AuditLog::query()
            ->with('user:id,name,role')
            ->latest('created_at')
            ->limit(6)
            ->get();

        return response()->json([
            'data' => [
                'kpis' => [
                    'total_students' => $totalStudents,
                    'total_instructors' => $totalInstructors,
                    'total_courses' => $totalCourses,
                    'published_courses' => $publishedCourses,
                    'active_enrollments' => $activeEnrollments,
                    'completed_enrollments' => $completedEnrollments,
                    'total_revenue' => round($totalRevenue, 2),
                    'monthly_revenue' => round($monthlyRevenue, 2),
                    'open_tickets' => $openTickets,
                    'upcoming_live_classes' => $upcomingLiveClassesCount,
                    'certificates_issued' => Certificate::query()->where('status', 'issued')->count(),
                    'unread_messages' => Message::query()->where('recipient_id', $user->id)->whereNull('read_at')->count(),
                ],
                'admin_summary' => [
                    'name' => $user->name,
                    'headline' => $user->headline ?? ucfirst(str_replace('_', ' ', $user->role)),
                    'avatar_url' => $user->avatar_url,
                    'points' => $user->points,
                    'streak_days' => $user->streak_days,
                    'goals_in_month' => $user->goals_in_month,
                    'live_classes_count' => LiveClass::query()->count(),
                    'pending_submissions' => DB::table('assignment_submissions')->where('status', 'submitted')->count(),
                    'open_tickets_count' => $openTickets,
                ],
                'active_course_cards' => $activeCourseCards,
                'top_courses' => $topCourses,
                'weekly_activity' => $weeklyActivity,
                'upcoming_live_classes' => $upcomingLiveClasses,
                'recent_payments' => $recentPayments,
                'recent_audit_logs' => $recentAuditLogs,
            ],
        ]);
    }

    public function globalSearch(Request $request): JsonResponse
    {
        $q = trim($request->string('q')->toString());
        if ($q === '') {
            return response()->json(['data' => ['users' => [], 'courses' => [], 'batches' => [], 'tickets' => []]]);
        }

        $users = User::query()
            ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
            ->select('id', 'name', 'email', 'role', 'status')
            ->limit(6)
            ->get();

        $courses = Course::query()
            ->where('title', 'like', "%{$q}%")
            ->select('id', 'title', 'slug', 'status', 'price')
            ->limit(6)
            ->get();

        $batches = Batch::query()
            ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"))
            ->select('id', 'name', 'code', 'status')
            ->limit(6)
            ->get();

        $tickets = SupportTicket::query()
            ->where(fn ($w) => $w->where('ticket_number', 'like', "%{$q}%")->orWhere('subject', 'like', "%{$q}%"))
            ->select('id', 'ticket_number', 'subject', 'status', 'priority')
            ->limit(6)
            ->get();

        return response()->json([
            'data' => [
                'users' => $users,
                'courses' => $courses,
                'batches' => $batches,
                'tickets' => $tickets,
            ],
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        $revenueByCourse = Payment::query()
            ->where('payments.status', 'paid')
            ->whereNotNull('payments.course_id')
            ->join('courses', 'payments.course_id', '=', 'courses.id')
            ->select('courses.id', 'courses.title', DB::raw('COUNT(payments.id) as sales_count'), DB::raw('SUM(payments.total_amount) as revenue'))
            ->groupBy('courses.id', 'courses.title')
            ->orderByDesc('revenue')
            ->get();

        $enrollmentByStatus = Enrollment::query()
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->get();

        $attendanceStats = Attendance::query()
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->get();

        $examPerformance = ExamAttempt::query()
            ->whereIn('exam_attempts.status', ['graded', 'published'])
            ->join('exams', 'exam_attempts.exam_id', '=', 'exams.id')
            ->select(
                'exams.id',
                'exams.title',
                DB::raw('COUNT(exam_attempts.id) as attempts_count'),
                DB::raw('AVG(exam_attempts.percentage) as avg_percentage'),
                DB::raw('SUM(CASE WHEN exam_attempts.is_passed = 1 THEN 1 ELSE 0 END) as passed_count')
            )
            ->groupBy('exams.id', 'exams.title')
            ->get();

        $instructorWorkload = User::query()
            ->where('role', User::ROLE_INSTRUCTOR)
            ->withCount(['instructedCourses', 'instructedBatches'])
            ->get(['id', 'name', 'email', 'headline']);

        return response()->json([
            'data' => [
                'revenue_by_course' => $revenueByCourse,
                'enrollment_by_status' => $enrollmentByStatus,
                'attendance_stats' => $attendanceStats,
                'exam_performance' => $examPerformance,
                'instructor_workload' => $instructorWorkload,
            ],
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $type = $request->string('type', 'enrollments')->toString();
        $filename = "focotech-{$type}-".now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($type) {
            $out = fopen('php://output', 'w');
            if ($type === 'payments') {
                fputcsv($out, ['Invoice', 'Student', 'Email', 'Course', 'Total', 'Currency', 'Status', 'Paid At']);
                Payment::query()->with(['user', 'course'])->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            $row->invoice_number,
                            $row->user?->name,
                            $row->user?->email,
                            $row->course?->title ?? 'Subscription',
                            $row->total_amount,
                            $row->currency,
                            $row->status,
                            $row->paid_at?->toDateTimeString(),
                        ]);
                    }
                });
            } else {
                fputcsv($out, ['Student', 'Email', 'Course', 'Batch', 'Progress %', 'Status', 'Enrolled At']);
                Enrollment::query()->with(['student', 'course', 'batch'])->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            $row->student?->name,
                            $row->student?->email,
                            $row->course?->title,
                            $row->batch?->name ?? 'Self-Paced',
                            $row->progress_percent,
                            $row->status,
                            $row->enrolled_at?->toDateTimeString(),
                        ]);
                    }
                });
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
