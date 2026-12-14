<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\StudyMaterial;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Course::query()
            ->with(['category:id,name,color', 'instructor:id,name,email'])
            ->withCount(['modules', 'lessons', 'enrollments', 'batches'])
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->integer('category_id'), fn ($q, $catId) => $q->where('category_id', $catId))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = $request->string('search')->toString();
                $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('subtitle', 'like', "%{$s}%"));
            })
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'instructor_id' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:220', 'unique:courses,slug'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'thumbnail_url' => ['nullable', 'string', 'max:255'],
            'preview_video_url' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'language' => ['nullable', 'string', 'max:40'],
            'price' => ['required', 'numeric', 'min:0'],
            'discount_price' => ['nullable', 'numeric', 'min:0'],
            'duration_minutes' => ['nullable', 'integer', 'min:0'],
            'is_featured' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in(['draft', 'published', 'archived'])],
        ]);

        $slug = $validated['slug'] ?? Str::slug($validated['title']);
        if (Course::query()->where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        $status = $validated['status'] ?? 'draft';
        $course = Course::query()->create([
            ...$validated,
            'slug' => $slug,
            'level' => $validated['level'] ?? 'beginner',
            'language' => $validated['language'] ?? 'English',
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
        ]);

        AuditLogger::log('course.created', "Created course '{$course->title}'", $course, null, $course->toArray(), $request->user()->id, $request);

        return response()->json(['message' => 'Course created.', 'data' => $course->load(['category', 'instructor:id,name,email'])], 201);
    }

    public function show(int $id): JsonResponse
    {
        $course = Course::query()
            ->with([
                'category',
                'instructor:id,name,email,headline',
                'modules.lessons',
                'studyMaterials',
                'batches',
            ])
            ->withCount(['enrollments', 'lessons', 'liveClasses'])
            ->findOrFail($id);

        return response()->json(['data' => $course]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);

        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'instructor_id' => ['sometimes', 'integer', 'exists:users,id'],
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'thumbnail_url' => ['nullable', 'string', 'max:255'],
            'preview_video_url' => ['nullable', 'string', 'max:255'],
            'level' => ['sometimes', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'language' => ['sometimes', 'string', 'max:40'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'discount_price' => ['nullable', 'numeric', 'min:0'],
            'duration_minutes' => ['sometimes', 'integer', 'min:0'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
        ]);

        if (($validated['status'] ?? null) === 'published' && ! $course->published_at) {
            $validated['published_at'] = now();
        }

        $course->update($validated);
        AuditLogger::log('course.updated', "Updated course '{$course->title}'", $course, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => 'Course updated.', 'data' => $course->fresh(['category', 'instructor:id,name,email'])]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);
        $course->delete();
        AuditLogger::log('course.deleted', "Archived course '{$course->title}'", $course, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'Course archived.']);
    }

    public function storeModule(Request $request, int $courseId): JsonResponse
    {
        $course = Course::query()->findOrFail($courseId);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $module = CourseModule::query()->create([
            'course_id' => $course->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'sort_order' => $validated['sort_order'] ?? ($course->modules()->count() + 1),
            'is_published' => $validated['is_published'] ?? true,
        ]);

        return response()->json(['data' => $module], 201);
    }

    public function storeLesson(Request $request, int $courseId): JsonResponse
    {
        $course = Course::query()->findOrFail($courseId);
        $validated = $request->validate([
            'module_id' => ['required', 'integer', 'exists:course_modules,id'],
            'title' => ['required', 'string', 'max:200'],
            'type' => ['nullable', Rule::in(['video', 'article', 'quiz', 'resource', 'live'])],
            'video_url' => ['nullable', 'string', 'max:255'],
            'video_duration_seconds' => ['nullable', 'integer', 'min:0'],
            'content' => ['nullable', 'string'],
            'attachment_url' => ['nullable', 'string', 'max:255'],
            'is_free_preview' => ['nullable', 'boolean'],
            'is_published' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $lesson = Lesson::query()->create([
            ...$validated,
            'course_id' => $course->id,
            'slug' => Str::slug($validated['title']).'-'.Str::lower(Str::random(4)),
            'type' => $validated['type'] ?? 'video',
            'sort_order' => $validated['sort_order'] ?? ($course->lessons()->count() + 1),
        ]);

        return response()->json(['data' => $lesson], 201);
    }

    public function storeMaterial(Request $request, int $courseId): JsonResponse
    {
        $course = Course::query()->findOrFail($courseId);
        $validated = $request->validate([
            'lesson_id' => ['nullable', 'integer', 'exists:lessons,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'file_path' => ['required', 'string', 'max:255'],
            'file_name' => ['required', 'string', 'max:255'],
            'file_type' => ['nullable', 'string', 'max:64'],
            'file_size' => ['nullable', 'integer', 'min:0'],
            'is_public' => ['nullable', 'boolean'],
        ]);

        $material = StudyMaterial::query()->create([
            ...$validated,
            'course_id' => $course->id,
            'uploaded_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $material], 201);
    }
}
