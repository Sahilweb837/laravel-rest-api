<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SupportTicket;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperationsController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function notificationsIndex(Request $request): JsonResponse
    {
        $items = AppNotification::query()
            ->with(['user:id,name,email,role', 'creator:id,name'])
            ->latest()
            ->paginate($request->integer('per_page', 20));

        return response()->json($items);
    }

    public function broadcastNotification(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_role' => ['required', Rule::in(['all', 'student', 'instructor', 'employee', 'admin', 'super_admin'])],
            'title' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:1000'],
            'type' => ['nullable', 'string', 'max:64'],
            'action_url' => ['nullable', 'string', 'max:255'],
        ]);

        $count = $this->notifications->broadcastByRole(
            $validated['target_role'],
            $validated['title'],
            $validated['message'],
            $validated['type'] ?? 'announcement',
            $validated['action_url'] ?? null,
            $request->user()->id,
        );

        AuditLogger::log('notification.broadcast', "Broadcast '{$validated['title']}' to {$validated['target_role']} ({$count} users)", null, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => "Notification sent to {$count} recipients.", 'recipients_count' => $count], 201);
    }

    public function announcementsIndex(Request $request): JsonResponse
    {
        $items = Announcement::query()
            ->with(['author:id,name,role', 'course:id,title', 'batch:id,name'])
            ->orderByDesc('is_pinned')
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json($items);
    }

    public function storeAnnouncement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'target_role' => ['required', Rule::in(['all', 'student', 'instructor', 'admin'])],
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string'],
            'priority' => ['nullable', Rule::in(['normal', 'important', 'urgent'])],
            'is_pinned' => ['nullable', 'boolean'],
        ]);

        $announcement = Announcement::query()->create([
            ...$validated,
            'author_id' => $request->user()->id,
            'priority' => $validated['priority'] ?? 'normal',
            'is_pinned' => $validated['is_pinned'] ?? false,
            'published_at' => now(),
        ]);

        AuditLogger::log('announcement.created', "Published announcement '{$announcement->title}'", $announcement, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'Announcement published.', 'data' => $announcement], 201);
    }

    public function destroyAnnouncement(int $id): JsonResponse
    {
        Announcement::query()->findOrFail($id)->delete();

        return response()->json(['message' => 'Announcement deleted.']);
    }

    public function updateTicketStatus(Request $request, int $id): JsonResponse
    {
        $ticket = SupportTicket::query()->findOrFail($id);
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'resolved', 'closed'])],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if (in_array($validated['status'] ?? null, ['resolved', 'closed'], true)) {
            $validated['resolved_at'] = now();
        }

        $ticket->update($validated);
        AuditLogger::log('ticket.updated', "Updated ticket {$ticket->ticket_number}", $ticket, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => 'Ticket updated.', 'data' => $ticket->fresh(['user:id,name,email', 'assignee:id,name'])]);
    }

    public function rolesIndex(): JsonResponse
    {
        $roles = Role::query()->with('permissions:id,slug,name,module')->get();
        $permissions = Permission::query()->orderBy('module')->orderBy('slug')->get();

        return response()->json([
            'data' => [
                'roles' => $roles,
                'permissions' => $permissions,
            ],
        ]);
    }

    public function syncRolePermissions(Request $request, int $roleId): JsonResponse
    {
        if ($request->user()->role !== 'super_admin') {
            return response()->json(['message' => 'Only Super Admin can modify role permissions.'], 403);
        }

        $role = Role::query()->findOrFail($roleId);
        $validated = $request->validate([
            'permission_ids' => ['required', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role->permissions()->sync($validated['permission_ids']);
        AuditLogger::log('role.permissions_updated', "Updated permissions for role '{$role->name}'", $role, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => 'Permissions updated.', 'data' => $role->fresh('permissions')]);
    }

    public function settingsIndex(): JsonResponse
    {
        $settings = Setting::query()->orderBy('group')->orderBy('key')->get();

        return response()->json(['data' => $settings]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'settings.*.key' => ['required', 'string', 'max:120'],
            'settings.*.value' => ['nullable'],
            'settings.*.group' => ['nullable', 'string', 'max:64'],
            'settings.*.type' => ['nullable', Rule::in(['string', 'boolean', 'integer', 'json'])],
            'settings.*.is_public' => ['nullable', 'boolean'],
        ]);

        foreach ($validated['settings'] as $item) {
            Setting::query()->updateOrCreate(
                ['key' => $item['key']],
                [
                    'value' => is_bool($item['value']) ? ($item['value'] ? 'true' : 'false') : (string) ($item['value'] ?? ''),
                    'group' => $item['group'] ?? 'general',
                    'type' => $item['type'] ?? 'string',
                    'is_public' => $item['is_public'] ?? false,
                ]
            );
        }

        AuditLogger::log('settings.updated', 'Updated platform settings', null, null, ['keys' => collect($validated['settings'])->pluck('key')->all()], $request->user()->id, $request);

        return response()->json(['message' => 'Settings saved.', 'data' => Setting::query()->orderBy('group')->get()]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $query = AuditLog::query()
            ->with('user:id,name,email,role')
            ->when($request->string('action')->toString() !== '', fn ($q) => $q->where('action', 'like', '%'.$request->string('action')->toString().'%'))
            ->when($request->string('search')->toString() !== '', fn ($q) => $q->where('description', 'like', '%'.$request->string('search')->toString().'%'))
            ->latest('created_at');

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }
}
