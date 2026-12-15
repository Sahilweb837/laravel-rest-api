<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\Setting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OfficeSchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EmployeeAccessController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();

        $users = User::query()
            ->whereIn('role', [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"));
            })
            ->with('employeeProfile')
            ->latest()
            ->get();

        $tokenCounts = Schema::hasTable('personal_access_tokens')
            ? DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->selectRaw('tokenable_id, COUNT(*) as cnt')
                ->groupBy('tokenable_id')
                ->pluck('cnt', 'tokenable_id')
            : collect();

        $list = $users->map(function (User $u) use ($tokenCounts) {
            $arr = $u->toArray();
            $arr['active_sessions'] = (int) ($tokenCounts->get($u->id) ?? 0);

            return $arr;
        });

        $fbKeys = [
            'firebase_enabled',
            'firebase_api_key',
            'firebase_auth_domain',
            'firebase_project_id',
            'firebase_app_id',
        ];
        $fbValues = Setting::query()->whereIn('key', $fbKeys)->pluck('value', 'key');

        return response()->json([
            'data' => [
                'employees' => $list,
                'summary' => [
                    'total' => $users->count(),
                    'active' => $users->where('status', 'active')->count(),
                    'inactive' => $users->where('status', '!=', 'active')->count(),
                ],
                'firebase' => [
                    'firebase_enabled' => ($fbValues->get('firebase_enabled') ?? 'true') === 'true',
                    'firebase_api_key' => (string) ($fbValues->get('firebase_api_key') ?? env('FIREBASE_API_KEY', 'AIzaSyCKRyx46EBZHOBUDJwzCvxUUBQFbOUU2fs')),
                    'firebase_auth_domain' => (string) ($fbValues->get('firebase_auth_domain') ?? 'test-754aa.firebaseapp.com'),
                    'firebase_project_id' => (string) ($fbValues->get('firebase_project_id') ?? env('FIREBASE_PROJECT_ID', 'test-754aa')),
                    'firebase_app_id' => (string) ($fbValues->get('firebase_app_id') ?? '1:779465646220:web:5c07c0dbb3a8cf1fcd5ba9'),
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', Rule::unique('users', 'email')->whereNull('deleted_at')],
            'password' => ['nullable', 'string', 'min:3', 'max:100'],
            'role' => ['nullable', Rule::in([User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR])],
            'phone' => ['nullable', 'string', 'max:32'],
            'department' => ['nullable', 'string', 'max:80'],
            'designation' => ['nullable', 'string', 'max:100'],
            'monthly_salary' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
        ]);

        $role = $validated['role'] ?? User::ROLE_EMPLOYEE;
        $status = $validated['status'] ?? 'active';

        $created = DB::transaction(function () use ($validated, $role, $status) {
            $email = strtolower(trim($validated['email']));
            $trashed = User::withTrashed()->where('email', $email)->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->update([
                    'name' => trim($validated['name']),
                    'password' => Hash::make(! empty($validated['password']) ? $validated['password'] : Str::random(24)),
                    'role' => $role,
                    'phone' => $validated['phone'] ?? null,
                    'headline' => trim(($validated['designation'] ?? 'Staff').' · '.($validated['department'] ?? 'Operations')),
                    'status' => $status,
                    'email_verified_at' => now(),
                ]);
                $user = $trashed;
            } else {
                $user = User::query()->create([
                    'name' => trim($validated['name']),
                    'email' => $email,
                    'password' => Hash::make(! empty($validated['password']) ? $validated['password'] : Str::random(24)),
                    'role' => $role,
                    'phone' => $validated['phone'] ?? null,
                    'headline' => trim(($validated['designation'] ?? 'Staff').' · '.($validated['department'] ?? 'Operations')),
                    'status' => $status,
                    'email_verified_at' => now(),
                ]);
            }

            $prefix = $role === User::ROLE_INSTRUCTOR ? 'NC-FAC-' : 'NC-EMP-';
            EmployeeProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'employee_code' => $prefix.str_pad((string) $user->id, 3, '0', STR_PAD_LEFT),
                    'department' => $validated['department'] ?? 'Operations',
                    'designation' => $validated['designation'] ?? ($role === User::ROLE_INSTRUCTOR ? 'Faculty Instructor' : 'Employee'),
                    'monthly_salary' => $validated['monthly_salary'] ?? 25000,
                    'monthly_leave_quota' => 2,
                    'joining_date' => now()->toDateString(),
                ]
            );

            return $user->load('employeeProfile');
        });

        AuditLogger::log(
            'admin.employee_email_configured',
            "Configured employee email {$created->email} (status: {$status})",
            $created,
            null,
            null,
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => $status === 'active'
                ? "Email '{$created->email}' configured & activated for Employee Login."
                : "Email '{$created->email}' saved as inactive.",
            'data' => $created,
        ], 201);
    }

    public function bulkAuthorize(Request $request): JsonResponse
    {
        OfficeSchemaService::ensureTables();

        $validated = $request->validate([
            'emails' => ['required', 'string', 'max:5000'],
            'role' => ['nullable', Rule::in([User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR])],
            'department' => ['nullable', 'string', 'max:80'],
            'default_password' => ['nullable', 'string', 'min:3', 'max:100'],
            'activate' => ['nullable', 'boolean'],
        ]);

        $tokens = preg_split('/[\r\n,;]+/', $validated['emails']) ?: [];
        $role = $validated['role'] ?? User::ROLE_EMPLOYEE;
        $status = ($validated['activate'] ?? true) ? 'active' : 'suspended';
        $added = 0;
        $activated = 0;

        foreach ($tokens as $raw) {
            $email = strtolower(trim($raw));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            $existing = User::withTrashed()->where('email', $email)->first();
            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                    $existing->update([
                        'role' => in_array($existing->role, [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR], true) ? $existing->role : $role,
                        'status' => $status,
                        'email_verified_at' => now(),
                    ]);
                    $added++;
                } elseif (in_array($existing->role, [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR], true) && $existing->status !== $status) {
                    $existing->update(['status' => $status]);
                    $activated++;
                }

                continue;
            }

            $namePart = ucwords(str_replace(['.', '_', '-'], ' ', explode('@', $email)[0]));
            $user = User::query()->create([
                'name' => $namePart ?: 'Netcoder Staff',
                'email' => $email,
                'password' => Hash::make(! empty($validated['default_password']) ? $validated['default_password'] : Str::random(24)),
                'role' => $role,
                'headline' => 'Netcoder Team',
                'status' => $status,
                'email_verified_at' => now(),
            ]);

            $prefix = $role === User::ROLE_INSTRUCTOR ? 'NC-FAC-' : 'NC-EMP-';
            EmployeeProfile::query()->create([
                'user_id' => $user->id,
                'employee_code' => $prefix.str_pad((string) $user->id, 3, '0', STR_PAD_LEFT),
                'department' => $validated['department'] ?? 'Operations',
                'designation' => $role === User::ROLE_INSTRUCTOR ? 'Faculty Instructor' : 'Employee',
                'monthly_salary' => 25000,
                'monthly_leave_quota' => 2,
                'joining_date' => now()->toDateString(),
            ]);

            $added++;
        }

        AuditLogger::log(
            'admin.employee_emails_bulk',
            "Bulk configured {$added} new email(s) and updated {$activated} existing account(s)",
            null,
            null,
            null,
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => "Authorized {$added} new email(s) and updated {$activated} existing account(s).",
            'added' => $added,
            'updated' => $activated,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        OfficeSchemaService::ensureTables();
        $user = User::query()->whereIn('role', [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR])->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:3', 'max:100'],
            'role' => ['sometimes', Rule::in([User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR])],
            'department' => ['nullable', 'string', 'max:80'],
            'designation' => ['nullable', 'string', 'max:100'],
            'monthly_salary' => ['nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', Rule::in(['active', 'suspended'])],
        ]);

        $payload = array_filter([
            'name' => $validated['name'] ?? null,
            'email' => isset($validated['email']) ? strtolower(trim($validated['email'])) : null,
            'role' => $validated['role'] ?? null,
            'status' => $validated['status'] ?? null,
        ], fn ($v) => $v !== null);

        if (! empty($validated['password'])) {
            $payload['password'] = Hash::make($validated['password']);
        }

        $user->update($payload);

        if (($validated['status'] ?? null) === 'suspended') {
            $user->tokens()->delete();
        }

        $profile = $user->employeeProfile;
        EmployeeProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'employee_code' => $profile?->employee_code ?? (($user->role === User::ROLE_INSTRUCTOR ? 'NC-FAC-' : 'NC-EMP-').str_pad((string) $user->id, 3, '0', STR_PAD_LEFT)),
                'department' => $validated['department'] ?? $profile?->department ?? 'Operations',
                'designation' => $validated['designation'] ?? $profile?->designation ?? 'Employee',
                'monthly_salary' => $validated['monthly_salary'] ?? $profile?->monthly_salary ?? 25000,
                'monthly_leave_quota' => $profile?->monthly_leave_quota ?? 2,
            ]
        );

        return response()->json([
            'message' => "Updated {$user->email}.",
            'data' => $user->fresh('employeeProfile'),
        ]);
    }

    public function toggleStatus(Request $request, int $id): JsonResponse
    {
        $user = User::query()->whereIn('role', [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR])->findOrFail($id);
        $next = $user->status === 'active' ? 'suspended' : 'active';
        $user->update(['status' => $next]);

        if ($next === 'suspended') {
            $user->tokens()->delete();
        }

        AuditLogger::log(
            'admin.employee_email_toggled',
            "Set employee email {$user->email} to {$next}",
            $user,
            null,
            ['status' => $next],
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => $next === 'active'
                ? "Activated '{$user->email}' — employee can now log in."
                : "Deactivated '{$user->email}' — login blocked & sessions cleared.",
            'data' => $user->fresh(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = User::query()->whereIn('role', [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR])->findOrFail($id);
        $email = $user->email;

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->update(['status' => 'suspended']);
            $user->delete();
        });

        AuditLogger::log('admin.employee_email_removed', "Removed employee access for {$email}", $user, null, null, $request->user()->id, $request);

        return response()->json(['message' => "Removed login access for {$email}."]);
    }

    public function saveFirebase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'firebase_enabled' => ['required', 'boolean'],
            'firebase_api_key' => ['nullable', 'string', 'max:255'],
            'firebase_auth_domain' => ['nullable', 'string', 'max:255'],
            'firebase_project_id' => ['nullable', 'string', 'max:255'],
            'firebase_app_id' => ['nullable', 'string', 'max:255'],
        ]);

        $pairs = [
            'firebase_enabled' => $validated['firebase_enabled'] ? 'true' : 'false',
            'firebase_api_key' => trim((string) ($validated['firebase_api_key'] ?? '')),
            'firebase_auth_domain' => trim((string) ($validated['firebase_auth_domain'] ?? '')),
            'firebase_project_id' => trim((string) ($validated['firebase_project_id'] ?? '')),
            'firebase_app_id' => trim((string) ($validated['firebase_app_id'] ?? '')),
        ];

        foreach ($pairs as $k => $v) {
            Setting::query()->updateOrCreate(
                ['key' => $k],
                ['value' => $v, 'group' => 'firebase', 'type' => $k === 'firebase_enabled' ? 'boolean' : 'string', 'is_public' => true]
            );
        }

        AuditLogger::log('admin.firebase_updated', 'Admin updated Firebase Web config', null, null, ['enabled' => $validated['firebase_enabled']], $request->user()->id, $request);

        return response()->json(['message' => 'Firebase Email Authentication settings saved.', 'data' => $pairs]);
    }
}
