<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Attendance::query()
            ->with(['student:id,name,email', 'course:id,title', 'batch:id,name,code', 'liveClass:id,title,scheduled_at'])
            ->when($request->integer('course_id'), fn ($q, $c) => $q->where('course_id', $c))
            ->when($request->integer('batch_id'), fn ($q, $b) => $q->where('batch_id', $b))
            ->when($request->integer('live_class_id'), fn ($q, $l) => $q->where('live_class_id', $l))
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('date')->toString() !== '', fn ($q) => $q->whereDate('attendance_date', $request->string('date')->toString()))
            ->latest('attendance_date');

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function bulkStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'live_class_id' => ['nullable', 'integer', 'exists:live_classes,id'],
            'attendance_date' => ['required', 'date'],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'integer', 'exists:users,id'],
            'records.*.status' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
            'records.*.duration_minutes' => ['nullable', 'integer', 'min:0'],
            'records.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        foreach ($validated['records'] as $rec) {
            Attendance::query()->updateOrCreate(
                [
                    'course_id' => $validated['course_id'],
                    'student_id' => $rec['student_id'],
                    'attendance_date' => $validated['attendance_date'],
                    'live_class_id' => $validated['live_class_id'] ?? null,
                ],
                [
                    'batch_id' => $validated['batch_id'] ?? null,
                    'marked_by' => $request->user()->id,
                    'status' => $rec['status'],
                    'duration_minutes' => $rec['duration_minutes'] ?? 0,
                    'notes' => $rec['notes'] ?? null,
                ]
            );
        }

        AuditLogger::log('attendance.marked', 'Bulk attendance saved for course #'.$validated['course_id'], null, null, ['count' => count($validated['records'])], $request->user()->id, $request);

        return response()->json(['message' => 'Attendance recorded.'], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $attendance = Attendance::query()->findOrFail($id);
        $validated = $request->validate([
            'status' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
            'duration_minutes' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $attendance->update([
            ...$validated,
            'marked_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Attendance updated.', 'data' => $attendance->fresh()]);
    }
}
