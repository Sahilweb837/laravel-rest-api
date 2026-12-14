<?php

namespace App\Http\Controllers\Api\V1\Employee;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeLeave;
use App\Models\EmployeeProfile;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskComment;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\OfficeSchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class EmployeePortalController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function dashboard(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $user = $request->user();
        $month = now()->format('Y-m');
        $today = now()->toDateString();

        $profile = EmployeeProfile::query()->where('user_id', $user->id)->first();
        $todayAttendance = EmployeeAttendance::query()
            ->where('employee_id', $user->id)
            ->where('attendance_date', $today)
            ->first();

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $monthAttendance = EmployeeAttendance::query()
            ->where('employee_id', $user->id)
            ->whereBetween('attendance_date', [$monthStart, $monthEnd])
            ->get();

        $taskStats = EmployeeTask::query()
            ->where('employee_id', $user->id)
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status IN ('pending', 'in_progress', 'review') THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
            ")
            ->first();

        $leavesUsedThisMonth = (float) EmployeeLeave::query()
            ->where('employee_id', $user->id)
            ->where('leave_month', $month)
            ->where('status', 'approved')
            ->sum('total_days');

        $pendingLeavesCount = EmployeeLeave::query()
            ->where('employee_id', $user->id)
            ->where('status', 'pending')
            ->count();

        $latestSalary = EmployeeSalary::query()
            ->where('employee_id', $user->id)
            ->orderByDesc('salary_month')
            ->first();

        $unreadMessages = $user->receivedMessages()->whereNull('read_at')->count();
        $unreadNotifications = $user->appNotifications()->whereNull('read_at')->count();

        return response()->json([
            'data' => [
                'profile' => $profile,
                'today_attendance' => $todayAttendance,
                'attendance_summary' => [
                    'month' => $month,
                    'present' => $monthAttendance->where('status', 'present')->count(),
                    'wfh' => $monthAttendance->where('status', 'wfh')->count(),
                    'half_day' => $monthAttendance->where('status', 'half_day')->count(),
                    'absent' => $monthAttendance->where('status', 'absent')->count(),
                    'total_hours' => round((float) $monthAttendance->sum('work_hours'), 2),
                ],
                'tasks_summary' => [
                    'total' => (int) ($taskStats->total ?? 0),
                    'active' => (int) ($taskStats->active ?? 0),
                    'completed' => (int) ($taskStats->completed ?? 0),
                ],
                'leave_summary' => [
                    'month' => $month,
                    'quota' => (int) ($profile?->monthly_leave_quota ?? 2),
                    'used' => $leavesUsedThisMonth,
                    'pending' => $pendingLeavesCount,
                ],
                'latest_salary' => $latestSalary,
                'unread_messages' => $unreadMessages,
                'unread_notifications' => $unreadNotifications,
            ],
        ]);
    }

    public function tasks(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $search = trim($request->string('search')->toString());
        $tasks = EmployeeTask::query()
            ->with(['assigner:id,name,role', 'employee:id,name,email,role'])
            ->withCount('comments')
            ->where('employee_id', $request->user()->id)
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('priority')->toString() !== '', fn ($q) => $q->where('priority', $request->string('priority')->toString()))
            ->when($request->string('category')->toString() !== '', fn ($q) => $q->where('category', $request->string('category')->toString()))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', "%{$search}%")->orWhere('client_name', 'like', "%{$search}%")))
            ->orderByRaw("FIELD(status, 'in_progress', 'pending', 'review', 'blocked', 'completed')")
            ->latest()
            ->get();

        $all = EmployeeTask::query()->where('employee_id', $request->user()->id)->get(['status', 'due_date']);
        $today = now()->toDateString();

        return response()->json([
            'data' => $tasks,
            'summary' => [
                'total' => $all->count(),
                'pending' => $all->where('status', 'pending')->count(),
                'in_progress' => $all->where('status', 'in_progress')->count(),
                'review' => $all->where('status', 'review')->count(),
                'blocked' => $all->where('status', 'blocked')->count(),
                'completed' => $all->where('status', 'completed')->count(),
                'overdue' => $all->filter(fn ($t) => $t->status !== 'completed' && $t->due_date && $t->due_date->toDateString() < $today)->count(),
            ],
        ]);
    }

    public function storeTask(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'client_name' => ['nullable', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:60'],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'status' => ['nullable', Rule::in(['pending', 'in_progress', 'review'])],
            'due_date' => ['nullable', 'date'],
        ]);

        $me = $request->user();
        $task = EmployeeTask::query()->create([
            'employee_id' => $me->id,
            'assigned_by' => $me->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'client_name' => $validated['client_name'] ?? 'Internal',
            'category' => $validated['category'] ?? 'general',
            'priority' => $validated['priority'] ?? 'medium',
            'status' => $validated['status'] ?? 'in_progress',
            'progress_percent' => ($validated['status'] ?? 'in_progress') === 'in_progress' ? 20 : 0,
            'due_date' => $validated['due_date'] ?? null,
        ]);

        return response()->json([
            'message' => 'Task created in your work queue.',
            'data' => $task->load(['assigner:id,name,role', 'employee:id,name,email,role'])->loadCount('comments'),
        ], 201);
    }

    public function updateTaskStatus(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $task = EmployeeTask::query()
            ->where('employee_id', $request->user()->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'in_progress', 'review', 'completed', 'blocked'])],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'work_note' => ['nullable', 'string', 'max:1500'],
        ]);

        $completedAt = $validated['status'] === 'completed' ? ($task->completed_at ?? now()) : null;
        $progress = $validated['progress_percent'] ?? ($validated['status'] === 'completed' ? 100 : $task->progress_percent);

        $task->update([
            'status' => $validated['status'],
            'progress_percent' => $progress,
            'work_note' => $validated['work_note'] ?? $task->work_note,
            'completed_at' => $completedAt,
        ]);

        if ($task->assigned_by && (int) $task->assigned_by !== (int) $request->user()->id) {
            $this->notifications->sendToUser(
                $task->assigned_by,
                'Work Status Updated',
                "{$request->user()->name} updated \"{$task->title}\" to ".str_replace('_', ' ', $task->status).'.',
                'task',
                '/tasks',
                ['task_id' => $task->id],
                $request->user()->id
            );
        }

        return response()->json([
            'message' => 'Work status updated.',
            'data' => $task->fresh(['assigner:id,name,role', 'employee:id,name,email,role'])->loadCount('comments'),
        ]);
    }

    public function taskComments(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $task = EmployeeTask::query()
            ->where('employee_id', $request->user()->id)
            ->findOrFail($id);

        $comments = EmployeeTaskComment::query()
            ->where('task_id', $task->id)
            ->with('user:id,name,email,role')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $comments]);
    }

    public function addTaskComment(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $task = EmployeeTask::query()
            ->where('employee_id', $request->user()->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
        ]);

        $comment = EmployeeTaskComment::query()->create([
            'task_id' => $task->id,
            'user_id' => $request->user()->id,
            'comment' => trim($validated['comment']),
        ]);

        if ($task->assigned_by && (int) $task->assigned_by !== (int) $request->user()->id) {
            $this->notifications->sendToUser(
                (int) $task->assigned_by,
                'Task Comment from Staff',
                "{$request->user()->name} commented on \"{$task->title}\".",
                'task',
                '/tasks',
                ['task_id' => $task->id],
                $request->user()->id
            );
        }

        return response()->json([
            'message' => 'Comment added.',
            'data' => $comment->load('user:id,name,email,role'),
        ], 201);
    }

    public function attendance(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $month = $request->string('month', now()->format('Y-m'))->toString();
        $start = Carbon::parse("{$month}-01")->startOfMonth()->toDateString();
        $end = Carbon::parse("{$month}-01")->endOfMonth()->toDateString();

        $rows = EmployeeAttendance::query()
            ->where('employee_id', $request->user()->id)
            ->whereBetween('attendance_date', [$start, $end])
            ->orderByDesc('attendance_date')
            ->get();

        return response()->json(['data' => $rows, 'month' => $month]);
    }

    public function checkIn(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $today = now()->toDateString();

        $existing = EmployeeAttendance::query()
            ->where('employee_id', $request->user()->id)
            ->where('attendance_date', $today)
            ->first();

        if ($existing && $existing->check_in_at) {
            return response()->json(['message' => 'Already checked in today.', 'data' => $existing]);
        }

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['present', 'wfh'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $record = EmployeeAttendance::query()->updateOrCreate(
            ['employee_id' => $request->user()->id, 'attendance_date' => $today],
            [
                'status' => $validated['status'] ?? 'present',
                'check_in_at' => now()->format('H:i'),
                'note' => $validated['note'] ?? null,
                'marked_by' => $request->user()->id,
            ]
        );

        return response()->json(['message' => 'Checked in successfully.', 'data' => $record], 201);
    }

    public function checkOut(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $today = now()->toDateString();

        $record = EmployeeAttendance::query()
            ->where('employee_id', $request->user()->id)
            ->where('attendance_date', $today)
            ->first();

        if (! $record || ! $record->check_in_at) {
            return response()->json(['message' => 'Please check in first before checking out.'], 422);
        }

        $checkOut = now()->format('H:i');
        $in = Carbon::parse("{$today} {$record->check_in_at}");
        $out = Carbon::parse("{$today} {$checkOut}");
        $hours = round(max(0, $in->diffInMinutes($out, false)) / 60, 2);

        $record->update([
            'check_out_at' => $checkOut,
            'work_hours' => $hours,
        ]);

        return response()->json(['message' => 'Checked out successfully.', 'data' => $record->fresh()]);
    }

    public function leaves(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $rows = EmployeeLeave::query()
            ->with('reviewer:id,name')
            ->where('employee_id', $request->user()->id)
            ->when($request->string('month')->toString() !== '', fn ($q) => $q->where('leave_month', $request->string('month')->toString()))
            ->latest()
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function applyLeave(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'leave_type' => ['required', Rule::in(['casual', 'sick', 'paid', 'unpaid'])],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $from = Carbon::parse($validated['from_date']);
        $to = Carbon::parse($validated['to_date']);
        $days = $from->diffInDays($to) + 1;
        $leaveMonth = $from->format('Y-m');

        $leave = EmployeeLeave::query()->create([
            'employee_id' => $request->user()->id,
            'leave_month' => $leaveMonth,
            'leave_type' => $validated['leave_type'],
            'from_date' => $from->toDateString(),
            'to_date' => $to->toDateString(),
            'total_days' => $days,
            'reason' => $validated['reason'],
            'status' => 'pending',
        ]);

        $adminIds = User::query()
            ->whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN])
            ->where('status', 'active')
            ->pluck('id');

        $this->notifications->sendToUsers(
            $adminIds,
            'Monthly Leave Application',
            "{$request->user()->name} applied for {$days} day(s) {$validated['leave_type']} leave ({$leave->from_date->format('Y-m-d')}).",
            'leave',
            '/office',
            ['leave_id' => $leave->id],
            $request->user()->id
        );

        return response()->json(['message' => 'Leave application submitted.', 'data' => $leave], 201);
    }

    public function salaries(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $profile = EmployeeProfile::query()->where('user_id', $request->user()->id)->first();
        $rows = EmployeeSalary::query()
            ->where('employee_id', $request->user()->id)
            ->orderByDesc('salary_month')
            ->get();

        return response()->json([
            'data' => $rows,
            'monthly_package' => (float) ($profile?->monthly_salary ?? 0),
        ]);
    }
}
