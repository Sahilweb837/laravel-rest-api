<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\QuestionBank;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QuestionBankController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = QuestionBank::query()
            ->with(['course:id,title', 'category:id,name', 'creator:id,name'])
            ->when($request->integer('course_id'), fn ($q, $c) => $q->where('course_id', $c))
            ->when($request->string('type')->toString() !== '', fn ($q) => $q->where('type', $request->string('type')->toString()))
            ->when($request->string('difficulty')->toString() !== '', fn ($q) => $q->where('difficulty', $request->string('difficulty')->toString()))
            ->when($request->string('search')->toString() !== '', fn ($q) => $q->where('question_text', 'like', '%'.$request->string('search')->toString().'%'))
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'type' => ['required', Rule::in(['mcq', 'multi_select', 'true_false', 'short_answer', 'essay'])],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
            'question_text' => ['required', 'string'],
            'options_json' => ['nullable', 'array'],
            'correct_answer_json' => ['nullable', 'array'],
            'explanation' => ['nullable', 'string'],
            'marks' => ['nullable', 'numeric', 'min:0.5'],
            'tags_json' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $question = QuestionBank::query()->create([
            ...$validated,
            'created_by' => $request->user()->id,
            'difficulty' => $validated['difficulty'] ?? 'medium',
            'marks' => $validated['marks'] ?? 1,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json(['message' => 'Question created.', 'data' => $question], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $question = QuestionBank::query()->findOrFail($id);
        $validated = $request->validate([
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'type' => ['sometimes', Rule::in(['mcq', 'multi_select', 'true_false', 'short_answer', 'essay'])],
            'difficulty' => ['sometimes', Rule::in(['easy', 'medium', 'hard'])],
            'question_text' => ['sometimes', 'required', 'string'],
            'options_json' => ['nullable', 'array'],
            'correct_answer_json' => ['nullable', 'array'],
            'explanation' => ['nullable', 'string'],
            'marks' => ['sometimes', 'numeric', 'min:0.5'],
            'tags_json' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $question->update($validated);

        return response()->json(['message' => 'Question updated.', 'data' => $question->fresh()]);
    }

    public function destroy(int $id): JsonResponse
    {
        QuestionBank::query()->findOrFail($id)->delete();

        return response()->json(['message' => 'Question deleted.']);
    }
}
