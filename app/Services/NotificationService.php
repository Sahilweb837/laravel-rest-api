<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Collection;

class NotificationService
{
    public function sendToUser(
        int $userId,
        string $title,
        string $message,
        string $type = 'system',
        ?string $actionUrl = null,
        ?array $data = null,
        ?int $createdBy = null,
    ): AppNotification {
        return AppNotification::query()->create([
            'user_id' => $userId,
            'created_by' => $createdBy,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'action_url' => $actionUrl,
            'data_json' => $data,
        ]);
    }

    public function sendToUsers(
        iterable $userIds,
        string $title,
        string $message,
        string $type = 'system',
        ?string $actionUrl = null,
        ?array $data = null,
        ?int $createdBy = null,
    ): int {
        $ids = collect($userIds)->unique()->values();
        if ($ids->isEmpty()) {
            return 0;
        }

        $now = now();
        $rows = $ids->map(fn ($id) => [
            'user_id' => (int) $id,
            'created_by' => $createdBy,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'action_url' => $actionUrl,
            'data_json' => $data ? json_encode($data) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        AppNotification::query()->insert($rows);

        return count($rows);
    }

    public function broadcastByRole(
        string $role,
        string $title,
        string $message,
        string $type = 'announcement',
        ?string $actionUrl = null,
        ?int $createdBy = null,
    ): int {
        $query = User::query()->where('status', 'active');
        if ($role !== 'all') {
            $query->where('role', $role);
        }

        /** @var Collection<int, int> $userIds */
        $userIds = $query->pluck('id');

        return $this->sendToUsers($userIds, $title, $message, $type, $actionUrl, null, $createdBy);
    }
}
