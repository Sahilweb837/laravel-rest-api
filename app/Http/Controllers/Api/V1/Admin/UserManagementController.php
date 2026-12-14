<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    public function index(Request $request, ?string $forcedRole = null): JsonResponse
    {
        $role = $forcedRole ?? $request->string('role')->toString();

        $query = User::query()
            ->when($role !== '', fn ($q) => $q->where('role', $role))
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = $request->string('search')->toString();
                $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%"));
            })
            ->withCount(['enrollments', 'instructedCourses', 'certificates', 'payments'])
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request, ?string $forcedRole = null): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => [$forcedRole ? 'nullable' : 'required', Rule::in(User::ROLES)],
            'phone' => ['nullable', 'string', 'max:32'],
            'headline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'status' => ['nullable', Rule::in(['active', 'suspended', 'pending'])],
        ]);

        $targetRole = $forcedRole ?? $validated['role'];
        if ($targetRole === User::ROLE_SUPER_ADMIN && $request->user()->role !== User::ROLE_SUPER_ADMIN) {
            return response()->json(['message' => 'Only Super Admin can create Super Admin accounts.'], 403);
        }

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $targetRole,
            'phone' => $validated['phone'] ?? null,
            'headline' => $validated['headline'] ?? null,
            'bio' => $validated['bio'] ?? null,
            'status' => $validated['status'] ?? 'active',
            'email_verified_at' => now(),
        ]);

        AuditLogger::log('user.created', "Created {$targetRole} user {$user->email}", $user, null, $user->toArray(), $request->user()->id, $request);

        return response()->json(['message' => 'User created successfully.', 'data' => $user], 201);
    }

    public function show(int $id): JsonResponse
    {
        $user = User::query()
            ->with([
                'enrollments.course:id,title,slug',
                'enrollments.batch:id,name,code',
                'instructedCourses:id,instructor_id,title,status,price',
                'certificates.course:id,title',
                'payments' => fn ($q) => $q->latest()->limit(10),
            ])
            ->withCount(['enrollments', 'attendances', 'examAttempts', 'certificates'])
            ->findOrFail($id);

        return response()->json(['data' => $user]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if ($user->role === User::ROLE_SUPER_ADMIN && $request->user()->role !== User::ROLE_SUPER_ADMIN) {
            return response()->json(['message' => 'Only Super Admin can modify a Super Admin account.'], 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['sometimes', Rule::in(User::ROLES)],
            'phone' => ['nullable', 'string', 'max:32'],
            'headline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::in(['active', 'suspended', 'pending'])],
        ]);

        $old = $user->only(['name', 'email', 'role', 'status']);
        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);
        AuditLogger::log('user.updated', "Updated user {$user->email}", $user, $old, $user->fresh()->only(['name', 'email', 'role', 'status']), $request->user()->id, $request);

        return response()->json(['message' => 'User updated successfully.', 'data' => $user->fresh()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if ((int) $user->id === (int) $request->user()->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }

        if ($user->role === User::ROLE_SUPER_ADMIN && $request->user()->role !== User::ROLE_SUPER_ADMIN) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $user->delete();
        AuditLogger::log('user.deleted', "Archived user {$user->email}", $user, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'User archived successfully.']);
    }
}
