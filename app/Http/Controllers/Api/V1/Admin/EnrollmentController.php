<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Services\AuditLogger;
use App\Services\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EnrollmentController extends Controller
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    public function index(Request $request): JsonResponse
    {
        $query = Enrollment::query()
            ->with(['student:id,name,email,avatar_url', 'course:id,title,slug', 'batch:id,name,code'])
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->integer('course_id'), fn ($q, $c) => $q->where('course_id', $c))
            ->when($request->integer('batch_id'), fn ($q, $b) => $q->where('batch_id', $b))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = $request->string('search')->toString();
                $q->whereHas('student', fn ($u) => $u->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"))
                    ->orWhereHas('course', fn ($c) => $c->where('title', 'like', "%{$s}%"));
            })
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
        ]);

        $enrollment = $this->enrollments->enrollStudent(
            (int) $validated['user_id'],
            (int) $validated['course_id'],
            $validated['batch_id'] ?? null,
            $request->user()->id,
        );

        return response()->json(['message' => 'Student enrolled successfully.', 'data' => $enrollment], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $enrollment = Enrollment::query()->findOrFail($id);
        $validated = $request->validate([
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'status' => ['sometimes', Rule::in(['active', 'completed', 'paused', 'cancelled'])],
            'progress_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
        ]);

        if (($validated['status'] ?? null) === 'completed' && ! $enrollment->completed_at) {
            $validated['completed_at'] = now();
        }

        $enrollment->update($validated);
        AuditLogger::log('enrollment.updated', "Updated enrollment #{$enrollment->id}", $enrollment, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => 'Enrollment updated.', 'data' => $enrollment->fresh(['student:id,name,email', 'course:id,title', 'batch:id,name'])]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $enrollment = Enrollment::query()->findOrFail($id);
        $enrollment->delete();
        AuditLogger::log('enrollment.deleted', "Removed enrollment #{$id}", $enrollment, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'Enrollment removed.']);
    }
}
