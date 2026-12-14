<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Services\AuditLogger;
use App\Services\CertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
    public function __construct(private readonly CertificateService $certificates) {}

    public function index(Request $request): JsonResponse
    {
        $query = Certificate::query()
            ->with(['student:id,name,email', 'course:id,title', 'issuer:id,name'])
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = $request->string('search')->toString();
                $q->where('certificate_number', 'like', "%{$s}%")
                    ->orWhere('verification_code', 'like', "%{$s}%")
                    ->orWhereHas('student', fn ($u) => $u->where('name', 'like', "%{$s}%"));
            })
            ->latest('issued_at');

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function issue(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'grade' => ['nullable', 'string', 'max:24'],
            'score_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $enrollment = Enrollment::query()->firstOrCreate(
            ['user_id' => $validated['user_id'], 'course_id' => $validated['course_id']],
            ['enrolled_by' => $request->user()->id, 'status' => 'completed', 'progress_percent' => 100, 'completed_at' => now()]
        );

        $cert = $this->certificates->issueForEnrollment(
            $enrollment,
            $request->user()->id,
            $validated['grade'] ?? null,
            isset($validated['score_percent']) ? (float) $validated['score_percent'] : null,
        );

        return response()->json(['message' => 'Certificate issued.', 'data' => $cert], 201);
    }

    public function revoke(Request $request, int $id): JsonResponse
    {
        $cert = Certificate::query()->findOrFail($id);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $cert->update([
            'status' => 'revoked',
            'revoked_reason' => $validated['reason'] ?? 'Revoked by administrator',
        ]);

        AuditLogger::log('certificate.revoked', "Revoked certificate {$cert->certificate_number}", $cert, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => 'Certificate revoked.', 'data' => $cert->fresh()]);
    }
}
