<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CertificateService
{
    public function issueForEnrollment(Enrollment $enrollment, ?int $actorId = null, ?string $grade = null, ?float $scorePercent = null): Certificate
    {
        return DB::transaction(function () use ($enrollment, $actorId, $grade, $scorePercent) {
            $existing = Certificate::query()
                ->where('user_id', $enrollment->user_id)
                ->where('course_id', $enrollment->course_id)
                ->where('status', 'issued')
                ->first();

            if ($existing) {
                return $existing;
            }

            $course = $enrollment->course;
            $cert = Certificate::query()->create([
                'user_id' => $enrollment->user_id,
                'course_id' => $enrollment->course_id,
                'enrollment_id' => $enrollment->id,
                'issued_by' => $actorId,
                'certificate_number' => 'FOC-'.now()->format('Y').'-'.Str::upper(Str::random(6)),
                'verification_code' => Str::upper(Str::random(12)),
                'title' => $course ? "Certificate of Completion — {$course->title}" : 'Certificate of Completion',
                'grade' => $grade ?? 'A',
                'score_percent' => $scorePercent ?? $enrollment->progress_percent,
                'issued_at' => now(),
                'status' => 'issued',
            ]);

            AuditLogger::log('certificate.issued', "Issued certificate {$cert->certificate_number}", $cert, null, $cert->toArray(), $actorId);

            return $cert->fresh(['student', 'course']);
        });
    }
}
