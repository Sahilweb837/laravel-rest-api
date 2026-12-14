<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function publicSettings(): JsonResponse
    {
        $settings = Setting::query()
            ->where('is_public', true)
            ->get()
            ->mapWithKeys(fn (Setting $s) => [$s->key => $s->value]);

        return response()->json(['data' => $settings]);
    }

    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['courses' => fn ($q) => $q->where('status', 'published')])
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $categories]);
    }

    public function courses(Request $request): JsonResponse
    {
        $query = Course::query()
            ->where('status', 'published')
            ->with(['category:id,name,slug,color', 'instructor:id,name,avatar_url,headline'])
            ->withCount(['lessons' => fn ($q) => $q->where('is_published', true), 'enrollments']);

        if ($search = $request->string('search')->toString()) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")
                ->orWhere('subtitle', 'like', "%{$search}%"));
        }

        if ($categoryId = $request->integer('category_id')) {
            $query->where('category_id', $categoryId);
        }

        if ($level = $request->string('level')->toString()) {
            $query->where('level', $level);
        }

        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        $courses = $query->orderByDesc('is_featured')->orderByDesc('id')->paginate($request->integer('per_page', 12));

        return response()->json($courses);
    }

    public function courseDetail(string $slug): JsonResponse
    {
        $course = Course::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->with([
                'category:id,name,slug,color',
                'instructor:id,name,avatar_url,headline,bio',
                'modules' => fn ($q) => $q->where('is_published', true)->orderBy('sort_order'),
                'modules.lessons' => fn ($q) => $q->where('is_published', true)->orderBy('sort_order')
                    ->select('id', 'course_id', 'module_id', 'title', 'slug', 'type', 'video_duration_seconds', 'is_free_preview', 'sort_order'),
                'reviews' => fn ($q) => $q->where('is_approved', true)->with('user:id,name,avatar_url')->latest(),
            ])
            ->withCount(['enrollments', 'lessons'])
            ->firstOrFail();

        return response()->json(['data' => $course]);
    }

    public function plans(): JsonResponse
    {
        $plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('price')->get();

        return response()->json(['data' => $plans]);
    }

    public function verifyCertificate(string $code): JsonResponse
    {
        $cert = Certificate::query()
            ->where('verification_code', $code)
            ->orWhere('certificate_number', $code)
            ->with(['student:id,name,email', 'course:id,title,slug'])
            ->first();

        if (! $cert) {
            return response()->json(['valid' => false, 'message' => 'Certificate not found.'], 404);
        }

        return response()->json([
            'valid' => $cert->status === 'issued',
            'data' => $cert,
        ]);
    }

    public function inquire(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'course_interest' => ['nullable', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $lead = \App\Models\CrmLead::query()->create([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
            'city' => $validated['city'] ?? null,
            'course_interest' => $validated['course_interest'] ?? 'General Tech Training',
            'notes' => $validated['notes'] ?? 'Inquiry submitted via Netcoder Homepage',
            'source' => 'website_homepage',
            'status' => 'new',
        ]);

        try {
            app(\App\Services\CampaignDispatchService::class)->triggerLeadAutomation($lead, 'auto_lead_created');
        } catch (\Throwable) {
            // Non-blocking if campaigns or mailers are not configured
        }

        return response()->json([
            'message' => 'Thank you for your inquiry! Our senior counselor will connect with you shortly with syllabus and batch details.',
            'data' => $lead,
        ], 201);
    }
}
