<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\EmployeeProfile;
use App\Models\Message;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StudentAdmission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FirebaseTokenVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $allowReg = Setting::query()->where('key', 'allow_student_registration')->value('value');
        if ($allowReg === 'false') {
            return response()->json(['message' => 'Public student registration is currently disabled.'], 403);
        }

        $user = User::query()->create([
            'name' => $request->string('name'),
            'email' => $request->string('email'),
            'password' => Hash::make($request->string('password')),
            'role' => User::ROLE_STUDENT,
            'phone' => $request->input('phone'),
            'headline' => $request->input('headline'),
            'status' => 'active',
            'last_active_at' => now(),
        ]);

        $token = $user->createToken('web-client')->plainTextToken;
        AuditLogger::log('auth.registered', "New student registered: {$user->email}", $user, null, null, $user->id, $request);

        return response()->json([
            'message' => 'Account registered successfully.',
            'token' => $token,
            'user' => $this->formatUserPayload($user),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $rawIdentifier = trim($request->string('email')->toString());
        $identifier = strtolower($rawIdentifier);
        $upperCode = strtoupper($rawIdentifier);

        $user = null;
        if (str_contains($identifier, '@')) {
            $user = User::query()->where('email', $identifier)->first();
        } else {
            // 1. Check Employee Code (e.g. NC-EMP-001, NC-FAC-001)
            if (\Illuminate\Support\Facades\Schema::hasTable('employee_profiles')) {
                $empUserId = EmployeeProfile::query()->where('employee_code', $upperCode)->value('user_id');
                if ($empUserId) {
                    $user = User::query()->find($empUserId);
                }
            }

            // 2. Check Student UID / Roll Number (e.g. NC-STU-0001)
            if (! $user && \Illuminate\Support\Facades\Schema::hasTable('student_admissions')) {
                $stuUserId = StudentAdmission::query()->where('roll_number', $upperCode)->value('user_id');
                if ($stuUserId) {
                    $user = User::query()->find($stuUserId);
                }
            }

            // 3. Fallback to short username matches
            if (! $user) {
                $user = User::query()
                    ->whereIn('email', [
                        $identifier,
                        "{$identifier}@netcoder.in",
                        "{$identifier}@focotech.local",
                        "{$identifier}@focotech.io",
                    ])
                    ->first();
            }
        }

        if (! $user) {
            return response()->json([
                'message' => 'Incorrect email or password.',
            ], 401);
        }

        if (! Hash::check($request->string('password'), $user->password)) {
            return response()->json([
                'message' => 'Incorrect password.',
                'errors' => [
                    'password' => ['Incorrect password.'],
                ],
            ], 401);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'message' => 'Your account is '.$user->status.'. Please contact support.',
            ], 403);
        }

        $user->update(['last_active_at' => now()]);
        $tokenName = $request->input('device_name', 'focotech-client');
        $token = $user->createToken($tokenName)->plainTextToken;

        AuditLogger::log('auth.login', "User logged in ({$user->role})", $user, null, null, $user->id, $request);

        return response()->json([
            'message' => 'Authenticated successfully.',
            'token' => $token,
            'user' => $this->formatUserPayload($user),
        ]);
    }

    public function checkEmployeeEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:180'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::query()
            ->where('email', $email)
            ->whereIn('role', [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR])
            ->first();

        if (! $user) {
            return response()->json([
                'message' => "Access denied: '{$email}' is not configured in Netcoder Admin Panel. Only active emails configured by Admin can sign in.",
            ], 403);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'message' => "Access denied: '{$email}' is currently {$user->status}. Ask Admin to activate your email.",
            ], 403);
        }

        return response()->json([
            'authorized' => true,
            'name' => $user->name,
        ]);
    }

    public function firebaseLogin(Request $request, FirebaseTokenVerifier $verifier): JsonResponse
    {
        $validated = $request->validate([
            'id_token' => ['required', 'string', 'max:5000'],
            'expected_email' => ['nullable', 'email', 'max:180'],
            'portal' => ['nullable', 'string', 'max:32'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $claims = $verifier->verify($validated['id_token']);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Firebase authentication failed: '.$e->getMessage(),
            ], 401);
        }

        $email = strtolower(trim($claims['email']));
        if (! empty($validated['expected_email']) && strtolower(trim($validated['expected_email'])) !== $email) {
            return response()->json([
                'message' => "Signed-in Google email ({$email}) does not match entered email ({$validated['expected_email']}).",
            ], 403);
        }

        $user = User::query()->where('email', $email)->first();

        // Strict Admin-configured Email Whitelist Enforcement
        if (! $user) {
            return response()->json([
                'message' => "Access denied: '{$email}' is not configured in the Netcoder Admin Dashboard. Only admin-authorized emails can log in.",
            ], 403);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'message' => "Access denied: Account '{$email}' is currently {$user->status}. Contact Admin.",
            ], 403);
        }

        if (($validated['portal'] ?? 'employee') === 'employee' && ! in_array($user->role, [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR], true)) {
            return response()->json([
                'message' => 'This email belongs to an Admin account and cannot enter the Employee Dashboard here. Admins sign in at /admin.',
            ], 403);
        }

        $user->update(['last_active_at' => now()]);
        $tokenName = $validated['device_name'] ?? 'netcoder-firebase';
        $token = $user->createToken($tokenName)->plainTextToken;

        AuditLogger::log('auth.firebase_login', "Firebase login via whitelisted email ({$user->email})", $user, null, null, $user->id, $request);

        return response()->json([
            'message' => 'Authenticated via authorized email.',
            'token' => $token,
            'user' => $this->formatUserPayload($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user?->currentAccessToken()?->delete();

        if ($user) {
            AuditLogger::log('auth.logout', 'User logged out', $user, null, null, $user->id, $request);
        }

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->formatUserPayload($request->user()),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'headline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'avatar_url' => ['nullable', 'string', 'max:255'],
        ]);

        $user->update($validated);
        AuditLogger::log('auth.profile_updated', 'Updated own profile', $user, null, $validated, $user->id, $request);

        return response()->json([
            'message' => 'Profile updated.',
            'user' => $this->formatUserPayload($user->fresh()),
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $request->user();
        if (! Hash::check($request->string('current_password'), $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $user->update(['password' => Hash::make($request->string('password'))]);
        AuditLogger::log('auth.password_changed', 'Changed account password', $user, null, null, $user->id, $request);

        return response()->json(['message' => 'Password updated successfully.']);
    }

    protected function formatUserPayload(User $user): array
    {
        $role = Role::query()->with('permissions')->where('slug', $user->role)->first();
        $permissions = $role ? $role->permissions->pluck('slug')->values()->all() : [];
        $employeeCode = \Illuminate\Support\Facades\Schema::hasTable('employee_profiles')
            ? EmployeeProfile::query()->where('user_id', $user->id)->value('employee_code')
            : null;
        $rollNumber = \Illuminate\Support\Facades\Schema::hasTable('student_admissions')
            ? StudentAdmission::query()->where('user_id', $user->id)->value('roll_number')
            : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'employee_code' => $employeeCode,
            'roll_number' => $rollNumber,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'headline' => $user->headline,
            'bio' => $user->bio,
            'status' => $user->status,
            'streak_days' => $user->streak_days,
            'points' => $user->points,
            'goals_in_month' => $user->goals_in_month,
            'last_active_at' => $user->last_active_at,
            'permissions' => $permissions,
            'unread_notifications_count' => $user->appNotifications()->whereNull('read_at')->count(),
            'unread_messages_count' => Message::query()->where('recipient_id', $user->id)->whereNull('read_at')->count(),
        ];
    }
}
