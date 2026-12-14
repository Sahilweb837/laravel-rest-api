<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamAttempt;
use Illuminate\Support\Facades\DB;

class ExamGradingService
{
    public function submitAndGrade(ExamAttempt $attempt, array $answers, int $timeSpentSeconds): ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $answers, $timeSpentSeconds) {
            /** @var Exam $exam */
            $exam = $attempt->exam()->with('questions')->firstOrFail();
            $obtained = 0.0;
            $totalMarks = 0.0;
            $needsManualReview = false;

            foreach ($exam->questions as $question) {
                $qMarks = (float) ($question->pivot->marks ?? $question->marks);
                $totalMarks += $qMarks;

                $submitted = $answers[(string) $question->id] ?? $answers[$question->id] ?? null;
                $correct = $question->correct_answer_json;

                if (in_array($question->type, ['mcq', 'true_false'], true)) {
                    $expected = is_array($correct) ? ($correct[0] ?? null) : $correct;
                    if ($submitted !== null && strcasecmp((string) $submitted, (string) $expected) === 0) {
                        $obtained += $qMarks;
                    }
                } elseif ($question->type === 'multi_select') {
                    $expectedArr = collect(is_array($correct) ? $correct : [$correct])->map(fn ($v) => (string) $v)->sort()->values()->all();
                    $submittedArr = collect(is_array($submitted) ? $submitted : [$submitted])->filter(fn ($v) => $v !== null)->map(fn ($v) => (string) $v)->sort()->values()->all();
                    if ($expectedArr === $submittedArr && ! empty($expectedArr)) {
                        $obtained += $qMarks;
                    }
                } else {
                    $needsManualReview = true;
                }
            }

            if ($totalMarks <= 0) {
                $totalMarks = (float) $exam->total_marks;
            }

            $percentage = $totalMarks > 0 ? round(($obtained / $totalMarks) * 100, 2) : 0.0;
            $isPassed = $obtained >= (float) $exam->passing_marks;
            $grade = $this->calculateGrade($percentage);

            $attempt->update([
                'answers_json' => $answers,
                'submitted_at' => now(),
                'time_spent_seconds' => $timeSpentSeconds,
                'obtained_marks' => $obtained,
                'total_marks' => $totalMarks,
                'percentage' => $percentage,
                'grade' => $grade,
                'is_passed' => $isPassed,
                'status' => $needsManualReview ? 'submitted' : ($exam->show_results_immediately ? 'published' : 'graded'),
            ]);

            return $attempt->fresh(['exam', 'student']);
        });
    }

    public function manualGrade(ExamAttempt $attempt, float $obtainedMarks, ?string $remarks, bool $publish, int $graderId): ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $obtainedMarks, $remarks, $publish, $graderId) {
            $totalMarks = max(1.0, (float) $attempt->total_marks);
            $percentage = round(($obtainedMarks / $totalMarks) * 100, 2);
            $isPassed = $obtainedMarks >= (float) $attempt->exam->passing_marks;

            $attempt->update([
                'obtained_marks' => $obtainedMarks,
                'percentage' => $percentage,
                'grade' => $this->calculateGrade($percentage),
                'is_passed' => $isPassed,
                'status' => $publish ? 'published' : 'graded',
                'graded_by' => $graderId,
                'remarks' => $remarks,
            ]);

            AuditLogger::log('exam_attempt.graded', "Graded exam attempt #{$attempt->id}", $attempt, null, $attempt->toArray(), $graderId);

            return $attempt->fresh(['exam', 'student']);
        });
    }

    public function calculateGrade(float $percentage): string
    {
        return match (true) {
            $percentage >= 90 => 'A+',
            $percentage >= 80 => 'A',
            $percentage >= 70 => 'B',
            $percentage >= 60 => 'C',
            $percentage >= 50 => 'D',
            default => 'F',
        };
    }
}
