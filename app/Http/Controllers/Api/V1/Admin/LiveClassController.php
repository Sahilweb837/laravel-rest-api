<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\LiveClass;
use App\Services\AuditLogger;
use App\Services\LiveClassService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LiveClassController extends Controller
{
    public function __construct(private readonly LiveClassService $liveClasses) {}

    public function index(Request $request): JsonResponse
    {
        $query = LiveClass::query()
            ->with(['course:id,title,slug', 'batch:id,name,code', 'instructor:id,name,email'])
            ->withCount('attendances')
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('provider')->toString() !== '', fn ($q) => $q->where('provider', $request->string('provider')->toString()))
            ->when($request->integer('course_id'), fn ($q, $c) => $q->where('course_id', $c))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = $request->string('search')->toString();
                $q->where('title', 'like', "%{$s}%");
            })
            ->orderByDesc('scheduled_at');

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'instructor_id' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'provider' => ['required', Rule::in(['jitsi', 'zoom', 'google_meet', 'custom'])],
            'meeting_url' => ['nullable', 'url', 'max:500'],
            'host_url' => ['nullable', 'url', 'max:500'],
            'passcode' => ['nullable', 'string', 'max:40'],
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:10', 'max:600'],
        ]);

        $liveClass = $this->liveClasses->schedule($validated, $request->user()->id);

        return response()->json(['message' => 'Live class scheduled.', 'data' => $liveClass->load(['course:id,title', 'batch:id,name', 'instructor:id,name'])], 201);
    }

    public function show(int $id): JsonResponse
    {
        $liveClass = LiveClass::query()
            ->with(['course:id,title', 'batch:id,name', 'instructor:id,name,email', 'attendances.student:id,name,email'])
            ->findOrFail($id);

        return response()->json(['data' => $liveClass]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->findOrFail($id);
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'instructor_id' => ['sometimes', 'integer', 'exists:users,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'provider' => ['sometimes', Rule::in(['jitsi', 'zoom', 'google_meet', 'custom'])],
            'meeting_url' => ['sometimes', 'url', 'max:500'],
            'passcode' => ['nullable', 'string', 'max:40'],
            'status' => ['sometimes', Rule::in(['scheduled', 'live', 'completed', 'rescheduled', 'cancelled'])],
            'recording_url' => ['nullable', 'url', 'max:500'],
            'recording_duration_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        $liveClass->update($validated);
        AuditLogger::log('live_class.updated', "Updated live class '{$liveClass->title}'", $liveClass, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => 'Live class updated.', 'data' => $liveClass->fresh(['course:id,title', 'batch:id,name', 'instructor:id,name'])]);
    }

    public function reschedule(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->findOrFail($id);
        $validated = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:10', 'max:600'],
        ]);

        $updated = $this->liveClasses->reschedule(
            $liveClass,
            $validated['scheduled_at'],
            $validated['duration_minutes'] ?? null,
            $request->user()->id,
        );

        return response()->json(['message' => 'Live class rescheduled.', 'data' => $updated]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->findOrFail($id);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $updated = $this->liveClasses->cancel($liveClass, $validated['reason'] ?? null, $request->user()->id);

        return response()->json(['message' => 'Live class cancelled.', 'data' => $updated]);
    }

    public function sendReminder(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->findOrFail($id);
        $count = $this->liveClasses->sendReminder($liveClass, $request->user()->id);

        return response()->json(['message' => "Reminders dispatched to {$count} students.", 'notified_count' => $count]);
    }

    public function attachRecording(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->findOrFail($id);
        $validated = $request->validate([
            'recording_url' => ['required', 'string', 'max:500'],
            'recording_duration_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        $liveClass->update([
            ...$validated,
            'status' => 'completed',
        ]);

        AuditLogger::log('live_class.recording_added', "Attached recording to '{$liveClass->title}'", $liveClass, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => 'Recording attached.', 'data' => $liveClass->fresh()]);
    }

    public function markAttendance(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->findOrFail($id);
        $validated = $request->validate([
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'integer', 'exists:users,id'],
            'records.*.status' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
            'records.*.duration_minutes' => ['nullable', 'integer', 'min:0'],
            'records.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        foreach ($validated['records'] as $rec) {
            Attendance::query()->updateOrCreate(
                ['live_class_id' => $liveClass->id, 'student_id' => $rec['student_id']],
                [
                    'course_id' => $liveClass->course_id,
                    'batch_id' => $liveClass->batch_id,
                    'marked_by' => $request->user()->id,
                    'attendance_date' => $liveClass->scheduled_at->toDateString(),
                    'status' => $rec['status'],
                    'duration_minutes' => $rec['duration_minutes'] ?? $liveClass->duration_minutes,
                    'notes' => $rec['notes'] ?? null,
                    'joined_at' => in_array($rec['status'], ['present', 'late'], true) ? $liveClass->scheduled_at : null,
                ]
            );
        }

        return response()->json(['message' => 'Session attendance saved.']);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $liveClass = LiveClass::query()->findOrFail($id);
        $liveClass->delete();
        AuditLogger::log('live_class.deleted', "Deleted live class '{$liveClass->title}'", $liveClass, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'Live class deleted.']);
    }
}
