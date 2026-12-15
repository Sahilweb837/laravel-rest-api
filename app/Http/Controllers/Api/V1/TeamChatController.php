<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TeamChannel;
use App\Models\TeamChannelMember;
use App\Models\TeamMessage;
use App\Models\User;
use App\Services\InstituteAndChatSchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TeamChatController extends Controller
{
    private const ALLOWED_ICONS = [
        'hash',
        'megaphone',
        'code',
        'briefcase',
        'users',
        'graduation-cap',
        'shield',
        'target',
        'sparkles',
        'folder',
    ];

    public function bootstrap(Request $request): JsonResponse
    {
        $me = $request->user();
        InstituteAndChatSchemaService::seedTeamChannelsIfEmpty($me->id);
        $me->update(['last_active_at' => now()]);

        $allChannels = TeamChannel::query()
            ->whereIn('type', ['public', 'private'])
            ->withCount(['messages as messages_count' => fn ($q) => $q->whereNull('parent_id')])
            ->with(['members:id,channel_id,user_id,role,last_read_at'])
            ->orderBy('is_archived')
            ->orderBy('id')
            ->get()
            ->filter(fn (TeamChannel $ch) => $this->canAccessChannel($me, $ch))
            ->values();

        $dmChannels = TeamChannel::query()
            ->where('type', 'dm')
            ->where(fn ($q) => $q->where('dm_user_a', $me->id)->orWhere('dm_user_b', $me->id))
            ->withCount(['messages as messages_count' => fn ($q) => $q->whereNull('parent_id')])
            ->with(['members:id,channel_id,user_id,role,last_read_at'])
            ->latest('updated_at')
            ->get();

        $channelsData = $allChannels->map(fn (TeamChannel $ch) => $this->serializeChannel($ch, $me));
        $dmData = $dmChannels->map(fn (TeamChannel $ch) => $this->serializeChannel($ch, $me));

        $teammates = User::query()
            ->whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN, User::ROLE_INSTRUCTOR, User::ROLE_EMPLOYEE])
            ->where('status', 'active')
            ->select('id', 'name', 'email', 'role', 'headline', 'last_active_at')
            ->orderByRaw("FIELD(role, 'super_admin', 'admin', 'instructor', 'employee')")
            ->orderBy('name')
            ->get()
            ->map(function (User $u) {
                $online = $u->last_active_at && $u->last_active_at->greaterThan(now()->subMinutes(10));

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role,
                    'headline' => $u->headline,
                    'is_online' => $online,
                ];
            });

        $totalUnread = (int) $channelsData->sum('unread_count') + (int) $dmData->sum('unread_count');

        return response()->json([
            'data' => [
                'channels' => $channelsData,
                'dm_channels' => $dmData,
                'teammates' => $teammates,
                'total_unread' => $totalUnread,
            ],
        ]);
    }

    public function createChannel(Request $request): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(['public', 'private'])],
            'icon' => ['nullable', Rule::in(self::ALLOWED_ICONS)],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $slug = Str::slug($validated['name']);
        if ($slug === '') {
            $slug = 'group-'.Str::lower(Str::random(4));
        }
        if (TeamChannel::query()->where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(3));
        }

        $me = $request->user();
        $channel = TeamChannel::query()->create([
            'name' => Str::lower(str_replace(' ', '-', trim($validated['name']))),
            'slug' => $slug,
            'description' => $validated['description'] ?? 'NetChat workspace group',
            'type' => $validated['type'] ?? 'public',
            'icon' => $validated['icon'] ?? (($validated['type'] ?? 'public') === 'private' ? 'shield' : 'hash'),
            'is_archived' => false,
            'created_by' => $me->id,
        ]);

        $this->syncMembersInternal($channel, $validated['member_ids'] ?? [], $me->id);

        TeamMessage::query()->create([
            'channel_id' => $channel->id,
            'user_id' => $me->id,
            'body' => "Created group #{$channel->name}.",
        ]);

        $channel->load('members:id,channel_id,user_id,role,last_read_at')
            ->loadCount(['messages as messages_count' => fn ($q) => $q->whereNull('parent_id')]);

        return response()->json([
            'message' => "Group #{$channel->name} created.",
            'data' => $this->serializeChannel($channel, $me),
        ], 201);
    }

    public function updateChannel(Request $request, int $channelId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $channel = TeamChannel::query()->findOrFail($channelId);
        $me = $request->user();

        if ($channel->type === 'dm') {
            return response()->json(['message' => 'Direct message threads cannot be edited as groups.'], 422);
        }

        if (! $this->canManageChannel($me, $channel)) {
            return response()->json(['message' => 'Only group owners or Admins can update group settings.'], 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['sometimes', Rule::in(['public', 'private'])],
            'icon' => ['sometimes', Rule::in(self::ALLOWED_ICONS)],
            'is_archived' => ['sometimes', 'boolean'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $updates = [];
        if (isset($validated['name'])) {
            $updates['name'] = Str::lower(str_replace(' ', '-', trim($validated['name'])));
        }
        if (array_key_exists('description', $validated)) {
            $updates['description'] = $validated['description'] ?? '';
        }
        if (isset($validated['type']) && $channel->slug !== 'general') {
            $updates['type'] = $validated['type'];
        }
        if (isset($validated['icon'])) {
            $updates['icon'] = $validated['icon'];
        }
        if (array_key_exists('is_archived', $validated) && $channel->slug !== 'general') {
            $updates['is_archived'] = (bool) $validated['is_archived'];
        }

        if (! empty($updates)) {
            $channel->update($updates);
        }

        if (array_key_exists('member_ids', $validated)) {
            $this->syncMembersInternal($channel, $validated['member_ids'] ?? [], (int) ($channel->created_by ?: $me->id));
        }

        $fresh = $channel->fresh('members:id,channel_id,user_id,role,last_read_at');
        $fresh->loadCount(['messages as messages_count' => fn ($q) => $q->whereNull('parent_id')]);

        return response()->json([
            'message' => "Group #{$fresh->name} updated.",
            'data' => $this->serializeChannel($fresh, $me),
        ]);
    }

    public function destroyChannel(Request $request, int $channelId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $channel = TeamChannel::query()->findOrFail($channelId);
        $me = $request->user();

        if ($channel->slug === 'general') {
            return response()->json(['message' => 'Core #general group cannot be deleted.'], 422);
        }

        if (! $this->canManageChannel($me, $channel)) {
            return response()->json(['message' => 'Only group owners or Admins can delete this group.'], 403);
        }

        $paths = $channel->messages()->whereNotNull('attachment_path')->pluck('attachment_path');
        foreach ($paths as $path) {
            if ($path && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }

        $channel->delete();

        return response()->json(['message' => "Group #{$channel->name} deleted."]);
    }

    public function channelMembers(Request $request, int $channelId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $channel = TeamChannel::query()->findOrFail($channelId);

        if (! $this->canAccessChannel($request->user(), $channel)) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        $members = TeamChannelMember::query()
            ->where('channel_id', $channel->id)
            ->with('user:id,name,email,role,headline,last_active_at')
            ->orderByRaw("FIELD(role, 'owner', 'admin', 'member')")
            ->get();

        return response()->json(['data' => $members]);
    }

    public function addMember(Request $request, int $channelId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $channel = TeamChannel::query()->findOrFail($channelId);
        $me = $request->user();

        if ($channel->type === 'dm') {
            return response()->json(['message' => 'Cannot add members to a direct message.'], 422);
        }

        if (! $this->canManageChannel($me, $channel)) {
            return response()->json(['message' => 'Only group owners or Admins can add members.'], 403);
        }

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['nullable', Rule::in(['admin', 'member'])],
        ]);

        $member = TeamChannelMember::query()->updateOrCreate(
            ['channel_id' => $channel->id, 'user_id' => (int) $validated['user_id']],
            ['role' => $validated['role'] ?? 'member']
        );

        return response()->json([
            'message' => 'Member added to group.',
            'data' => $member->load('user:id,name,email,role,headline'),
        ]);
    }

    public function removeMember(Request $request, int $channelId, int $userId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $channel = TeamChannel::query()->findOrFail($channelId);
        $me = $request->user();

        if (! $this->canManageChannel($me, $channel) && (int) $me->id !== $userId) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        if ((int) $channel->created_by === $userId) {
            return response()->json(['message' => 'Group owner cannot be removed.'], 422);
        }

        TeamChannelMember::query()
            ->where('channel_id', $channel->id)
            ->where('user_id', $userId)
            ->delete();

        return response()->json(['message' => 'Member removed from group.']);
    }

    public function openDirectMessage(Request $request): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();

        $validated = $request->validate([
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $meId = (int) $request->user()->id;
        $otherId = (int) $validated['recipient_id'];
        $a = min($meId, $otherId);
        $b = max($meId, $otherId);

        $existing = TeamChannel::query()
            ->where('type', 'dm')
            ->where('dm_user_a', $a)
            ->where('dm_user_b', $b)
            ->with('members:id,channel_id,user_id,role,last_read_at')
            ->first();

        if ($existing) {
            return response()->json(['data' => $this->serializeChannel($existing, $request->user())]);
        }

        $other = User::query()->findOrFail($otherId);
        $channel = TeamChannel::query()->create([
            'name' => $other->name,
            'slug' => "dm-{$a}-{$b}",
            'description' => "Direct messages with {$other->name}",
            'type' => 'dm',
            'icon' => 'users',
            'dm_user_a' => $a,
            'dm_user_b' => $b,
            'created_by' => $meId,
        ]);

        $this->markMemberRead($channel->id, $meId);

        return response()->json(['data' => $this->serializeChannel($channel, $request->user())], 201);
    }

    public function messages(Request $request, int $channelId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $channel = TeamChannel::query()->findOrFail($channelId);
        $me = $request->user();
        $search = trim($request->string('q')->toString());

        if (! $this->canAccessChannel($me, $channel)) {
            return response()->json(['message' => 'Forbidden channel or group.'], 403);
        }

        $me->update(['last_active_at' => now()]);
        $this->markMemberRead($channel->id, $me->id);

        $messages = TeamMessage::query()
            ->where('channel_id', $channel->id)
            ->whereNull('parent_id')
            ->when($search !== '', fn ($q) => $q->where('body', 'like', "%{$search}%"))
            ->with(['user:id,name,email,role,headline'])
            ->withCount('replies')
            ->orderBy('id')
            ->limit(200)
            ->get();

        $pinned = TeamMessage::query()
            ->where('channel_id', $channel->id)
            ->where('is_pinned', true)
            ->with(['user:id,name,role'])
            ->latest()
            ->limit(15)
            ->get();

        $members = TeamChannelMember::query()
            ->where('channel_id', $channel->id)
            ->with('user:id,name,email,role,headline,last_active_at')
            ->get();

        $channel->load('members:id,channel_id,user_id,role,last_read_at')
            ->loadCount(['messages as messages_count' => fn ($q) => $q->whereNull('parent_id')]);

        return response()->json([
            'data' => [
                'channel' => $this->serializeChannel($channel, $me),
                'messages' => $messages,
                'pinned' => $pinned,
                'members' => $members,
            ],
        ]);
    }

    public function markRead(Request $request, int $channelId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $channel = TeamChannel::query()->findOrFail($channelId);
        if (! $this->canAccessChannel($request->user(), $channel)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $this->markMemberRead($channel->id, $request->user()->id);

        return response()->json(['message' => 'Marked as read.']);
    }

    public function thread(Request $request, int $messageId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();

        $parent = TeamMessage::query()
            ->with(['user:id,name,email,role,headline', 'channel'])
            ->findOrFail($messageId);

        if (! $parent->channel || ! $this->canAccessChannel($request->user(), $parent->channel)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $replies = TeamMessage::query()
            ->where('parent_id', $parent->id)
            ->with('user:id,name,email,role,headline')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => [
                'parent' => $parent,
                'replies' => $replies,
            ],
        ]);
    }

    public function sendMessage(Request $request, int $channelId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $channel = TeamChannel::query()->findOrFail($channelId);
        $me = $request->user();

        if (! $this->canAccessChannel($me, $channel)) {
            return response()->json(['message' => 'Forbidden channel.'], 403);
        }

        if ($channel->is_archived) {
            return response()->json(['message' => 'This group is archived and read-only.'], 422);
        }

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'parent_id' => ['nullable', 'integer', 'exists:team_messages,id'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,ppt,pptx,xls,xlsx,txt,csv,zip,mp4,webm'],
        ]);

        if (! empty($validated['parent_id'])) {
            $parentMsg = TeamMessage::query()->find($validated['parent_id']);
            if (! $parentMsg || (int) $parentMsg->channel_id !== (int) $channel->id) {
                return response()->json(['message' => 'Invalid thread parent for this channel.'], 422);
            }
        }

        $bodyText = trim((string) ($validated['body'] ?? ''));
        if ($bodyText === '' && ! $request->hasFile('file')) {
            return response()->json(['message' => 'Message text or file attachment is required.'], 422);
        }

        $attachmentPath = null;
        $attachmentUrl = null;
        $attachmentName = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $attachmentPath = $file->store('team-chat', 'public');
            $attachmentUrl = url('/api/v1/files/'.$attachmentPath);
            $attachmentName = $file->getClientOriginalName();
            if ($bodyText === '') {
                $bodyText = "Shared attachment: {$attachmentName}";
            }
        }

        $message = TeamMessage::query()->create([
            'channel_id' => $channel->id,
            'user_id' => $me->id,
            'parent_id' => $validated['parent_id'] ?? null,
            'body' => $bodyText,
            'attachment_path' => $attachmentPath,
            'attachment_url' => $attachmentUrl,
            'attachment_name' => $attachmentName,
        ]);

        $channel->touch();
        $this->markMemberRead($channel->id, $me->id);

        return response()->json([
            'message' => 'Sent.',
            'data' => $message->load('user:id,name,email,role,headline')->loadCount('replies'),
        ], 201);
    }

    public function updateMessage(Request $request, int $messageId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $message = TeamMessage::query()->with('channel')->findOrFail($messageId);
        $user = $request->user();

        if (! $message->channel || ! $this->canAccessChannel($user, $message->channel)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ((int) $message->user_id !== (int) $user->id && ! $user->isAdminLevel()) {
            return response()->json(['message' => 'You can only edit your own messages.'], 403);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message->update([
            'body' => trim($validated['body']),
            'is_edited' => true,
            'edited_at' => now(),
        ]);

        return response()->json([
            'message' => 'Message updated.',
            'data' => $message->fresh('user:id,name,email,role,headline')->loadCount('replies'),
        ]);
    }

    public function toggleReaction(Request $request, int $messageId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $message = TeamMessage::query()->with('channel')->findOrFail($messageId);
        if (! $message->channel || ! $this->canAccessChannel($request->user(), $message->channel)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'emoji' => ['required', 'string', 'max:24'],
        ]);

        $emoji = $validated['emoji'];
        $userId = (int) $request->user()->id;
        $reactions = $message->reactions_json ?? [];
        $users = array_map('intval', $reactions[$emoji] ?? []);

        if (in_array($userId, $users, true)) {
            $users = array_values(array_diff($users, [$userId]));
        } else {
            $users[] = $userId;
        }

        if (empty($users)) {
            unset($reactions[$emoji]);
        } else {
            $reactions[$emoji] = $users;
        }

        $message->update(['reactions_json' => $reactions]);

        return response()->json(['data' => $message->fresh('user:id,name,email,role,headline')->loadCount('replies')]);
    }

    public function togglePin(Request $request, int $messageId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $message = TeamMessage::query()->with('channel')->findOrFail($messageId);
        if (! $message->channel || ! $this->canAccessChannel($request->user(), $message->channel)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        $message->update(['is_pinned' => ! $message->is_pinned]);

        return response()->json([
            'message' => $message->is_pinned ? 'Message pinned.' : 'Message unpinned.',
            'data' => $message->fresh(),
        ]);
    }

    public function destroyMessage(Request $request, int $messageId): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $message = TeamMessage::query()->with('channel')->findOrFail($messageId);
        $user = $request->user();

        if (! $message->channel || ! $this->canAccessChannel($user, $message->channel)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ((int) $message->user_id !== (int) $user->id && ! $user->isAdminLevel()) {
            return response()->json(['message' => 'You can only delete your own messages.'], 403);
        }

        if ($message->attachment_path && Storage::disk('public')->exists($message->attachment_path)) {
            Storage::disk('public')->delete($message->attachment_path);
        }

        TeamMessage::query()->where('parent_id', $message->id)->delete();
        $message->delete();

        return response()->json(['message' => 'Message deleted.']);
    }

    private function canAccessChannel(User $user, TeamChannel $channel): bool
    {
        if ($channel->type === 'dm') {
            $meId = (int) $user->id;

            return (int) $channel->dm_user_a === $meId || (int) $channel->dm_user_b === $meId;
        }

        if ($channel->type === 'public') {
            return true;
        }

        if ($user->isAdminLevel() || (int) $channel->created_by === (int) $user->id) {
            return true;
        }

        return $channel->members()->where('user_id', $user->id)->exists();
    }

    private function canManageChannel(User $user, TeamChannel $channel): bool
    {
        if ($user->isAdminLevel() || (int) $channel->created_by === (int) $user->id) {
            return true;
        }

        return $channel->members()
            ->where('user_id', $user->id)
            ->whereIn('role', ['owner', 'admin'])
            ->exists();
    }

    private function syncMembersInternal(TeamChannel $channel, array $memberIds, int $ownerId): void
    {
        $cleanIds = collect($memberIds)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if (! in_array($ownerId, $cleanIds, true)) {
            $cleanIds[] = $ownerId;
        }

        TeamChannelMember::query()
            ->where('channel_id', $channel->id)
            ->whereNotIn('user_id', $cleanIds)
            ->delete();

        foreach ($cleanIds as $uid) {
            TeamChannelMember::query()->updateOrCreate(
                ['channel_id' => $channel->id, 'user_id' => $uid],
                [
                    'role' => $uid === $ownerId ? 'owner' : 'member',
                    'last_read_at' => $uid === $ownerId ? now() : null,
                ]
            );
        }
    }

    private function markMemberRead(int $channelId, int $userId): void
    {
        TeamChannelMember::query()->updateOrCreate(
            ['channel_id' => $channelId, 'user_id' => $userId],
            ['last_read_at' => now()]
        );
    }

    private function serializeChannel(TeamChannel $channel, User $me): array
    {
        $membership = $channel->relationLoaded('members')
            ? $channel->members->firstWhere('user_id', $me->id)
            : TeamChannelMember::query()->where('channel_id', $channel->id)->where('user_id', $me->id)->first();

        $lastRead = $membership?->last_read_at;
        $unreadQuery = TeamMessage::query()
            ->where('channel_id', $channel->id)
            ->whereNull('parent_id')
            ->where('user_id', '!=', $me->id);

        if ($lastRead) {
            $unreadQuery->where('created_at', '>', $lastRead);
        }

        $memberIds = $channel->relationLoaded('members')
            ? $channel->members->pluck('user_id')->map(fn ($v) => (int) $v)->values()->all()
            : $channel->members()->pluck('user_id')->map(fn ($v) => (int) $v)->values()->all();

        return [
            'id' => $channel->id,
            'name' => $channel->name,
            'slug' => $channel->slug,
            'description' => $channel->description,
            'type' => $channel->type,
            'icon' => $channel->icon ?: ($channel->type === 'dm' ? 'users' : 'hash'),
            'is_archived' => (bool) $channel->is_archived,
            'dm_user_a' => $channel->dm_user_a,
            'dm_user_b' => $channel->dm_user_b,
            'created_by' => $channel->created_by,
            'messages_count' => (int) ($channel->messages_count ?? 0),
            'members_count' => count($memberIds),
            'member_ids' => $memberIds,
            'unread_count' => $unreadQuery->count(),
            'can_manage' => $this->canManageChannel($me, $channel),
        ];
    }
}
