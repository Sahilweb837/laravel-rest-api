<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CrmLead;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeLeave;
use App\Models\EmployeeProfile;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTask;
use App\Models\OfficeExpense;
use App\Models\Setting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\OfficeSchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SuperAdminController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function overview(): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $roleCounts = User::query()
            ->selectRaw('role, COUNT(*) as total, SUM(CASE WHEN status = "active" THEN 1 ELSE 0 END) as active_count')
            ->groupBy('role')
            ->get()
            ->keyBy('role');

        $activeTokens = Schema::hasTable('personal_access_tokens')
            ? DB::table('personal_access_tokens')->count()
            : 0;

        $crmLeadsCount = Schema::hasTable('crm_leads') ? CrmLead::query()->count() : 0;
        $coursesCount = Course::query()->count();
        $openTasks = EmployeeTask::query()->whereIn('status', ['pending', 'in_progress', 'review'])->count();
        $pendingLeaves = EmployeeLeave::query()->where('status', 'pending')->count();
        $unpaidSalaries = (float) EmployeeSalary::query()->where('status', '!=', 'paid')->sum('net_salary');
        $monthlyExpenses = (float) OfficeExpense::query()
            ->whereBetween('expense_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->sum('amount');

        try {
            DB::connection()->getPdo();
            $dbConnected = true;
        } catch (\Throwable) {
            $dbConnected = false;
        }

        $recentAuditLogs = AuditLog::query()
            ->with('user:id,name,email,role')
            ->latest('created_at')
            ->limit(15)
            ->get();

        return response()->json([
            'data' => [
                'roles' => [
                    'super_admin' => (int) ($roleCounts->get('super_admin')->total ?? 0),
                    'admin' => (int) ($roleCounts->get('admin')->total ?? 0),
                    'instructor' => (int) ($roleCounts->get('instructor')->total ?? 0),
                    'employee' => (int) ($roleCounts->get('employee')->total ?? 0),
                    'student' => (int) ($roleCounts->get('student')->total ?? 0),
                ],
                'active_sessions' => $activeTokens,
                'courses_count' => $coursesCount,
                'crm_leads_count' => $crmLeadsCount,
                'open_tasks' => $openTasks,
                'pending_leaves' => $pendingLeaves,
                'unpaid_salaries' => $unpaidSalaries,
                'monthly_expenses' => $monthlyExpenses,
                'system' => [
                    'db_connected' => $dbConnected,
                    'php_version' => PHP_VERSION,
                    'laravel_version' => app()->version(),
                    'app_env' => config('app.env'),
                    'app_url' => config('app.url'),
                ],
                'recent_audits' => $recentAuditLogs,
            ],
        ]);
    }

    public function staffIndex(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $roleFilter = $request->string('role')->toString();
        $statusFilter = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());
        $today = now()->toDateString();

        $staffRoles = [
            User::ROLE_SUPER_ADMIN,
            User::ROLE_ADMIN,
            User::ROLE_INSTRUCTOR,
            User::ROLE_EMPLOYEE,
        ];

        $users = User::query()
            ->whereIn('role', $staffRoles)
            ->when($roleFilter !== '' && in_array($roleFilter, $staffRoles, true), fn ($q) => $q->where('role', $roleFilter))
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('headline', 'like', "%{$search}%"));
            })
            ->with([
                'employeeProfile',
                'employeeAttendances' => fn ($q) => $q->where('attendance_date', $today),
            ])
            ->withCount([
                'instructedCourses',
                'employeeTasks as open_tasks_count' => fn ($q) => $q->whereIn('status', ['pending', 'in_progress', 'review']),
                'employeeLeaves as pending_leaves_count' => fn ($q) => $q->where('status', 'pending'),
            ])
            ->orderByRaw("FIELD(role, 'super_admin', 'admin', 'instructor', 'employee')")
            ->latest()
            ->get();

        $tokenCounts = Schema::hasTable('personal_access_tokens')
            ? DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->selectRaw('tokenable_id, COUNT(*) as cnt')
                ->groupBy('tokenable_id')
                ->pluck('cnt', 'tokenable_id')
            : collect();

        $payload = $users->map(function (User $u) use ($tokenCounts) {
            $arr = $u->toArray();
            $arr['active_sessions'] = (int) ($tokenCounts->get($u->id) ?? 0);

            return $arr;
        });

        return response()->json(['data' => $payload]);
    }

    public function storeStaff(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $staffRoles = [
            User::ROLE_SUPER_ADMIN,
            User::ROLE_ADMIN,
            User::ROLE_INSTRUCTOR,
            User::ROLE_EMPLOYEE,
        ];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', Rule::unique('users', 'email')->whereNull('deleted_at')],
            'password' => ['nullable', 'string', 'min:3', 'max:100'],
            'role' => ['required', Rule::in($staffRoles)],
            'phone' => ['nullable', 'string', 'max:32'],
            'headline' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
            'department' => ['nullable', 'string', 'max:80'],
            'designation' => ['nullable', 'string', 'max:100'],
            'monthly_salary' => ['nullable', 'numeric', 'min:0'],
            'monthly_leave_quota' => ['nullable', 'integer', 'min:0', 'max:31'],
        ]);

        $created = DB::transaction(function () use ($validated) {
            $headline = $validated['headline'] ?? null;
            if (! $headline && (! empty($validated['designation']) || ! empty($validated['department']))) {
                $headline = trim(($validated['designation'] ?? '').' · '.($validated['department'] ?? ''), ' ·');
            }

            $email = strtolower(trim($validated['email']));
            $trashed = User::withTrashed()->where('email', $email)->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->update([
                    'name' => $validated['name'],
                    'password' => Hash::make(! empty($validated['password']) ? $validated['password'] : Str::random(24)),
                    'role' => $validated['role'],
                    'phone' => $validated['phone'] ?? null,
                    'headline' => $headline,
                    'status' => $validated['status'] ?? 'active',
                    'email_verified_at' => now(),
                ]);
                $user = $trashed;
            } else {
                $user = User::query()->create([
                    'name' => $validated['name'],
                    'email' => $email,
                    'password' => Hash::make(! empty($validated['password']) ? $validated['password'] : Str::random(24)),
                    'role' => $validated['role'],
                    'phone' => $validated['phone'] ?? null,
                    'headline' => $headline,
                    'status' => $validated['status'] ?? 'active',
                    'email_verified_at' => now(),
                ]);
            }

            if (in_array($validated['role'], [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR], true)) {
                $prefix = $validated['role'] === User::ROLE_INSTRUCTOR ? 'NC-FAC-' : 'NC-EMP-';
                EmployeeProfile::query()->create([
                    'user_id' => $user->id,
                    'employee_code' => $prefix.str_pad((string) $user->id, 3, '0', STR_PAD_LEFT),
                    'department' => $validated['department'] ?? ($validated['role'] === User::ROLE_INSTRUCTOR ? 'Academics & Training' : 'Operations'),
                    'designation' => $validated['designation'] ?? ($validated['role'] === User::ROLE_INSTRUCTOR ? 'Faculty Instructor' : 'Executive'),
                    'monthly_salary' => $validated['monthly_salary'] ?? 25000,
                    'monthly_leave_quota' => $validated['monthly_leave_quota'] ?? 2,
                    'joining_date' => now()->toDateString(),
                ]);
            }

            return $user->load('employeeProfile');
        });

        AuditLogger::log(
            'superadmin.staff_created',
            "Super Admin created {$created->role} login ({$created->email})",
            $created,
            null,
            ['role' => $created->role, 'email' => $created->email],
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => ucfirst(str_replace('_', ' ', $created->role)).' account created successfully.',
            'data' => $created,
        ], 201);
    }

    public function updateStaff(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $user = User::query()->findOrFail($id);

        $staffRoles = [
            User::ROLE_SUPER_ADMIN,
            User::ROLE_ADMIN,
            User::ROLE_INSTRUCTOR,
            User::ROLE_EMPLOYEE,
        ];

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:3', 'max:100'],
            'role' => ['sometimes', Rule::in($staffRoles)],
            'phone' => ['nullable', 'string', 'max:32'],
            'headline' => ['nullable', 'string', 'max:160'],
            'status' => ['sometimes', Rule::in(['active', 'suspended'])],
            'department' => ['nullable', 'string', 'max:80'],
            'designation' => ['nullable', 'string', 'max:100'],
            'monthly_salary' => ['nullable', 'numeric', 'min:0'],
            'monthly_leave_quota' => ['nullable', 'integer', 'min:0', 'max:31'],
        ]);

        if ((int) $user->id === (int) $request->user()->id) {
            if (isset($validated['role']) && $validated['role'] !== User::ROLE_SUPER_ADMIN) {
                return response()->json(['message' => 'You cannot downgrade your own Super Admin role.'], 422);
            }
            if (isset($validated['status']) && $validated['status'] !== 'active') {
                return response()->json(['message' => 'You cannot suspend your own account.'], 422);
            }
        }

        $old = $user->only(['name', 'email', 'role', 'status']);

        DB::transaction(function () use ($user, $validated) {
            $payload = array_filter([
                'name' => $validated['name'] ?? null,
                'email' => isset($validated['email']) ? strtolower(trim($validated['email'])) : null,
                'role' => $validated['role'] ?? null,
                'phone' => array_key_exists('phone', $validated) ? $validated['phone'] : $user->phone,
                'headline' => array_key_exists('headline', $validated) ? $validated['headline'] : $user->headline,
                'status' => $validated['status'] ?? $user->status,
            ], fn ($v) => $v !== null);

            if (! empty($validated['password'])) {
                $payload['password'] = Hash::make($validated['password']);
            }

            $user->update($payload);

            $effectiveRole = $user->role;
            if (in_array($effectiveRole, [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR], true)) {
                $existingProfile = EmployeeProfile::query()->where('user_id', $user->id)->first();
                $prefix = $effectiveRole === User::ROLE_INSTRUCTOR ? 'NC-FAC-' : 'NC-EMP-';
                EmployeeProfile::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'employee_code' => $existingProfile?->employee_code ?? ($prefix.str_pad((string) $user->id, 3, '0', STR_PAD_LEFT)),
                        'department' => $validated['department'] ?? $existingProfile?->department ?? ($effectiveRole === User::ROLE_INSTRUCTOR ? 'Academics & Training' : 'Operations'),
                        'designation' => $validated['designation'] ?? $existingProfile?->designation ?? ($effectiveRole === User::ROLE_INSTRUCTOR ? 'Faculty Instructor' : 'Executive'),
                        'monthly_salary' => $validated['monthly_salary'] ?? $existingProfile?->monthly_salary ?? 25000,
                        'monthly_leave_quota' => $validated['monthly_leave_quota'] ?? $existingProfile?->monthly_leave_quota ?? 2,
                        'joining_date' => $existingProfile?->joining_date ?? now()->toDateString(),
                    ]
                );
            }
        });

        if (($validated['status'] ?? null) === 'suspended') {
            $user->tokens()->delete();
        }

        AuditLogger::log(
            'superadmin.staff_updated',
            "Super Admin updated {$user->email}",
            $user,
            $old,
            $user->fresh()->only(['name', 'email', 'role', 'status']),
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => 'Staff account updated successfully.',
            'data' => $user->fresh('employeeProfile'),
        ]);
    }

    public function resetPassword(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:3', 'max:100'],
            'revoke_sessions' => ['nullable', 'boolean'],
        ]);

        $user->update(['password' => Hash::make($validated['password'])]);

        if ($request->boolean('revoke_sessions', true) && (int) $user->id !== (int) $request->user()->id) {
            $user->tokens()->delete();
        }

        AuditLogger::log(
            'superadmin.password_reset',
            "Super Admin reset password for {$user->email}",
            $user,
            null,
            null,
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => "Password updated for {$user->name}.",
        ]);
    }

    public function toggleStatus(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if ((int) $user->id === (int) $request->user()->id) {
            return response()->json(['message' => 'You cannot suspend your own Super Admin account.'], 422);
        }

        $nextStatus = $user->status === 'active' ? 'suspended' : 'active';
        $user->update(['status' => $nextStatus]);

        if ($nextStatus === 'suspended') {
            $user->tokens()->delete();
        }

        AuditLogger::log(
            'superadmin.status_toggled',
            "Set {$user->email} status to {$nextStatus}",
            $user,
            null,
            ['status' => $nextStatus],
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => "{$user->name} is now {$nextStatus}.",
            'data' => $user->fresh(),
        ]);
    }

    public function revokeSessions(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if ((int) $user->id === (int) $request->user()->id) {
            return response()->json(['message' => 'Cannot force-logout your current active Super Admin session.'], 422);
        }

        $deleted = $user->tokens()->delete();

        AuditLogger::log(
            'superadmin.sessions_revoked',
            "Revoked {$deleted} session token(s) for {$user->email}",
            $user,
            null,
            null,
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => "Signed out {$user->name} across {$deleted} active session(s).",
        ]);
    }

    public function destroyStaff(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if ((int) $user->id === (int) $request->user()->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }

        if ($user->role === User::ROLE_SUPER_ADMIN) {
            $otherSuperAdmins = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('id', '!=', $user->id)
                ->count();
            if ($otherSuperAdmins === 0) {
                return response()->json(['message' => 'Cannot delete the last remaining Super Admin account.'], 422);
            }
        }

        $user->tokens()->delete();
        $user->delete();

        AuditLogger::log(
            'superadmin.staff_deleted',
            "Archived staff account {$user->email}",
            $user,
            null,
            null,
            $request->user()->id,
            $request
        );

        return response()->json(['message' => "Account {$user->name} archived."]);
    }

    public function broadcastStaffNotice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_role' => ['required', Rule::in(['all_staff', 'employee', 'instructor', 'admin'])],
            'title' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $roles = $validated['target_role'] === 'all_staff'
            ? [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR, User::ROLE_ADMIN]
            : [$validated['target_role']];

        $ids = User::query()
            ->whereIn('role', $roles)
            ->where('status', 'active')
            ->pluck('id');

        $this->notifications->sendToUsers(
            $ids,
            $validated['title'],
            $validated['message'],
            'superadmin_notice',
            '/employee',
            ['from_superadmin' => true],
            $request->user()->id
        );

        AuditLogger::log(
            'superadmin.notice_broadcast',
            "Sent notice '{$validated['title']}' to {$ids->count()} staff members",
            null,
            null,
            $validated,
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => "Notice delivered to {$ids->count()} staff/faculty member(s).",
            'recipients_count' => $ids->count(),
        ]);
    }

    public function firebaseConfigIndex(): JsonResponse
    {
        $keys = [
            'firebase_enabled',
            'firebase_api_key',
            'firebase_auth_domain',
            'firebase_project_id',
            'firebase_app_id',
        ];

        $values = Setting::query()->whereIn('key', $keys)->pluck('value', 'key');

        return response()->json([
            'data' => [
                'firebase_enabled' => ($values->get('firebase_enabled') ?? 'true') === 'true',
                'firebase_api_key' => (string) ($values->get('firebase_api_key') ?? env('FIREBASE_API_KEY', 'AIzaSyCKRyx46EBZHOBUDJwzCvxUUBQFbOUU2fs')),
                'firebase_auth_domain' => (string) ($values->get('firebase_auth_domain') ?? 'test-754aa.firebaseapp.com'),
                'firebase_project_id' => (string) ($values->get('firebase_project_id') ?? env('FIREBASE_PROJECT_ID', 'test-754aa')),
                'firebase_app_id' => (string) ($values->get('firebase_app_id') ?? '1:779465646220:web:5c07c0dbb3a8cf1fcd5ba9'),
            ],
        ]);
    }

    public function saveFirebaseConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'firebase_enabled' => ['required', 'boolean'],
            'firebase_api_key' => ['nullable', 'string', 'max:255'],
            'firebase_auth_domain' => ['nullable', 'string', 'max:255'],
            'firebase_project_id' => ['nullable', 'string', 'max:255'],
            'firebase_app_id' => ['nullable', 'string', 'max:255'],
        ]);

        $items = [
            'firebase_enabled' => $validated['firebase_enabled'] ? 'true' : 'false',
            'firebase_api_key' => trim((string) ($validated['firebase_api_key'] ?? '')),
            'firebase_auth_domain' => trim((string) ($validated['firebase_auth_domain'] ?? '')),
            'firebase_project_id' => trim((string) ($validated['firebase_project_id'] ?? '')),
            'firebase_app_id' => trim((string) ($validated['firebase_app_id'] ?? '')),
        ];

        foreach ($items as $key => $val) {
            Setting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $val,
                    'group' => 'firebase',
                    'type' => $key === 'firebase_enabled' ? 'boolean' : 'string',
                    'is_public' => true,
                ]
            );
        }

        AuditLogger::log('superadmin.firebase_updated', 'Updated Firebase Web & Whitelist Auth config', null, null, ['enabled' => $validated['firebase_enabled'], 'project_id' => $items['firebase_project_id']], $request->user()->id, $request);

        return response()->json(['message' => 'Firebase Email Authentication settings saved.', 'data' => $items]);
    }
}
