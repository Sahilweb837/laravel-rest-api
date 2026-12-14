<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\LiveClass;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LiveClassService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function generateMeetingDetails(string $provider, string $title, ?string $customMeetingUrl = null): array
    {
        $slug = Str::slug(Str::limit($title, 32, ''));
        $token = Str::upper(Str::random(8));
        $passcode = (string) random_int(100000, 999999);

        return match ($provider) {
            'jitsi' => [
                'meeting_id' => "focotech-{$slug}-{$token}",
                'meeting_url' => $customMeetingUrl ?: "https://meet.jit.si/focotech-{$slug}-{$token}",
                'host_url' => $customMeetingUrl ?: "https://meet.jit.si/focotech-{$slug}-{$token}#config.startWithAudioMuted=false",
                'passcode' => $passcode,
            ],
            'zoom' => [
                'meeting_id' => (string) random_int(8000000000, 9999999999),
                'meeting_url' => $customMeetingUrl ?: "https://zoom.us/j/".random_int(8000000000, 9999999999)."?pwd=".Str::lower(Str::random(10)),
                'host_url' => $customMeetingUrl ?: "https://zoom.us/s/".random_int(8000000000, 9999999999),
                'passcode' => $passcode,
            ],
            'google_meet' => [
                'meeting_id' => Str::lower(Str::random(3).'-'.Str::random(4).'-'.Str::random(3)),
                'meeting_url' => $customMeetingUrl ?: 'https://meet.google.com/'.Str::lower(Str::random(3).'-'.Str::random(4).'-'.Str::random(3)),
                'host_url' => $customMeetingUrl,
                'passcode' => null,
            ],
            default => [
                'meeting_id' => "room-{$token}",
                'meeting_url' => $customMeetingUrl ?: "https://live.focotech.local/rooms/room-{$token}",
                'host_url' => $customMeetingUrl,
                'passcode' => $passcode,
            ],
        };
    }

    public function schedule(array $data, int $actorId): LiveClass
    {
        return DB::transaction(function () use ($data, $actorId) {
            $meeting = $this->generateMeetingDetails(
                $data['provider'],
                $data['title'],
                $data['meeting_url'] ?? null,
            );

            $scheduledAt = Carbon::parse($data['scheduled_at']);
            $duration = (int) ($data['duration_minutes'] ?? 60);

            $liveClass = LiveClass::query()->create([
                'course_id' => $data['course_id'],
                'batch_id' => $data['batch_id'] ?? null,
                'instructor_id' => $data['instructor_id'],
                'created_by' => $actorId,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'provider' => $data['provider'],
                'meeting_id' => $data['meeting_id'] ?? $meeting['meeting_id'],
                'meeting_url' => $data['meeting_url'] ?? $meeting['meeting_url'],
                'host_url' => $data['host_url'] ?? $meeting['host_url'],
                'passcode' => $data['passcode'] ?? $meeting['passcode'],
                'scheduled_at' => $scheduledAt,
                'duration_minutes' => $duration,
                'ends_at' => $scheduledAt->copy()->addMinutes($duration),
                'status' => $data['status'] ?? 'scheduled',
            ]);

            $this->notifyEnrolledStudents(
                $liveClass,
                'New Live Class Scheduled',
                "{$liveClass->title} is scheduled for {$scheduledAt->format('M d, Y h:i A')}.",
                $actorId,
            );

            AuditLogger::log('live_class.scheduled', "Scheduled live class '{$liveClass->title}'", $liveClass, null, $liveClass->toArray(), $actorId);

            return $liveClass;
        });
    }

    public function reschedule(LiveClass $liveClass, string $newScheduledAt, ?int $durationMinutes, int $actorId): LiveClass
    {
        return DB::transaction(function () use ($liveClass, $newScheduledAt, $durationMinutes, $actorId) {
            $old = $liveClass->only(['scheduled_at', 'ends_at', 'duration_minutes', 'status']);
            $scheduledAt = Carbon::parse($newScheduledAt);
            $duration = $durationMinutes ?? $liveClass->duration_minutes;

            $liveClass->update([
                'scheduled_at' => $scheduledAt,
                'duration_minutes' => $duration,
                'ends_at' => $scheduledAt->copy()->addMinutes($duration),
                'status' => 'rescheduled',
            ]);

            $this->notifyEnrolledStudents(
                $liveClass,
                'Live Class Rescheduled',
                "{$liveClass->title} has been moved to {$scheduledAt->format('M d, Y h:i A')}.",
                $actorId,
            );

            AuditLogger::log('live_class.rescheduled', "Rescheduled live class '{$liveClass->title}'", $liveClass, $old, $liveClass->fresh()->toArray(), $actorId);

            return $liveClass->fresh(['course', 'batch', 'instructor']);
        });
    }

    public function cancel(LiveClass $liveClass, ?string $reason, int $actorId): LiveClass
    {
        return DB::transaction(function () use ($liveClass, $reason, $actorId) {
            $old = $liveClass->only(['status', 'cancel_reason']);
            $liveClass->update([
                'status' => 'cancelled',
                'cancel_reason' => $reason,
            ]);

            $this->notifyEnrolledStudents(
                $liveClass,
                'Live Class Cancelled',
                "{$liveClass->title} was cancelled.".($reason ? " Reason: {$reason}" : ''),
                $actorId,
            );

            AuditLogger::log('live_class.cancelled', "Cancelled live class '{$liveClass->title}'", $liveClass, $old, $liveClass->fresh()->toArray(), $actorId);

            return $liveClass->fresh(['course', 'batch', 'instructor']);
        });
    }

    public function sendReminder(LiveClass $liveClass, int $actorId): int
    {
        $liveClass->update(['reminder_sent_at' => now()]);

        $count = $this->notifyEnrolledStudents(
            $liveClass,
            'Live Class Reminder',
            "Reminder: '{$liveClass->title}' starts at {$liveClass->scheduled_at->format('M d, Y h:i A')}.",
            $actorId,
        );

        AuditLogger::log('live_class.reminder_sent', "Sent reminders to {$count} students for '{$liveClass->title}'", $liveClass, null, ['notified_count' => $count], $actorId);

        return $count;
    }

    protected function notifyEnrolledStudents(LiveClass $liveClass, string $title, string $message, int $actorId): int
    {
        $query = Enrollment::query()
            ->where('course_id', $liveClass->course_id)
            ->whereIn('status', ['active', 'completed']);

        if ($liveClass->batch_id) {
            $query->where('batch_id', $liveClass->batch_id);
        }

        $studentIds = $query->pluck('user_id');

        return $this->notifications->sendToUsers(
            $studentIds,
            $title,
            $message,
            'live_class',
            '/live-classes',
            ['live_class_id' => $liveClass->id],
            $actorId,
        );
    }
}
