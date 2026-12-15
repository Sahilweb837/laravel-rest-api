<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeLeave;
use App\Models\EmployeeProfile;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskComment;
use App\Models\OfficeClient;
use App\Models\OfficeExpense;
use App\Models\TeamChannel;
use App\Models\TeamMessage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\OfficeSchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class OfficeOperationsController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function overview(): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        if (! User::query()->where('role', User::ROLE_EMPLOYEE)->exists()) {
            OfficeSchemaService::seedDefaultsIfEmpty();
        }

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $monthKey = now()->format('Y-m');

        $expenseMonth = (float) OfficeExpense::query()
            ->whereBetween('expense_date', [$monthStart, $monthEnd])
            ->sum('amount');
        $expenseTotal = (float) OfficeExpense::query()->sum('amount');
        $expensePending = (float) OfficeExpense::query()->where('status', 'pending')->sum('amount');

        $expenseByCategory = OfficeExpense::query()
            ->selectRaw('category, COUNT(*) as count, COALESCE(SUM(amount), 0) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->get();

        $clientStats = OfficeClient::query()
            ->selectRaw("
                COUNT(*) as total_clients,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_clients,
                COALESCE(SUM(project_value), 0) as total_project_value,
                COALESCE(SUM(paid_amount), 0) as total_paid_amount
            ")
            ->first();

        $activeEmployees = User::query()
            ->where('role', User::ROLE_EMPLOYEE)
            ->where('status', 'active')
            ->count();

        $pendingLeaves = EmployeeLeave::query()->where('status', 'pending')->count();
        $openTasks = EmployeeTask::query()->whereIn('status', ['pending', 'in_progress', 'review'])->count();
        $completedTasks = EmployeeTask::query()->where('status', 'completed')->count();

        $unpaidSalariesAmount = (float) EmployeeSalary::query()
            ->where('salary_month', $monthKey)
            ->where('status', '!=', 'paid')
            ->sum('net_salary');
        $paidSalariesMonth = (float) EmployeeSalary::query()
            ->where('salary_month', $monthKey)
            ->where('status', 'paid')
            ->sum('net_salary');

        $recentExpenses = OfficeExpense::query()->latest('expense_date')->limit(5)->get();
        $pendingLeaveItems = EmployeeLeave::query()
            ->with('employee:id,name,email')
            ->where('status', 'pending')
            ->latest()
            ->limit(5)
            ->get();

        $totalValue = (float) ($clientStats->total_project_value ?? 0);
        $totalCollected = (float) ($clientStats->total_paid_amount ?? 0);

        return response()->json([
            'data' => [
                'kpis' => [
                    'expense_this_month' => $expenseMonth,
                    'expense_total' => $expenseTotal,
                    'expense_pending' => $expensePending,
                    'total_clients' => (int) ($clientStats->total_clients ?? 0),
                    'active_clients' => (int) ($clientStats->active_clients ?? 0),
                    'clients_value' => $totalValue,
                    'clients_collected' => $totalCollected,
                    'clients_due' => max(0, $totalValue - $totalCollected),
                    'active_employees' => $activeEmployees,
                    'pending_leaves' => $pendingLeaves,
                    'open_tasks' => $openTasks,
                    'completed_tasks' => $completedTasks,
                    'unpaid_salaries_month' => $unpaidSalariesAmount,
                    'paid_salaries_month' => $paidSalariesMonth,
                ],
                'expense_by_category' => $expenseByCategory,
                'recent_expenses' => $recentExpenses,
                'pending_leaves' => $pendingLeaveItems,
                'current_month' => $monthKey,
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Employees & Credentials (Created & Managed by Admin / Super Admin)
    // -------------------------------------------------------------------------

    public function employeesIndex(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $month = $request->string('month', now()->format('Y-m'))->toString();
        $today = now()->toDateString();

        $query = User::query()
            ->where('role', User::ROLE_EMPLOYEE)
            ->with([
                'employeeProfile',
                'employeeSalaries' => fn ($q) => $q->where('salary_month', $month),
                'employeeAttendances' => fn ($q) => $q->where('attendance_date', $today),
            ])
            ->withCount([
                'employeeTasks as open_tasks_count' => fn ($q) => $q->whereIn('status', ['pending', 'in_progress', 'review']),
                'employeeLeaves as pending_leaves_count' => fn ($q) => $q->where('status', 'pending'),
            ])
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('department')->toString() !== '', function ($q) use ($request) {
                $dept = $request->string('department')->toString();
                $q->whereHas('employeeProfile', fn ($p) => $p->where('department', $dept));
            })
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = trim($request->string('search')->toString());
                $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%"));
            })
            ->latest();

        return response()->json(['data' => $query->get()]);
    }

    public function storeEmployee(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', 'unique:users,email'],
            'password' => ['required', 'string', 'min:3', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
            'employee_code' => ['nullable', 'string', 'max:32', 'unique:employee_profiles,employee_code'],
            'department' => ['required', 'string', 'max:80'],
            'designation' => ['required', 'string', 'max:100'],
            'monthly_salary' => ['required', 'numeric', 'min:0'],
            'monthly_leave_quota' => ['nullable', 'integer', 'min:0', 'max:31'],
            'joining_date' => ['nullable', 'date'],
            'bank_account' => ['nullable', 'string', 'max:120'],
        ]);

        $employee = DB::transaction(function () use ($validated) {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password']),
                'role' => User::ROLE_EMPLOYEE,
                'phone' => $validated['phone'] ?? null,
                'headline' => "{$validated['designation']} · {$validated['department']}",
                'status' => $validated['status'] ?? 'active',
                'email_verified_at' => now(),
            ]);

            $code = ! empty($validated['employee_code'])
                ? strtoupper(trim($validated['employee_code']))
                : 'NC-EMP-'.str_pad((string) $user->id, 3, '0', STR_PAD_LEFT);

            EmployeeProfile::query()->create([
                'user_id' => $user->id,
                'employee_code' => $code,
                'department' => $validated['department'],
                'designation' => $validated['designation'],
                'monthly_salary' => $validated['monthly_salary'],
                'monthly_leave_quota' => $validated['monthly_leave_quota'] ?? 2,
                'joining_date' => $validated['joining_date'] ?? now()->toDateString(),
                'bank_account' => $validated['bank_account'] ?? null,
            ]);

            return $user->load('employeeProfile');
        });

        AuditLogger::log('employee.created', "Created employee account {$employee->email}", $employee, null, null, $request->user()->id, $request);

        return response()->json([
            'message' => 'Employee login account created successfully.',
            'data' => $employee,
        ], 201);
    }

    public function updateEmployee(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $user = User::query()->where('role', User::ROLE_EMPLOYEE)->findOrFail($id);
        $profile = EmployeeProfile::query()->where('user_id', $user->id)->first();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:3', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
            'employee_code' => [
                'nullable',
                'string',
                'max:32',
                Rule::unique('employee_profiles', 'employee_code')->ignore($profile?->id),
            ],
            'department' => ['sometimes', 'required', 'string', 'max:80'],
            'designation' => ['sometimes', 'required', 'string', 'max:100'],
            'monthly_salary' => ['sometimes', 'numeric', 'min:0'],
            'monthly_leave_quota' => ['nullable', 'integer', 'min:0', 'max:31'],
            'joining_date' => ['nullable', 'date'],
            'bank_account' => ['nullable', 'string', 'max:120'],
        ]);

        DB::transaction(function () use ($user, $profile, $validated) {
            $userPayload = array_filter([
                'name' => $validated['name'] ?? null,
                'email' => isset($validated['email']) ? strtolower(trim($validated['email'])) : null,
                'phone' => $validated['phone'] ?? $user->phone,
                'status' => $validated['status'] ?? $user->status,
            ], fn ($v) => $v !== null);

            if (! empty($validated['password'])) {
                $userPayload['password'] = Hash::make($validated['password']);
            }
            if (isset($validated['designation']) || isset($validated['department'])) {
                $userPayload['headline'] = ($validated['designation'] ?? $profile?->designation ?? 'Staff')
                    .' · '.($validated['department'] ?? $profile?->department ?? 'Operations');
            }

            $user->update($userPayload);

            EmployeeProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'employee_code' => $validated['employee_code'] ?? $profile?->employee_code ?? ('NC-EMP-'.str_pad((string) $user->id, 3, '0', STR_PAD_LEFT)),
                    'department' => $validated['department'] ?? $profile?->department ?? 'Operations',
                    'designation' => $validated['designation'] ?? $profile?->designation ?? 'Executive',
                    'monthly_salary' => $validated['monthly_salary'] ?? $profile?->monthly_salary ?? 0,
                    'monthly_leave_quota' => $validated['monthly_leave_quota'] ?? $profile?->monthly_leave_quota ?? 2,
                    'joining_date' => $validated['joining_date'] ?? $profile?->joining_date,
                    'bank_account' => $validated['bank_account'] ?? $profile?->bank_account,
                ]
            );
        });

        AuditLogger::log('employee.updated', "Updated employee {$user->email}", $user, null, null, $request->user()->id, $request);

        return response()->json([
            'message' => 'Employee updated successfully.',
            'data' => $user->fresh('employeeProfile'),
        ]);
    }

    public function destroyEmployee(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $user = User::query()->where('role', User::ROLE_EMPLOYEE)->findOrFail($id);
        $email = $user->email;

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->update(['status' => 'suspended']);
            $user->delete();
        });

        AuditLogger::log('employee.deleted', "Deleted employee {$email}", $user, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'Employee deleted successfully.']);
    }

    // -------------------------------------------------------------------------
    // Employee Tasks / Status of Work
    // -------------------------------------------------------------------------

    public function tasksIndex(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $search = trim($request->string('search')->toString());
        $tasks = EmployeeTask::query()
            ->with(['employee:id,name,email,role', 'assigner:id,name,role'])
            ->withCount('comments')
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('priority')->toString() !== '', fn ($q) => $q->where('priority', $request->string('priority')->toString()))
            ->when($request->string('category')->toString() !== '', fn ($q) => $q->where('category', $request->string('category')->toString()))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(fn ($w) => $w->where('title', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%"));
            })
            ->orderByRaw("FIELD(status, 'in_progress', 'pending', 'review', 'blocked', 'completed')")
            ->latest()
            ->get();

        $allTasks = EmployeeTask::query()->get(['status', 'due_date']);
        $today = now()->toDateString();
        $summary = [
            'total' => $allTasks->count(),
            'pending' => $allTasks->where('status', 'pending')->count(),
            'in_progress' => $allTasks->where('status', 'in_progress')->count(),
            'review' => $allTasks->where('status', 'review')->count(),
            'blocked' => $allTasks->where('status', 'blocked')->count(),
            'completed' => $allTasks->where('status', 'completed')->count(),
            'overdue' => $allTasks->filter(fn ($t) => $t->status !== 'completed' && $t->due_date && $t->due_date->toDateString() < $today)->count(),
        ];

        $assignableUsers = User::query()
            ->whereIn('role', [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR, User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN])
            ->where('status', 'active')
            ->orderByRaw("FIELD(role, 'employee', 'instructor', 'admin', 'super_admin')")
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);

        return response()->json([
            'data' => $tasks,
            'summary' => $summary,
            'assignable_users' => $assignableUsers,
        ]);
    }

    public function storeTask(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'client_name' => ['nullable', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:60'],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'status' => ['nullable', Rule::in(['pending', 'in_progress', 'review', 'completed', 'blocked'])],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'due_date' => ['nullable', 'date'],
            'notify_netchat' => ['nullable', 'boolean'],
        ]);

        $notifyNetChat = (bool) ($validated['notify_netchat'] ?? false);
        unset($validated['notify_netchat']);

        $task = EmployeeTask::query()->create([
            ...$validated,
            'assigned_by' => $request->user()->id,
            'category' => $validated['category'] ?? 'general',
            'priority' => $validated['priority'] ?? 'medium',
            'status' => $validated['status'] ?? 'pending',
            'progress_percent' => $validated['progress_percent'] ?? 0,
            'completed_at' => ($validated['status'] ?? 'pending') === 'completed' ? now() : null,
        ]);

        $this->notifications->sendToUser(
            (int) $validated['employee_id'],
            'New Work Assigned',
            "Task assigned: {$task->title}",
            'task',
            '/employee',
            ['task_id' => $task->id],
            $request->user()->id
        );

        if ($notifyNetChat) {
            try {
                \App\Services\InstituteAndChatSchemaService::seedTeamChannelsIfEmpty($request->user()->id);
                $channel = TeamChannel::query()->where('slug', 'tasks-and-sprints')->first()
                    ?? TeamChannel::query()->where('slug', 'general')->first();
                if ($channel) {
                    $assigneeName = User::query()->whereKey($task->employee_id)->value('name') ?? 'Team Member';
                    $duePart = $task->due_date ? " | Due: {$task->due_date->toDateString()}" : '';
                    TeamMessage::query()->create([
                        'channel_id' => $channel->id,
                        'user_id' => $request->user()->id,
                        'body' => "[Task Assigned] {$task->title} -> @{$assigneeName} (Priority: ".strtoupper($task->priority)."{$duePart})",
                    ]);
                    $channel->touch();
                }
            } catch (\Throwable) {
                // Keep task creation resilient even if chat table isn't seeded
            }
        }

        return response()->json([
            'message' => 'Task assigned.',
            'data' => $task->load(['employee:id,name,email,role', 'assigner:id,name,role'])->loadCount('comments'),
        ], 201);
    }

    public function updateTask(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $task = EmployeeTask::query()->findOrFail($id);

        $validated = $request->validate([
            'employee_id' => ['sometimes', 'integer', 'exists:users,id'],
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'client_name' => ['nullable', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:60'],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'status' => ['nullable', Rule::in(['pending', 'in_progress', 'review', 'completed', 'blocked'])],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'due_date' => ['nullable', 'date'],
            'work_note' => ['nullable', 'string', 'max:1500'],
        ]);

        if (isset($validated['status'])) {
            if ($validated['status'] === 'completed') {
                $validated['completed_at'] = $task->completed_at ?? now();
                $validated['progress_percent'] = $validated['progress_percent'] ?? 100;
            } else {
                $validated['completed_at'] = null;
            }
        }

        $task->update($validated);

        return response()->json([
            'message' => 'Task updated.',
            'data' => $task->fresh(['employee:id,name,email,role', 'assigner:id,name,role'])->loadCount('comments'),
        ]);
    }

    public function destroyTask(int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        EmployeeTask::query()->findOrFail($id)->delete();

        return response()->json(['message' => 'Task deleted.']);
    }

    public function taskComments(int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $task = EmployeeTask::query()->findOrFail($id);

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
        $task = EmployeeTask::query()->findOrFail($id);

        $validated = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
        ]);

        $comment = EmployeeTaskComment::query()->create([
            'task_id' => $task->id,
            'user_id' => $request->user()->id,
            'comment' => trim($validated['comment']),
        ]);

        if ($task->employee_id && (int) $task->employee_id !== (int) $request->user()->id) {
            $this->notifications->sendToUser(
                (int) $task->employee_id,
                'New Task Comment',
                "{$request->user()->name} commented on \"{$task->title}\".",
                'task',
                '/employee',
                ['task_id' => $task->id],
                $request->user()->id
            );
        }

        return response()->json([
            'message' => 'Comment added.',
            'data' => $comment->load('user:id,name,email,role'),
        ], 201);
    }

    // -------------------------------------------------------------------------
    // Attendance Management
    // -------------------------------------------------------------------------

    public function attendanceIndex(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $month = $request->string('month', now()->format('Y-m'))->toString();
        $start = Carbon::parse("{$month}-01")->startOfMonth()->toDateString();
        $end = Carbon::parse("{$month}-01")->endOfMonth()->toDateString();

        $rows = EmployeeAttendance::query()
            ->with('employee:id,name,email')
            ->whereBetween('attendance_date', [$start, $end])
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
            ->orderByDesc('attendance_date')
            ->get();

        return response()->json(['data' => $rows, 'month' => $month]);
    }

    public function upsertAttendance(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:users,id'],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', Rule::in(['present', 'half_day', 'absent', 'leave', 'wfh'])],
            'check_in_at' => ['nullable', 'string', 'max:16'],
            'check_out_at' => ['nullable', 'string', 'max:16'],
            'work_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $hours = $validated['work_hours'] ?? null;
        if ($hours === null && ! empty($validated['check_in_at']) && ! empty($validated['check_out_at'])) {
            try {
                $in = Carbon::parse($validated['attendance_date'].' '.$validated['check_in_at']);
                $out = Carbon::parse($validated['attendance_date'].' '.$validated['check_out_at']);
                $hours = round(max(0, $in->diffInMinutes($out, false)) / 60, 2);
            } catch (\Throwable) {
                $hours = 0;
            }
        }

        $record = EmployeeAttendance::query()->updateOrCreate(
            [
                'employee_id' => $validated['employee_id'],
                'attendance_date' => $validated['attendance_date'],
            ],
            [
                'status' => $validated['status'],
                'check_in_at' => $validated['check_in_at'] ?? null,
                'check_out_at' => $validated['check_out_at'] ?? null,
                'work_hours' => $hours ?? 0,
                'note' => $validated['note'] ?? null,
                'marked_by' => $request->user()->id,
            ]
        );

        return response()->json(['message' => 'Attendance saved.', 'data' => $record->load('employee:id,name,email')]);
    }

    // -------------------------------------------------------------------------
    // Monthly Leave Review
    // -------------------------------------------------------------------------

    public function leavesIndex(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $rows = EmployeeLeave::query()
            ->with(['employee:id,name,email', 'reviewer:id,name'])
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('month')->toString() !== '', fn ($q) => $q->where('leave_month', $request->string('month')->toString()))
            ->latest()
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function reviewLeave(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $leave = EmployeeLeave::query()->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        $leave->update([
            'status' => $validated['status'],
            'review_note' => $validated['review_note'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $this->notifications->sendToUser(
            $leave->employee_id,
            'Leave Request '.ucfirst($validated['status']),
            "Your leave ({$leave->from_date->format('Y-m-d')} to {$leave->to_date->format('Y-m-d')}) was {$validated['status']}.",
            'leave',
            '/employee',
            ['leave_id' => $leave->id],
            $request->user()->id
        );

        return response()->json([
            'message' => 'Leave request '.$validated['status'].'.',
            'data' => $leave->fresh(['employee:id,name,email', 'reviewer:id,name']),
        ]);
    }

    // -------------------------------------------------------------------------
    // Employee Salaries
    // -------------------------------------------------------------------------

    public function salariesIndex(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $month = $request->string('month', now()->format('Y-m'))->toString();

        $rows = EmployeeSalary::query()
            ->with('employee:id,name,email')
            ->when($month !== '', fn ($q) => $q->where('salary_month', $month))
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
            ->latest()
            ->get();

        return response()->json(['data' => $rows, 'month' => $month]);
    }

    public function upsertSalary(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:users,id'],
            'salary_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'base_salary' => ['required', 'numeric', 'min:0'],
            'bonus' => ['nullable', 'numeric', 'min:0'],
            'deductions' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(['pending', 'processing', 'paid'])],
            'payment_method' => ['nullable', Rule::in(['bank_transfer', 'upi', 'cash'])],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $bonus = (float) ($validated['bonus'] ?? 0);
        $deductions = (float) ($validated['deductions'] ?? 0);
        $net = max(0, (float) $validated['base_salary'] + $bonus - $deductions);

        $salary = EmployeeSalary::query()->updateOrCreate(
            [
                'employee_id' => $validated['employee_id'],
                'salary_month' => $validated['salary_month'],
            ],
            [
                'base_salary' => $validated['base_salary'],
                'bonus' => $bonus,
                'deductions' => $deductions,
                'net_salary' => $net,
                'status' => $validated['status'],
                'payment_method' => $validated['payment_method'] ?? 'bank_transfer',
                'paid_at' => $validated['status'] === 'paid' ? now() : null,
                'notes' => $validated['notes'] ?? null,
                'processed_by' => $request->user()->id,
            ]
        );

        return response()->json([
            'message' => 'Salary record saved.',
            'data' => $salary->load('employee:id,name,email'),
        ]);
    }

    public function generateMonthlySalaries(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $month = $request->validate(['salary_month' => ['required', 'regex:/^\d{4}-\d{2}$/']])['salary_month'];

        $employees = User::query()
            ->where('role', User::ROLE_EMPLOYEE)
            ->where('status', 'active')
            ->with('employeeProfile')
            ->get();

        $created = 0;
        foreach ($employees as $emp) {
            $base = (float) ($emp->employeeProfile?->monthly_salary ?? 0);
            $record = EmployeeSalary::query()->firstOrCreate(
                ['employee_id' => $emp->id, 'salary_month' => $month],
                [
                    'base_salary' => $base,
                    'bonus' => 0,
                    'deductions' => 0,
                    'net_salary' => $base,
                    'status' => 'pending',
                    'payment_method' => 'bank_transfer',
                    'processed_by' => $request->user()->id,
                ]
            );
            if ($record->wasRecentlyCreated) {
                $created++;
            }
        }

        return response()->json([
            'message' => "Generated {$created} salary sheet(s) for {$month}.",
            'created' => $created,
        ]);
    }

    public function markSalaryPaid(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $salary = EmployeeSalary::query()->findOrFail($id);

        $salary->update([
            'status' => 'paid',
            'paid_at' => now(),
            'processed_by' => $request->user()->id,
        ]);

        $this->notifications->sendToUser(
            $salary->employee_id,
            'Salary Credited',
            "Your salary for {$salary->salary_month} (₹{$salary->net_salary}) has been marked paid.",
            'salary',
            '/employee',
            ['salary_id' => $salary->id],
            $request->user()->id
        );

        return response()->json([
            'message' => 'Salary marked as paid.',
            'data' => $salary->fresh('employee:id,name,email'),
        ]);
    }

    // -------------------------------------------------------------------------
    // Office Expenses CRUD
    // -------------------------------------------------------------------------

    public function expensesIndex(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $query = OfficeExpense::query()
            ->with('recorder:id,name')
            ->when($request->string('category')->toString() !== '', fn ($q) => $q->where('category', $request->string('category')->toString()))
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('month')->toString() !== '', function ($q) use ($request) {
                $m = $request->string('month')->toString();
                $q->whereBetween('expense_date', [
                    Carbon::parse("{$m}-01")->startOfMonth()->toDateString(),
                    Carbon::parse("{$m}-01")->endOfMonth()->toDateString(),
                ]);
            })
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = trim($request->string('search')->toString());
                $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")
                    ->orWhere('vendor_name', 'like', "%{$s}%")
                    ->orWhere('reference_no', 'like', "%{$s}%"));
            })
            ->orderByDesc('expense_date')
            ->latest();

        return response()->json(['data' => $query->get()]);
    }

    public function storeExpense(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'max:64'],
            'vendor_name' => ['nullable', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'min:0'],
            'expense_date' => ['required', 'date'],
            'payment_mode' => ['nullable', Rule::in(['upi', 'bank_transfer', 'card', 'cash'])],
            'status' => ['nullable', Rule::in(['paid', 'pending', 'reimbursed'])],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $expense = OfficeExpense::query()->create([
            ...$validated,
            'payment_mode' => $validated['payment_mode'] ?? 'upi',
            'status' => $validated['status'] ?? 'paid',
            'recorded_by' => $request->user()->id,
        ]);

        AuditLogger::log('office_expense.created', "Recorded expense {$expense->title}", $expense, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'Office expense added.', 'data' => $expense], 201);
    }

    public function updateExpense(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $expense = OfficeExpense::query()->findOrFail($id);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'category' => ['sometimes', 'string', 'max:64'],
            'vendor_name' => ['nullable', 'string', 'max:160'],
            'amount' => ['sometimes', 'numeric', 'min:0'],
            'expense_date' => ['sometimes', 'date'],
            'payment_mode' => ['nullable', Rule::in(['upi', 'bank_transfer', 'card', 'cash'])],
            'status' => ['nullable', Rule::in(['paid', 'pending', 'reimbursed'])],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $expense->update($validated);

        return response()->json(['message' => 'Expense updated.', 'data' => $expense]);
    }

    public function destroyExpense(int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        OfficeExpense::query()->findOrFail($id)->delete();

        return response()->json(['message' => 'Expense deleted.']);
    }

    // -------------------------------------------------------------------------
    // Client Handling & Account CRM
    // -------------------------------------------------------------------------

    public function clientsIndex(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $rows = OfficeClient::query()
            ->with('assignedEmployee:id,name,email')
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('assigned_employee_id'), fn ($q) => $q->where('assigned_employee_id', $request->integer('assigned_employee_id')))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = trim($request->string('search')->toString());
                $q->where(fn ($w) => $w->where('company_name', 'like', "%{$s}%")
                    ->orWhere('contact_name', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('service_type', 'like', "%{$s}%"));
            })
            ->latest()
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function storeClient(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:180'],
            'contact_name' => ['required', 'string', 'max:140'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'service_type' => ['required', 'string', 'max:120'],
            'assigned_employee_id' => ['nullable', 'integer', 'exists:users,id'],
            'project_value' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['lead', 'active', 'on_hold', 'completed', 'closed'])],
            'next_followup_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $client = OfficeClient::query()->create([
            ...$validated,
            'project_value' => $validated['project_value'] ?? 0,
            'paid_amount' => $validated['paid_amount'] ?? 0,
            'status' => $validated['status'] ?? 'active',
        ]);

        return response()->json([
            'message' => 'Client added.',
            'data' => $client->load('assignedEmployee:id,name,email'),
        ], 201);
    }

    public function updateClient(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $client = OfficeClient::query()->findOrFail($id);

        $validated = $request->validate([
            'company_name' => ['sometimes', 'required', 'string', 'max:180'],
            'contact_name' => ['sometimes', 'required', 'string', 'max:140'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'service_type' => ['sometimes', 'string', 'max:120'],
            'assigned_employee_id' => ['nullable', 'integer', 'exists:users,id'],
            'project_value' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['lead', 'active', 'on_hold', 'completed', 'closed'])],
            'next_followup_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $client->update($validated);

        return response()->json([
            'message' => 'Client updated.',
            'data' => $client->fresh('assignedEmployee:id,name,email'),
        ]);
    }

    public function destroyClient(int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        OfficeClient::query()->findOrFail($id)->delete();

        return response()->json(['message' => 'Client deleted.']);
    }
}
