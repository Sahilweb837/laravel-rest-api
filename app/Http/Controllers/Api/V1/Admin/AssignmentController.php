<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssignmentController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $query = Assignment::query()
            ->with(['course:id,title', 'batch:id,name', 'instructor:id,name'])
            ->withCount('submissions')
            ->when($request->integer('course_id'), fn ($q, $c) => $q->where('course_id', $c))
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('search')->toString() !== '', fn ($q) => $q->where('title', 'like', '%'.$request->string('search')->toString().'%'))
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'lesson_id' => ['nullable', 'integer', 'exists:lessons,id'],
            'instructor_id' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'instructions' => ['nullable', 'string'],
            'attachment_url' => ['nullable', 'string', 'max:255'],
            'max_score' => ['nullable', 'numeric', 'min:1'],
            'passing_score' => ['nullable', 'numeric', 'min:0'],
            'due_at' => ['nullable', 'date'],
            'allow_late_submission' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in(['draft', 'published', 'closed'])],
        ]);

        $assignment = Assignment::query()->create([
            ...$validated,
            'max_score' => $validated['max_score'] ?? 100,
            'passing_score' => $validated['passing_score'] ?? 50,
            'status' => $validated['status'] ?? 'published',
        ]);

        AuditLogger::log('assignment.created', "Created assignment '{$assignment->title}'", $assignment, null, $assignment->toArray(), $request->user()->id, $request);

        return response()->json(['message' => 'Assignment created.', 'data' => $assignment->load(['course:id,title', 'instructor:id,name'])], 201);
    }

    public function show(int $id): JsonResponse
    {
        $assignment = Assignment::query()
            ->with(['course:id,title', 'batch:id,name', 'instructor:id,name', 'submissions.student:id,name,email'])
            ->findOrFail($id);

        return response()->json(['data' => $assignment]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $assignment = Assignment::query()->findOrFail($id);
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'instructions' => ['nullable', 'string'],
            'max_score' => ['sometimes', 'numeric', 'min:1'],
            'passing_score' => ['sometimes', 'numeric', 'min:0'],
            'due_at' => ['nullable', 'date'],
            'allow_late_submission' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'closed'])],
        ]);

        $assignment->update($validated);

        return response()->json(['message' => 'Assignment updated.', 'data' => $assignment->fresh()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $assignment = Assignment::query()->findOrFail($id);
        $assignment->delete();

        return response()->json(['message' => 'Assignment deleted.']);
    }

    public function submissions(int $id): JsonResponse
    {
        $submissions = AssignmentSubmission::query()
            ->where('assignment_id', $id)
            ->with(['student:id,name,email,avatar_url', 'grader:id,name'])
            ->latest('submitted_at')
            ->get();

        return response()->json(['data' => $submissions]);
    }

    public function gradeSubmission(Request $request, int $submissionId): JsonResponse
    {
        $submission = AssignmentSubmission::query()->with('assignment')->findOrFail($submissionId);
        $validated = $request->validate([
            'score' => ['required', 'numeric', 'min:0', 'max:'.$submission->assignment->max_score],
            'feedback' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', Rule::in(['graded', 'returned'])],
        ]);

        $submission->update([
            'score' => $validated['score'],
            'feedback' => $validated['feedback'] ?? null,
            'status' => $validated['status'] ?? 'graded',
            'graded_by' => $request->user()->id,
            'graded_at' => now(),
        ]);

        $this->notifications->sendToUser(
            $submission->student_id,
            'Assignment Graded',
            "Your submission for '{$submission->assignment->title}' received {$validated['score']}/{$submission->assignment->max_score}.",
            'assignment',
            '/assignments',
            ['assignment_id' => $submission->assignment_id],
            $request->user()->id,
        );

        AuditLogger::log('assignment.graded', "Graded submission #{$submission->id}", $submission, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => 'Submission graded.', 'data' => $submission->fresh(['student:id,name,email', 'grader:id,name'])]);
    }
}
