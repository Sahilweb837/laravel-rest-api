<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Category;
use App\Models\Course;
use App\Models\Exam;
use App\Models\QuestionBank;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LmsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_health_and_public_catalog_endpoints(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('api_version', 'v1');

        $this->getJson('/api/v1/catalog/courses')
            ->assertOk()
            ->assertJsonStructure(['data', 'current_page', 'total']);

        $this->getJson('/api/v1/certificates/verify/VER-FOC-9918A2')
            ->assertOk()
            ->assertJsonPath('valid', true);
    }

    public function test_authentication_and_rbac_enforcement(): void
    {
        $this->getJson('/api/v1/admin/dashboard')->assertStatus(401);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@focotech.io',
            'password' => 'Password@123',
        ]);

        $login->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'role', 'permissions']]);

        $student = User::query()->where('email', 'student@focotech.io')->firstOrFail();
        Sanctum::actingAs($student);

        $this->getJson('/api/v1/admin/dashboard')->assertStatus(403);
        $this->getJson('/api/v1/instructor/dashboard')->assertStatus(403);
        $this->getJson('/api/v1/student/dashboard')->assertOk();
    }

    public function test_admin_course_batch_enrollment_and_live_class_lifecycle(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@focotech.io')->firstOrFail();
        $instructor = User::query()->where('email', 'adam@focotech.io')->firstOrFail();
        $student = User::query()->where('email', 'liam@focotech.io')->firstOrFail();
        $category = Category::query()->firstOrFail();

        Sanctum::actingAs($superAdmin);

        $courseRes = $this->postJson('/api/v1/admin/courses', [
            'category_id' => $category->id,
            'instructor_id' => $instructor->id,
            'title' => 'Enterprise Next.js Systems',
            'price' => 120,
            'level' => 'advanced',
            'status' => 'published',
        ])->assertStatus(201);

        $courseId = $courseRes->json('data.id');

        $batchRes = $this->postJson('/api/v1/admin/batches', [
            'course_id' => $courseId,
            'instructor_id' => $instructor->id,
            'name' => 'Spring 2026 Enterprise Cohort',
            'start_date' => now()->toDateString(),
            'max_students' => 25,
            'status' => 'active',
        ])->assertStatus(201);

        $batchId = $batchRes->json('data.id');

        $this->postJson('/api/v1/admin/enrollments', [
            'user_id' => $student->id,
            'course_id' => $courseId,
            'batch_id' => $batchId,
        ])->assertStatus(201);

        $liveRes = $this->postJson('/api/v1/admin/live-classes', [
            'course_id' => $courseId,
            'batch_id' => $batchId,
            'instructor_id' => $instructor->id,
            'title' => 'Kickoff Architecture Session',
            'provider' => 'jitsi',
            'scheduled_at' => now()->addDays(2)->toDateTimeString(),
            'duration_minutes' => 90,
        ])->assertStatus(201);

        $liveId = $liveRes->json('data.id');
        $this->assertStringContainsString('meet.jit.si', $liveRes->json('data.meeting_url'));

        $this->postJson("/api/v1/admin/live-classes/{$liveId}/reschedule", [
            'scheduled_at' => now()->addDays(3)->toDateTimeString(),
            'duration_minutes' => 60,
        ])->assertOk()->assertJsonPath('data.status', 'rescheduled');

        $this->postJson("/api/v1/admin/live-classes/{$liveId}/reminder")
            ->assertOk()
            ->assertJsonPath('notified_count', 1);

        $this->postJson("/api/v1/admin/live-classes/{$liveId}/attendance", [
            'records' => [
                ['student_id' => $student->id, 'status' => 'present', 'duration_minutes' => 60],
            ],
        ])->assertOk();

        $this->postJson("/api/v1/admin/live-classes/{$liveId}/recording", [
            'recording_url' => 'https://cdn.focotech.local/recordings/session-1.mp4',
            'recording_duration_seconds' => 3600,
        ])->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_exam_attempt_auto_grading_and_coupon_checkout(): void
    {
        $student = User::query()->where('email', 'student@focotech.io')->firstOrFail();
        $course = Course::query()->where('slug', 'laravel-nextjs-saas-architecture')->firstOrFail();
        $admin = User::query()->where('email', 'admin@focotech.io')->firstOrFail();

        Sanctum::actingAs($student);

        $checkout = $this->postJson('/api/v1/student/checkout/course', [
            'course_id' => $course->id,
            'coupon_code' => 'WELCOME20',
            'payment_method' => 'card',
        ])->assertStatus(201);

        $this->assertEquals(89.0, (float) $checkout->json('data.subtotal_amount'));
        $this->assertEquals(17.8, (float) $checkout->json('data.discount_amount'));
        $this->assertEquals(71.2, (float) $checkout->json('data.total_amount'));

        // Student takes seeded exam after clearing max_attempts or creating a fresh exam
        Sanctum::actingAs($admin);
        $question = QuestionBank::query()->firstOrFail();
        $examRes = $this->postJson('/api/v1/admin/exams', [
            'course_id' => $course->id,
            'instructor_id' => $course->instructor_id,
            'title' => 'Final SaaS Architecture Exam',
            'duration_minutes' => 30,
            'total_marks' => 10,
            'passing_marks' => 5,
            'max_attempts' => 2,
            'status' => 'published',
            'question_ids' => [$question->id],
        ])->assertStatus(201);

        $examId = $examRes->json('data.id');

        Sanctum::actingAs($student);
        $start = $this->postJson("/api/v1/student/exams/{$examId}/start")->assertStatus(201);
        $attemptId = $start->json('data.attempt.id');

        $submit = $this->postJson("/api/v1/student/exam-attempts/{$attemptId}/submit", [
            'answers' => [(string) $question->id => $question->correct_answer_json[0]],
            'time_spent_seconds' => 120,
        ])->assertOk();

        $this->assertTrue((bool) $submit->json('data.is_passed'));
        $this->assertEquals(100.0, (float) $submit->json('data.percentage'));
    }

    public function test_secure_upload_audit_logs_and_admin_operations(): void
    {
        Storage::fake('public');
        $superAdmin = User::query()->where('email', 'superadmin@focotech.io')->firstOrFail();
        Sanctum::actingAs($superAdmin);

        $upload = $this->post('/api/v1/uploads', [
            'file' => UploadedFile::fake()->create('syllabus.pdf', 120, 'application/pdf'),
            'folder' => 'materials',
        ]);
        $upload->assertStatus(201)->assertJsonStructure(['data' => ['path', 'url', 'name']]);

        $this->postJson('/api/v1/admin/notifications/broadcast', [
            'target_role' => 'student',
            'title' => 'Maintenance Window',
            'message' => 'Scheduled upgrade on Sunday.',
        ])->assertStatus(201);

        $this->putJson('/api/v1/admin/settings', [
            'settings' => [
                ['key' => 'platform_name', 'value' => 'Focotech Enterprise LMS', 'group' => 'general', 'is_public' => true],
            ],
        ])->assertOk();

        $this->getJson('/api/v1/admin/audit-logs')
            ->assertOk()
            ->assertJsonStructure(['data']);

        $this->getJson('/api/v1/admin/reports')
            ->assertOk()
            ->assertJsonStructure(['data' => ['revenue_by_course', 'enrollment_by_status', 'attendance_stats']]);

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonStructure(['data' => ['kpis', 'admin_summary', 'active_course_cards', 'top_courses', 'weekly_activity']]);

        $this->getJson('/api/v1/admin/roles')
            ->assertOk()
            ->assertJsonStructure(['data' => ['roles', 'permissions']]);
    }

    public function test_instructor_and_student_portals_end_to_end(): void
    {
        $instructor = User::query()->where('email', 'adam@focotech.io')->firstOrFail();
        $student = User::query()->where('email', 'student@focotech.io')->firstOrFail();

        Sanctum::actingAs($instructor);
        $this->getJson('/api/v1/instructor/dashboard')->assertOk();
        $this->getJson('/api/v1/instructor/courses')->assertOk();
        $this->getJson('/api/v1/instructor/reports')->assertOk();

        $assignRes = $this->postJson('/api/v1/instructor/assignments', [
            'course_id' => Course::query()->where('instructor_id', $instructor->id)->firstOrFail()->id,
            'title' => 'Responsive Grid Challenge',
            'max_score' => 100,
            'passing_score' => 60,
        ])->assertStatus(201);

        $assignmentId = $assignRes->json('data.id');

        Sanctum::actingAs($student);
        $this->getJson('/api/v1/student/calendar')->assertOk();
        $this->getJson('/api/v1/student/certificates')->assertOk();
        $subRes = $this->postJson("/api/v1/student/assignments/{$assignmentId}/submit", [
            'submission_text' => 'Completed responsive grid implementation.',
        ])->assertStatus(201);

        $submissionId = $subRes->json('data.id');

        Sanctum::actingAs($instructor);
        $this->postJson("/api/v1/instructor/submissions/{$submissionId}/grade", [
            'score' => 92,
            'feedback' => 'Great structure and spacing.',
        ])->assertOk()->assertJsonPath('data.status', 'graded');
    }
}
