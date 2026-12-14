<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\AuditLogger;
use App\Services\ExamGradingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExamController extends Controller
{
    public function __construct(private readonly ExamGradingService $grading) {}

    public function index(Request $request): JsonResponse
    {
        $query = Exam::query()
            ->with(['course:id,title', 'batch:id,name', 'instructor:id,name'])
            ->withCount(['questions', 'attempts'])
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
            'instructor_id' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'instructions' => ['nullable', 'string'],
            'duration_minutes' => ['nullable', 'integer', 'min:5'],
            'total_marks' => ['nullable', 'numeric', 'min:1'],
            'passing_marks' => ['nullable', 'numeric', 'min:0'],
            'max_attempts' => ['nullable', 'integer', 'min:1'],
            'shuffle_questions' => ['nullable', 'boolean'],
            'show_results_immediately' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(['draft', 'published', 'archived'])],
            'question_ids' => ['nullable', 'array'],
            'question_ids.*' => ['integer', 'exists:question_bank,id'],
        ]);

        $exam = Exam::query()->create([
            ...collect($validated)->except('question_ids')->toArray(),
            'duration_minutes' => $validated['duration_minutes'] ?? 60,
            'total_marks' => $validated['total_marks'] ?? 100,
            'passing_marks' => $validated['passing_marks'] ?? 50,
            'max_attempts' => $validated['max_attempts'] ?? 1,
            'status' => $validated['status'] ?? 'draft',
        ]);

        if (! empty($validated['question_ids'])) {
            $sync = [];
            foreach ($validated['question_ids'] as $idx => $qid) {
                $sync[$qid] = ['marks' => 10, 'sort_order' => $idx + 1];
            }
            $exam->questions()->sync($sync);
        }

        AuditLogger::log('exam.created', "Created exam '{$exam->title}'", $exam, null, $exam->toArray(), $request->user()->id, $request);

        return response()->json(['message' => 'Exam created.', 'data' => $exam->load(['course:id,title', 'questions'])], 201);
    }

    public function show(int $id): JsonResponse
    {
        $exam = Exam::query()
            ->with(['course:id,title', 'batch:id,name', 'instructor:id,name', 'questions', 'attempts.student:id,name,email'])
            ->findOrFail($id);

        return response()->json(['data' => $exam]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $exam = Exam::query()->findOrFail($id);
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'duration_minutes' => ['sometimes', 'integer', 'min:5'],
            'total_marks' => ['sometimes', 'numeric', 'min:1'],
            'passing_marks' => ['sometimes', 'numeric', 'min:0'],
            'max_attempts' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $exam->update($validated);

        return response()->json(['message' => 'Exam updated.', 'data' => $exam->fresh()]);
    }

    public function syncQuestions(Request $request, int $id): JsonResponse
    {
        $exam = Exam::query()->findOrFail($id);
        $validated = $request->validate([
            'questions' => ['required', 'array'],
            'questions.*.question_id' => ['required', 'integer', 'exists:question_bank,id'],
            'questions.*.marks' => ['required', 'numeric', 'min:0.5'],
            'questions.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $sync = [];
        $totalMarks = 0;
        foreach ($validated['questions'] as $idx => $item) {
            $sync[$item['question_id']] = [
                'marks' => $item['marks'],
                'sort_order' => $item['sort_order'] ?? ($idx + 1),
            ];
            $totalMarks += (float) $item['marks'];
        }

        $exam->questions()->sync($sync);
        $exam->update(['total_marks' => $totalMarks > 0 ? $totalMarks : $exam->total_marks]);

        return response()->json(['message' => 'Exam questions updated.', 'data' => $exam->fresh('questions')]);
    }

    public function results(Request $request): JsonResponse
    {
        $query = ExamAttempt::query()
            ->with(['exam:id,title,course_id,passing_marks', 'exam.course:id,title', 'student:id,name,email'])
            ->when($request->integer('exam_id'), fn ($q, $e) => $q->where('exam_id', $e))
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = $request->string('search')->toString();
                $q->whereHas('student', fn ($u) => $u->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"));
            })
            ->latest('submitted_at');

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function gradeAttempt(Request $request, int $attemptId): JsonResponse
    {
        $attempt = ExamAttempt::query()->with('exam')->findOrFail($attemptId);
        $validated = $request->validate([
            'obtained_marks' => ['required', 'numeric', 'min:0', 'max:'.$attempt->total_marks],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'publish' => ['nullable', 'boolean'],
        ]);

        $updated = $this->grading->manualGrade(
            $attempt,
            (float) $validated['obtained_marks'],
            $validated['remarks'] ?? null,
            (bool) ($validated['publish'] ?? true),
            $request->user()->id,
        );

        return response()->json(['message' => 'Exam result graded.', 'data' => $updated]);
    }

    public function destroy(int $id): JsonResponse
    {
        Exam::query()->findOrFail($id)->delete();

        return response()->json(['message' => 'Exam deleted.']);
    }
}
