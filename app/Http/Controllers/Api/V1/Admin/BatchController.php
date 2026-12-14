<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Services\AuditLogger;
use App\Services\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BatchController extends Controller
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    public function index(Request $request): JsonResponse
    {
        $query = Batch::query()
            ->with(['course:id,title,slug', 'instructor:id,name,email'])
            ->withCount(['enrollments', 'liveClasses'])
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->integer('course_id'), fn ($q, $c) => $q->where('course_id', $c))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = $request->string('search')->toString();
                $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
            })
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'instructor_id' => ['required', 'integer', 'exists:users,id'],
            'name' => ['required', 'string', 'max:160'],
            'code' => ['nullable', 'string', 'max:40', 'unique:batches,code'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'schedule_summary' => ['nullable', 'string', 'max:255'],
            'max_students' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['upcoming', 'active', 'completed', 'cancelled'])],
        ]);

        $batch = Batch::query()->create([
            ...$validated,
            'code' => $validated['code'] ?? 'BTH-'.Str::upper(Str::random(6)),
            'max_students' => $validated['max_students'] ?? 50,
            'status' => $validated['status'] ?? 'upcoming',
        ]);

        AuditLogger::log('batch.created', "Created batch '{$batch->name}'", $batch, null, $batch->toArray(), $request->user()->id, $request);

        return response()->json(['message' => 'Batch created.', 'data' => $batch->load(['course:id,title', 'instructor:id,name'])], 201);
    }

    public function show(int $id): JsonResponse
    {
        $batch = Batch::query()
            ->with(['course:id,title', 'instructor:id,name,email', 'enrollments.student:id,name,email,avatar_url', 'liveClasses'])
            ->findOrFail($id);

        return response()->json(['data' => $batch]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $batch = Batch::query()->findOrFail($id);
        $validated = $request->validate([
            'course_id' => ['sometimes', 'integer', 'exists:courses,id'],
            'instructor_id' => ['sometimes', 'integer', 'exists:users,id'],
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'code' => ['sometimes', 'string', 'max:40', Rule::unique('batches', 'code')->ignore($batch->id)],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['nullable', 'date'],
            'schedule_summary' => ['nullable', 'string', 'max:255'],
            'max_students' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::in(['upcoming', 'active', 'completed', 'cancelled'])],
        ]);

        $batch->update($validated);
        AuditLogger::log('batch.updated', "Updated batch '{$batch->name}'", $batch, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => 'Batch updated.', 'data' => $batch->fresh(['course:id,title', 'instructor:id,name'])]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $batch = Batch::query()->findOrFail($id);
        $batch->delete();
        AuditLogger::log('batch.deleted', "Archived batch '{$batch->name}'", $batch, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'Batch deleted.']);
    }

    public function enrollStudent(Request $request, int $id): JsonResponse
    {
        $batch = Batch::query()->findOrFail($id);
        $validated = $request->validate(['student_id' => ['required', 'integer', 'exists:users,id']]);

        $enrollment = $this->enrollments->enrollStudent(
            (int) $validated['student_id'],
            (int) $batch->course_id,
            $batch->id,
            $request->user()->id,
        );

        return response()->json(['message' => 'Student added to batch.', 'data' => $enrollment], 201);
    }
}
