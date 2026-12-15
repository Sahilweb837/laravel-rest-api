<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\Message;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CommunicationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function notifications(Request $request): JsonResponse
    {
        $query = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->latest();

        if ($request->boolean('unread_only')) {
            $query->whereNull('read_at');
        }

        $items = $query->paginate($request->integer('per_page', 15));

        return response()->json($items);
    }

    public function markNotificationRead(Request $request, int $id): JsonResponse
    {
        $notification = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json(['data' => $notification]);
    }

    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }

    public function messages(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $box = $request->string('box', 'inbox')->toString();

        $query = Message::query()
            ->with(['sender:id,name,email,role,avatar_url', 'recipient:id,name,email,role,avatar_url', 'course:id,title'])
            ->latest();

        if ($box === 'sent') {
            $query->where('sender_id', $userId);
        } elseif ($box === 'all') {
            $query->where(fn ($q) => $q->where('sender_id', $userId)->orWhere('recipient_id', $userId));
        } else {
            $query->where('recipient_id', $userId);
        }

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'parent_id' => ['nullable', 'integer', 'exists:messages,id'],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'attachment_url' => ['nullable', 'string', 'max:255'],
        ]);

        $message = Message::query()->create([
            ...$validated,
            'sender_id' => $request->user()->id,
        ]);

        $this->notifications->sendToUser(
            (int) $validated['recipient_id'],
            'New Direct Message',
            $request->user()->name.': '.Str::limit($validated['body'], 80),
            'message',
            '/messages',
            ['message_id' => $message->id],
            $request->user()->id,
        );

        return response()->json(['data' => $message->load(['sender:id,name,role', 'recipient:id,name,role'])], 201);
    }

    public function markMessageRead(Request $request, int $id): JsonResponse
    {
        $message = Message::query()
            ->where('recipient_id', $request->user()->id)
            ->findOrFail($id);

        if (! $message->read_at) {
            $message->update(['read_at' => now()]);
        }

        return response()->json(['data' => $message]);
    }

    public function announcements(Request $request): JsonResponse
    {
        $role = $request->user()->role;

        $query = Announcement::query()
            ->with(['author:id,name,role', 'course:id,title', 'batch:id,name'])
            ->where(function ($q) use ($role) {
                $q->where('target_role', 'all')->orWhere('target_role', $role);
            })
            ->orderByDesc('is_pinned')
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function supportTickets(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = SupportTicket::query()
            ->with(['user:id,name,email,role', 'assignee:id,name,email'])
            ->withCount('replies')
            ->latest();

        if (! $user->isAdminLevel()) {
            $query->where('user_id', $user->id);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function createTicket(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:64'],
            'priority' => ['nullable', 'in:low,medium,high,urgent'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $ticket = DB::transaction(function () use ($validated, $request) {
            $ticket = SupportTicket::query()->create([
                'user_id' => $request->user()->id,
                'ticket_number' => 'TKT-'.now()->format('Y').'-'.Str::upper(Str::random(5)),
                'subject' => $validated['subject'],
                'category' => $validated['category'] ?? 'general',
                'priority' => $validated['priority'] ?? 'medium',
                'status' => 'open',
            ]);

            SupportTicketReply::query()->create([
                'ticket_id' => $ticket->id,
                'user_id' => $request->user()->id,
                'message' => $validated['message'],
                'is_internal_note' => false,
            ]);

            return $ticket;
        });

        AuditLogger::log('ticket.created', "Created support ticket {$ticket->ticket_number}", $ticket, null, null, $request->user()->id, $request);

        return response()->json(['data' => $ticket->load('replies.user:id,name,role')], 201);
    }

    public function showTicket(Request $request, int $id): JsonResponse
    {
        $ticket = SupportTicket::query()
            ->with(['user:id,name,email,role', 'assignee:id,name,email', 'replies.user:id,name,role'])
            ->findOrFail($id);

        if (! $request->user()->isAdminLevel() && (int) $ticket->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json(['data' => $ticket]);
    }

    public function replyTicket(Request $request, int $id): JsonResponse
    {
        $ticket = SupportTicket::query()->findOrFail($id);

        if (! $request->user()->isAdminLevel() && (int) $ticket->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'attachment_url' => ['nullable', 'string', 'max:255'],
            'is_internal_note' => ['nullable', 'boolean'],
        ]);

        $reply = SupportTicketReply::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'message' => $validated['message'],
            'attachment_url' => $validated['attachment_url'] ?? null,
            'is_internal_note' => $request->user()->isAdminLevel() ? (bool) ($validated['is_internal_note'] ?? false) : false,
        ]);

        if ($ticket->status === 'resolved' && ! $request->user()->isAdminLevel()) {
            $ticket->update(['status' => 'open']);
        }

        return response()->json(['data' => $reply->load('user:id,name,role')], 201);
    }

    public function uploadFile(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:25600', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,ppt,pptx,xls,xlsx,txt,zip,mp4,webm'],
            'folder' => ['nullable', 'in:courses,materials,assignments,avatars,certificates,general'],
        ]);

        $folder = $request->string('folder', 'general')->toString();
        $file = $request->file('file');
        $path = $file->store("uploads/{$folder}", 'public');

        AuditLogger::log('file.uploaded', "Uploaded file {$file->getClientOriginalName()}", null, null, ['path' => $path], $request->user()->id, $request);

        return response()->json([
            'message' => 'File uploaded successfully.',
            'data' => [
                'path' => $path,
                'url' => url("/api/v1/files/{$path}"),
                'name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => $file->getSize(),
            ],
        ], 201);
    }

    public function serveFile(string $path): SymfonyResponse
    {
        $cleanPath = ltrim(str_replace(['..', '\\', "\0"], ['', '/', ''], $path), '/');
        $disk = Storage::disk('public');

        if ($cleanPath === '' || ! $disk->exists($cleanPath)) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        $ext = strtolower(pathinfo($cleanPath, PATHINFO_EXTENSION));
        $blockedExts = ['php', 'phtml', 'phar', 'html', 'htm', 'svg', 'js', 'mjs', 'exe', 'bat', 'cmd', 'sh'];
        if (in_array($ext, $blockedExts, true)) {
            return response()->json(['message' => 'Forbidden file type.'], 403);
        }

        $fullPath = $disk->path($cleanPath);
        if (! is_file($fullPath) || ! is_readable($fullPath)) {
            return response()->json(['message' => 'File is not readable.'], 404);
        }

        $mimeMap = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'txt' => 'text/plain; charset=UTF-8',
            'csv' => 'text/csv; charset=UTF-8',
            'zip' => 'application/zip',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];

        $contentType = $mimeMap[$ext] ?? null;
        if ($contentType === null && function_exists('mime_content_type')) {
            try {
                $detected = @mime_content_type($fullPath);
                if (is_string($detected) && $detected !== '') {
                    $contentType = $detected;
                }
            } catch (\Throwable) {
                $contentType = null;
            }
        }

        $inlineSafe = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'mp4', 'webm'];
        $filename = basename($cleanPath);
        $headers = [
            'Content-Type' => $contentType ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => (in_array($ext, $inlineSafe, true) ? 'inline' : 'attachment').'; filename="'.$filename.'"',
        ];

        return response()->file($fullPath, $headers);
    }

    public function directoryUsers(Request $request): JsonResponse
    {
        if (! $request->user()->hasRole([User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN, User::ROLE_INSTRUCTOR, User::ROLE_EMPLOYEE])) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = User::query()
            ->where('status', 'active')
            ->select('id', 'name', 'email', 'role', 'avatar_url', 'headline');

        if ($role = $request->string('role')->toString()) {
            $query->where('role', $role);
        }

        return response()->json(['data' => $query->orderBy('name')->limit(50)->get()]);
    }
}
