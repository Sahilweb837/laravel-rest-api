<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\CourseReview;
use App\Models\CrmLead;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LiveClass;
use App\Models\Message;
use App\Models\Payment;
use App\Models\QuestionBank;
use App\Models\Setting;
use App\Models\StudyMaterial;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Services\OfficeSchemaService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class LmsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $netcoderPass = Hash::make('123');

        User::query()->updateOrCreate(
            ['email' => 'admin@netcoder.in'],
            [
                'name' => 'Netcoder Admin',
                'password' => $netcoderPass,
                'role' => 'admin',
                'headline' => 'Netcoder Platform Administrator',
                'status' => 'active',
                'email_verified_at' => now(),
                'last_active_at' => now(),
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'superadmin@netcoder.in'],
            [
                'name' => 'Netcoder Super Admin',
                'password' => $netcoderPass,
                'role' => 'super_admin',
                'headline' => 'Netcoder Super Administrator',
                'status' => 'active',
                'email_verified_at' => now(),
                'last_active_at' => now(),
            ]
        );

        CrmLead::seedDefaultsIfEmpty();
        OfficeSchemaService::seedDefaultsIfEmpty();

        if (User::query()->where('email', 'superadmin@focotech.io')->exists()) {
            return;
        }

        $password = Hash::make('Password@123');

        $superAdmin = User::query()->create([
            'name' => 'Alex Morgan',
            'email' => 'superadmin@focotech.io',
            'password' => $password,
            'role' => 'super_admin',
            'phone' => '+1-555-0101',
            'headline' => 'Platform Architect & Super Admin',
            'bio' => 'Overseeing Focotech LMS infrastructure, compliance, and academic operations.',
            'status' => 'active',
            'streak_days' => 54,
            'points' => 1420,
            'goals_in_month' => 12,
            'last_active_at' => now(),
            'email_verified_at' => now(),
        ]);

        $admin = User::query()->create([
            'name' => 'Elena Vance',
            'email' => 'admin@focotech.io',
            'password' => $password,
            'role' => 'admin',
            'phone' => '+1-555-0102',
            'headline' => 'Academic Operations Lead',
            'bio' => 'Managing cohorts, instructors, enrollments, and student support.',
            'status' => 'active',
            'streak_days' => 32,
            'points' => 980,
            'goals_in_month' => 8,
            'last_active_at' => now(),
            'email_verified_at' => now(),
        ]);

        $adam = User::query()->create([
            'name' => 'Adam Smith',
            'email' => 'adam@focotech.io',
            'password' => $password,
            'role' => 'instructor',
            'phone' => '+1-555-0110',
            'headline' => 'Principal Product & Webflow Designer',
            'bio' => '10+ years building interactive design systems and Webflow experiences.',
            'status' => 'active',
            'streak_days' => 28,
            'points' => 890,
            'goals_in_month' => 5,
            'last_active_at' => now(),
            'email_verified_at' => now(),
        ]);

        $scott = User::query()->create([
            'name' => 'Scott Warden',
            'email' => 'scott@focotech.io',
            'password' => $password,
            'role' => 'instructor',
            'phone' => '+1-555-0111',
            'headline' => 'Design Systems Strategist',
            'bio' => 'Teaching design architecture, Figma tokens, and UX leadership.',
            'status' => 'active',
            'streak_days' => 21,
            'points' => 760,
            'goals_in_month' => 4,
            'last_active_at' => now(),
            'email_verified_at' => now(),
        ]);

        $priya = User::query()->create([
            'name' => 'Priya Nair',
            'email' => 'priya@focotech.io',
            'password' => $password,
            'role' => 'instructor',
            'phone' => '+1-555-0112',
            'headline' => 'Full-Stack Architect (Next.js & Laravel)',
            'bio' => 'Staff engineer mentoring cohorts in TypeScript, Laravel, and distributed MySQL.',
            'status' => 'active',
            'streak_days' => 41,
            'points' => 1120,
            'goals_in_month' => 7,
            'last_active_at' => now(),
            'email_verified_at' => now(),
        ]);

        $studentPrimary = User::query()->create([
            'name' => 'Brooklyn Simmons',
            'email' => 'student@focotech.io',
            'password' => $password,
            'role' => 'student',
            'phone' => '+1-555-0201',
            'headline' => 'UI/UX Designer & Developer',
            'bio' => 'Building modern product interfaces and full-stack web apps.',
            'status' => 'active',
            'streak_days' => 54,
            'points' => 876,
            'goals_in_month' => 6,
            'last_active_at' => now(),
            'email_verified_at' => now(),
        ]);

        $extraStudents = collect([
            ['name' => 'Liam Carter', 'email' => 'liam@focotech.io', 'headline' => 'Frontend Engineer', 'streak_days' => 19, 'points' => 640],
            ['name' => 'Sophia Patel', 'email' => 'sophia@focotech.io', 'headline' => 'Product Designer', 'streak_days' => 37, 'points' => 920],
            ['name' => 'Noah Kim', 'email' => 'noah@focotech.io', 'headline' => 'Full-Stack Fellow', 'streak_days' => 14, 'points' => 510],
            ['name' => 'Maya Lin', 'email' => 'maya@focotech.io', 'headline' => 'UX Researcher', 'streak_days' => 26, 'points' => 780],
            ['name' => 'Ethan Brooks', 'email' => 'ethan@focotech.io', 'headline' => 'Laravel Developer', 'streak_days' => 9, 'points' => 430],
        ])->map(fn ($s) => User::query()->create([
            ...$s,
            'password' => $password,
            'role' => 'student',
            'status' => 'active',
            'goals_in_month' => 4,
            'last_active_at' => now()->subHours(rand(1, 36)),
            'email_verified_at' => now(),
        ]));

        $allStudents = collect([$studentPrimary])->merge($extraStudents);

        // Categories
        $catDesign = Category::query()->create([
            'name' => 'Design',
            'slug' => 'design',
            'description' => 'UI/UX design, design systems, prototyping, and visual craft.',
            'icon' => 'palette',
            'color' => '#FF6A2B',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $catDev = Category::query()->create([
            'name' => 'Development',
            'slug' => 'development',
            'description' => 'Modern web engineering, Next.js, TypeScript, Laravel, and APIs.',
            'icon' => 'code',
            'color' => '#FB923C',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $catProduct = Category::query()->create([
            'name' => 'Product & Strategy',
            'slug' => 'product-strategy',
            'description' => 'UX strategy, product discovery, and systems thinking.',
            'icon' => 'layers',
            'color' => '#F97316',
            'is_active' => true,
            'sort_order' => 3,
        ]);

        $catCloud = Category::query()->create([
            'name' => 'Cloud & DevOps',
            'slug' => 'cloud-devops',
            'description' => 'Deployment pipelines, MySQL scaling, Docker, and cloud architecture.',
            'icon' => 'server',
            'color' => '#EA580C',
            'is_active' => true,
            'sort_order' => 4,
        ]);

        // Courses
        $courseSpecs = [
            [
                'category_id' => $catDesign->id,
                'instructor_id' => $adam->id,
                'title' => 'Advance UI/UX Design',
                'slug' => 'advance-ui-ux-design',
                'subtitle' => 'Master modern visual hierarchy, Figma variables, and interactive prototypes.',
                'price' => 79.00,
                'discount_price' => 49.00,
                'level' => 'intermediate',
                'duration_minutes' => 480,
                'is_featured' => true,
                'rating_avg' => 4.90,
                'rating_count' => 128,
            ],
            [
                'category_id' => $catDev->id,
                'instructor_id' => $priya->id,
                'title' => 'Basic Web Development',
                'slug' => 'basic-web-development',
                'subtitle' => 'Build responsive full-stack web applications with HTML, CSS, TypeScript & Laravel.',
                'price' => 59.00,
                'discount_price' => 39.00,
                'level' => 'beginner',
                'duration_minutes' => 540,
                'is_featured' => true,
                'rating_avg' => 4.80,
                'rating_count' => 215,
            ],
            [
                'category_id' => $catDesign->id,
                'instructor_id' => $adam->id,
                'title' => 'Webflow Tutorial: Build Your First Portfolio Website In a Minute',
                'slug' => 'webflow-portfolio-website',
                'subtitle' => 'Rapidly design, animate, and publish portfolio sites in Webflow.',
                'price' => 24.99,
                'discount_price' => 12.99,
                'level' => 'beginner',
                'duration_minutes' => 190,
                'is_featured' => true,
                'rating_avg' => 4.70,
                'rating_count' => 32,
            ],
            [
                'category_id' => $catProduct->id,
                'instructor_id' => $scott->id,
                'title' => 'Basic To Advance Design System With UX Strategies',
                'slug' => 'design-system-ux-strategies',
                'subtitle' => 'Architect scalable token libraries, component kits, and UX governance.',
                'price' => 69.00,
                'discount_price' => 49.99,
                'level' => 'advanced',
                'duration_minutes' => 420,
                'is_featured' => true,
                'rating_avg' => 4.70,
                'rating_count' => 540,
            ],
            [
                'category_id' => $catCloud->id,
                'instructor_id' => $priya->id,
                'title' => 'Production Laravel APIs & Next.js SaaS Architecture',
                'slug' => 'laravel-nextjs-saas-architecture',
                'subtitle' => 'End-to-end REST APIs, Sanctum auth, MySQL optimization, and App Router.',
                'price' => 129.00,
                'discount_price' => 89.00,
                'level' => 'advanced',
                'duration_minutes' => 660,
                'is_featured' => false,
                'rating_avg' => 4.95,
                'rating_count' => 88,
            ],
        ];

        $courses = collect();
        $allLessons = collect();

        foreach ($courseSpecs as $idx => $spec) {
            $course = Course::query()->create([
                ...$spec,
                'description' => $spec['subtitle'].' Includes live workshops, hands-on assignments, assessments, and verified certification.',
                'thumbnail_url' => null,
                'preview_video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerBlazes.mp4',
                'language' => 'English',
                'status' => 'published',
                'published_at' => now()->subDays(30 - $idx * 4),
            ]);
            $courses->push($course);

            $m1 = CourseModule::query()->create([
                'course_id' => $course->id,
                'title' => 'Module 1: Foundations & Core Concepts',
                'description' => 'Core architectural principles and setup.',
                'sort_order' => 1,
                'is_published' => true,
            ]);
            $m2 = CourseModule::query()->create([
                'course_id' => $course->id,
                'title' => 'Module 2: Applied Production Workshop',
                'description' => 'Real-world case studies and live walkthroughs.',
                'sort_order' => 2,
                'is_published' => true,
            ]);

            foreach ([$m1, $m2] as $mIdx => $module) {
                for ($l = 1; $l <= 3; $l++) {
                    $lesson = Lesson::query()->create([
                        'course_id' => $course->id,
                        'module_id' => $module->id,
                        'title' => "Lesson ".($mIdx * 3 + $l).": {$course->title} Part ".($mIdx * 3 + $l),
                        'slug' => "{$course->slug}-lesson-".($mIdx * 3 + $l),
                        'type' => $l === 3 && $mIdx === 1 ? 'article' : 'video',
                        'video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerEscapes.mp4',
                        'video_duration_seconds' => 420 + ($l * 90),
                        'content' => 'Comprehensive lesson notes, reference architecture, and practice checklists.',
                        'is_free_preview' => $mIdx === 0 && $l === 1,
                        'is_published' => true,
                        'sort_order' => $mIdx * 3 + $l,
                    ]);
                    $allLessons->push($lesson);
                }
            }

            StudyMaterial::query()->create([
                'course_id' => $course->id,
                'lesson_id' => $allLessons->where('course_id', $course->id)->first()?->id,
                'uploaded_by' => $course->instructor_id,
                'title' => "{$course->title} — Workbook & Slides",
                'description' => 'Downloadable study handbook and reference templates.',
                'file_path' => "materials/{$course->slug}-handbook.pdf",
                'file_name' => "{$course->slug}-handbook.pdf",
                'file_type' => 'application/pdf',
                'file_size' => 1843200,
                'download_count' => rand(18, 95),
                'is_public' => false,
            ]);

            CourseReview::query()->create([
                'course_id' => $course->id,
                'user_id' => $studentPrimary->id,
                'rating' => 5,
                'review_text' => 'Clear, practical structure with awesome live feedback sessions.',
                'is_approved' => true,
            ]);
        }

        // Batches
        $batch1 = Batch::query()->create([
            'course_id' => $courses[0]->id,
            'instructor_id' => $adam->id,
            'name' => 'UI/UX Cohort — Fall 2026',
            'code' => 'UIUX-2026-A',
            'start_date' => now()->subDays(14)->toDateString(),
            'end_date' => now()->addDays(46)->toDateString(),
            'schedule_summary' => 'Mon / Wed / Fri · 6:00 PM UTC',
            'max_students' => 40,
            'status' => 'active',
        ]);

        $batch2 = Batch::query()->create([
            'course_id' => $courses[1]->id,
            'instructor_id' => $priya->id,
            'name' => 'Web Dev Bootcamp — Cohort 04',
            'code' => 'WEBDEV-2026-04',
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->addDays(53)->toDateString(),
            'schedule_summary' => 'Tue / Thu · 5:00 PM UTC',
            'max_students' => 50,
            'status' => 'active',
        ]);

        $batch3 = Batch::query()->create([
            'course_id' => $courses[4]->id,
            'instructor_id' => $priya->id,
            'name' => 'Laravel & Next.js Pro Cohort',
            'code' => 'SAAS-2026-01',
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(65)->toDateString(),
            'schedule_summary' => 'Sat / Sun · 4:00 PM UTC',
            'max_students' => 30,
            'status' => 'upcoming',
        ]);

        // Enrollments + Lesson Progress
        $enrollments = collect();
        foreach ($allStudents as $sIdx => $student) {
            foreach ($courses->take(3) as $cIdx => $course) {
                $courseLessons = $allLessons->where('course_id', $course->id)->values();
                $completedCount = ($sIdx === 0 && $cIdx < 2) ? 3 : rand(1, 6);
                $isCompleted = $completedCount >= $courseLessons->count();

                $enrollment = Enrollment::query()->create([
                    'user_id' => $student->id,
                    'course_id' => $course->id,
                    'batch_id' => $cIdx === 0 ? $batch1->id : ($cIdx === 1 ? $batch2->id : null),
                    'enrolled_by' => $admin->id,
                    'status' => $isCompleted ? 'completed' : 'active',
                    'progress_percent' => round(($completedCount / max(1, $courseLessons->count())) * 100, 2),
                    'completed_lessons_count' => $completedCount,
                    'total_watch_seconds' => $completedCount * 540,
                    'enrolled_at' => now()->subDays(20 - $sIdx * 2),
                    'completed_at' => $isCompleted ? now()->subDays(2) : null,
                ]);
                $enrollments->push($enrollment);

                foreach ($courseLessons->take($completedCount) as $lesson) {
                    LessonProgress::query()->create([
                        'enrollment_id' => $enrollment->id,
                        'user_id' => $student->id,
                        'lesson_id' => $lesson->id,
                        'watched_seconds' => $lesson->video_duration_seconds,
                        'is_completed' => true,
                        'last_watched_at' => now()->subDays(rand(0, 5)),
                    ]);
                }
            }
        }

        // Live Classes
        $live1 = LiveClass::query()->create([
            'course_id' => $courses[0]->id,
            'batch_id' => $batch1->id,
            'instructor_id' => $adam->id,
            'created_by' => $admin->id,
            'title' => 'Interactive Figma Tokens & Auto Layout Critique',
            'description' => 'Live design teardown and responsive layout Q&A.',
            'provider' => 'jitsi',
            'meeting_id' => 'focotech-uiux-critique-01',
            'meeting_url' => 'https://meet.jit.si/focotech-uiux-critique-01',
            'host_url' => 'https://meet.jit.si/focotech-uiux-critique-01#host',
            'passcode' => '482910',
            'scheduled_at' => now()->addHours(4),
            'duration_minutes' => 90,
            'ends_at' => now()->addHours(5)->addMinutes(30),
            'status' => 'scheduled',
        ]);

        $live2 = LiveClass::query()->create([
            'course_id' => $courses[1]->id,
            'batch_id' => $batch2->id,
            'instructor_id' => $priya->id,
            'created_by' => $priya->id,
            'title' => 'REST API Contracts & Sanctum Auth Deep Dive',
            'description' => 'Hands-on session connecting Next.js App Router to Laravel API.',
            'provider' => 'zoom',
            'meeting_id' => '84920194822',
            'meeting_url' => 'https://zoom.us/j/84920194822',
            'host_url' => 'https://zoom.us/s/84920194822',
            'passcode' => '910284',
            'scheduled_at' => now()->addDays(1)->setTime(17, 0),
            'duration_minutes' => 60,
            'ends_at' => now()->addDays(1)->setTime(18, 0),
            'status' => 'scheduled',
        ]);

        $livePast = LiveClass::query()->create([
            'course_id' => $courses[0]->id,
            'batch_id' => $batch1->id,
            'instructor_id' => $adam->id,
            'created_by' => $admin->id,
            'title' => 'Week 1 Orientation & Design Heuristics',
            'description' => 'Kickoff workshop and cohort guidelines.',
            'provider' => 'google_meet',
            'meeting_id' => 'foco-tech-live',
            'meeting_url' => 'https://meet.google.com/foco-tech-live',
            'scheduled_at' => now()->subDays(3),
            'duration_minutes' => 75,
            'ends_at' => now()->subDays(3)->addMinutes(75),
            'status' => 'completed',
            'recording_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/BigBuckBunny.mp4',
            'recording_duration_seconds' => 4500,
        ]);

        // Attendance
        foreach ($allStudents as $idx => $student) {
            Attendance::query()->create([
                'live_class_id' => $livePast->id,
                'course_id' => $courses[0]->id,
                'batch_id' => $batch1->id,
                'student_id' => $student->id,
                'marked_by' => $adam->id,
                'attendance_date' => now()->subDays(3)->toDateString(),
                'status' => $idx === 4 ? 'late' : 'present',
                'joined_at' => now()->subDays(3),
                'duration_minutes' => $idx === 4 ? 50 : 75,
                'notes' => $idx === 4 ? 'Joined 15 mins after kickoff' : 'Full session attended',
            ]);
        }

        // Assignments & Submissions
        $assignment1 = Assignment::query()->create([
            'course_id' => $courses[0]->id,
            'batch_id' => $batch1->id,
            'instructor_id' => $adam->id,
            'title' => 'SaaS Dashboard Design System Audit',
            'description' => 'Deliver a Figma token sheet and 3 responsive dashboard screens.',
            'instructions' => 'Include typography scale, color contrast checks, and component states.',
            'max_score' => 100,
            'passing_score' => 60,
            'due_at' => now()->addDays(5),
            'allow_late_submission' => true,
            'status' => 'published',
        ]);

        AssignmentSubmission::query()->create([
            'assignment_id' => $assignment1->id,
            'student_id' => $studentPrimary->id,
            'submission_text' => 'Completed full warm-ivory token palette, sidebar navigation states, and responsive grid.',
            'submitted_at' => now()->subHours(18),
            'is_late' => false,
            'score' => 94,
            'feedback' => 'Outstanding hierarchy and token consistency!',
            'graded_by' => $adam->id,
            'graded_at' => now()->subHours(6),
            'status' => 'graded',
        ]);

        AssignmentSubmission::query()->create([
            'assignment_id' => $assignment1->id,
            'student_id' => $extraStudents[0]->id,
            'submission_text' => 'Submitted initial Figma link and component specification PDF.',
            'submitted_at' => now()->subHours(4),
            'is_late' => false,
            'status' => 'submitted',
        ]);

        // Question Bank & Exams & Results
        $q1 = QuestionBank::query()->create([
            'course_id' => $courses[0]->id,
            'category_id' => $catDesign->id,
            'created_by' => $adam->id,
            'type' => 'mcq',
            'difficulty' => 'easy',
            'question_text' => 'Which WCAG contrast ratio is recommended for normal body text (AA)?',
            'options_json' => ['2.5:1', '3.0:1', '4.5:1', '7.0:1'],
            'correct_answer_json' => ['4.5:1'],
            'explanation' => 'WCAG 2.1 AA requires at least 4.5:1 for normal text.',
            'marks' => 10,
            'tags_json' => ['accessibility', 'ui'],
            'is_active' => true,
        ]);

        $q2 = QuestionBank::query()->create([
            'course_id' => $courses[0]->id,
            'category_id' => $catDesign->id,
            'created_by' => $adam->id,
            'type' => 'true_false',
            'difficulty' => 'easy',
            'question_text' => 'Design tokens decouple visual values from hardcoded component styles.',
            'options_json' => ['True', 'False'],
            'correct_answer_json' => ['True'],
            'explanation' => 'Tokens act as a single source of truth across themes and platforms.',
            'marks' => 10,
            'tags_json' => ['design-systems'],
            'is_active' => true,
        ]);

        $q3 = QuestionBank::query()->create([
            'course_id' => $courses[1]->id,
            'category_id' => $catDev->id,
            'created_by' => $priya->id,
            'type' => 'mcq',
            'difficulty' => 'medium',
            'question_text' => 'Which HTTP status code represents an unprocessable validation error in Laravel APIs?',
            'options_json' => ['400', '401', '403', '422'],
            'correct_answer_json' => ['422'],
            'explanation' => 'Laravel returns 422 Unprocessable Entity for Form Request validation failures.',
            'marks' => 10,
            'tags_json' => ['laravel', 'http'],
            'is_active' => true,
        ]);

        $exam1 = Exam::query()->create([
            'course_id' => $courses[0]->id,
            'batch_id' => $batch1->id,
            'instructor_id' => $adam->id,
            'title' => 'UI/UX Foundations Midterm Assessment',
            'description' => 'Covers accessibility, visual hierarchy, and design tokens.',
            'instructions' => 'Complete all questions within 45 minutes.',
            'duration_minutes' => 45,
            'total_marks' => 20,
            'passing_marks' => 12,
            'max_attempts' => 2,
            'shuffle_questions' => false,
            'show_results_immediately' => true,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->addDays(14),
            'status' => 'published',
        ]);
        $exam1->questions()->attach([
            $q1->id => ['marks' => 10, 'sort_order' => 1],
            $q2->id => ['marks' => 10, 'sort_order' => 2],
        ]);

        ExamAttempt::query()->create([
            'exam_id' => $exam1->id,
            'student_id' => $studentPrimary->id,
            'attempt_number' => 1,
            'started_at' => now()->subDay()->subMinutes(18),
            'submitted_at' => now()->subDay(),
            'time_spent_seconds' => 1080,
            'answers_json' => [(string) $q1->id => '4.5:1', (string) $q2->id => 'True'],
            'obtained_marks' => 20,
            'total_marks' => 20,
            'percentage' => 100.00,
            'grade' => 'A+',
            'is_passed' => true,
            'status' => 'published',
            'graded_by' => $adam->id,
        ]);

        // Certificates
        Certificate::query()->create([
            'user_id' => $studentPrimary->id,
            'course_id' => $courses[3]->id,
            'issued_by' => $admin->id,
            'certificate_number' => 'FOC-2026-104821',
            'verification_code' => 'VER-FOC-9918A2',
            'title' => 'Certificate of Completion — Basic To Advance Design System With UX Strategies',
            'grade' => 'A+',
            'score_percent' => 96.50,
            'issued_at' => now()->subDays(4),
            'status' => 'issued',
        ]);

        // Subscription Plans, Subscriptions, Coupons, Payments
        $planPro = SubscriptionPlan::query()->create([
            'name' => 'Pro All-Access',
            'slug' => 'pro-all-access',
            'description' => 'Unlimited access to all courses, live workshops, and verified certificates.',
            'price' => 29.00,
            'billing_cycle' => 'monthly',
            'features_json' => ['Unlimited Courses', 'Live Class Replays', 'Priority Mentor Q&A', 'Verified Certificates'],
            'trial_days' => 7,
            'is_active' => true,
            'is_popular' => true,
        ]);

        $planTeam = SubscriptionPlan::query()->create([
            'name' => 'Enterprise Cohort',
            'slug' => 'enterprise-cohort',
            'description' => 'Annual team plan with dedicated instructor office hours and analytics.',
            'price' => 299.00,
            'billing_cycle' => 'yearly',
            'features_json' => ['All Pro Features', 'Dedicated Batch Manager', 'Custom Certificates', 'Audit & Usage Exports'],
            'trial_days' => 14,
            'is_active' => true,
            'is_popular' => false,
        ]);

        $sub1 = Subscription::query()->create([
            'user_id' => $studentPrimary->id,
            'plan_id' => $planPro->id,
            'status' => 'active',
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->addDays(20),
            'auto_renew' => true,
        ]);

        $coupon = Coupon::query()->create([
            'code' => 'WELCOME20',
            'description' => '20% off any course or plan for new cohorts.',
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'min_purchase_amount' => 10,
            'max_discount_amount' => 50,
            'usage_limit' => 200,
            'used_count' => 14,
            'is_active' => true,
            'starts_at' => now()->subDays(30),
            'expires_at' => now()->addDays(60),
        ]);

        foreach ($allStudents as $idx => $student) {
            $course = $courses[$idx % $courses->count()];
            $paidAt = now()->subDays($idx);
            $price = (float) ($course->discount_price ?? $course->price);

            Payment::query()->create([
                'user_id' => $student->id,
                'course_id' => $course->id,
                'coupon_id' => $idx === 0 ? $coupon->id : null,
                'invoice_number' => 'INV-2026-00'.(101 + $idx),
                'transaction_reference' => 'TXN-DEMO-'.(90010 + $idx),
                'payment_method' => $idx % 2 === 0 ? 'card' : 'stripe',
                'subtotal_amount' => $price,
                'discount_amount' => $idx === 0 ? round($price * 0.2, 2) : 0,
                'tax_amount' => 0,
                'total_amount' => $idx === 0 ? round($price * 0.8, 2) : $price,
                'currency' => 'USD',
                'status' => 'paid',
                'paid_at' => $paidAt,
            ]);
        }

        Payment::query()->create([
            'user_id' => $studentPrimary->id,
            'subscription_id' => $sub1->id,
            'invoice_number' => 'INV-2026-00201',
            'transaction_reference' => 'TXN-SUB-99201',
            'payment_method' => 'card',
            'subtotal_amount' => 29.00,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 29.00,
            'currency' => 'USD',
            'status' => 'paid',
            'paid_at' => now()->subDays(2),
        ]);

        // Announcements, Messages, Notifications, Support Tickets
        Announcement::query()->create([
            'author_id' => $admin->id,
            'course_id' => $courses[0]->id,
            'batch_id' => $batch1->id,
            'target_role' => 'student',
            'title' => 'Midterm Design Reviews Open This Week',
            'content' => 'Please submit your Figma design system links before Friday 11:59 PM UTC.',
            'priority' => 'important',
            'is_pinned' => true,
            'published_at' => now()->subDay(),
        ]);

        for ($m = 1; $m <= 5; $m++) {
            Message::query()->create([
                'sender_id' => $m % 2 === 0 ? $adam->id : $studentPrimary->id,
                'recipient_id' => $superAdmin->id,
                'course_id' => $courses[0]->id,
                'subject' => "Cohort Inquiry #{$m}",
                'body' => "Hi Admin team, checking on workshop schedule update #{$m}.",
                'read_at' => null,
            ]);
        }

        AppNotification::query()->create([
            'user_id' => $superAdmin->id,
            'created_by' => $admin->id,
            'type' => 'system',
            'title' => 'Fall 2026 Cohorts Active',
            'message' => '6 new student enrollments and 3 live sessions are scheduled this week.',
            'action_url' => '/live-classes',
        ]);

        AppNotification::query()->create([
            'user_id' => $studentPrimary->id,
            'created_by' => $adam->id,
            'type' => 'assignment',
            'title' => 'Assignment Graded: 94/100',
            'message' => 'Adam Smith graded your SaaS Dashboard Design System Audit submission.',
            'action_url' => '/assignments',
        ]);

        $ticket1 = SupportTicket::query()->create([
            'user_id' => $studentPrimary->id,
            'assigned_to' => $admin->id,
            'ticket_number' => 'TKT-2026-1001',
            'subject' => 'Unable to download Webflow starter asset ZIP',
            'category' => 'technical',
            'priority' => 'high',
            'status' => 'open',
        ]);

        SupportTicketReply::query()->create([
            'ticket_id' => $ticket1->id,
            'user_id' => $studentPrimary->id,
            'message' => 'I get a timeout when downloading the asset pack from Lesson 2.',
            'is_internal_note' => false,
        ]);

        $ticket2 = SupportTicket::query()->create([
            'user_id' => $extraStudents[1]->id,
            'assigned_to' => $admin->id,
            'ticket_number' => 'TKT-2026-1002',
            'subject' => 'Invoice GST / Tax ID update request',
            'category' => 'billing',
            'priority' => 'medium',
            'status' => 'in_progress',
        ]);

        SupportTicketReply::query()->create([
            'ticket_id' => $ticket2->id,
            'user_id' => $extraStudents[1]->id,
            'message' => 'Could you please add our company VAT ID on invoice INV-2026-00102?',
            'is_internal_note' => false,
        ]);

        // Settings
        $settings = [
            ['group' => 'general', 'key' => 'platform_name', 'value' => 'Focotech LMS', 'type' => 'string', 'is_public' => true],
            ['group' => 'general', 'key' => 'support_email', 'value' => 'support@focotech.io', 'type' => 'string', 'is_public' => true],
            ['group' => 'general', 'key' => 'default_timezone', 'value' => 'UTC', 'type' => 'string', 'is_public' => true],
            ['group' => 'branding', 'key' => 'primary_color', 'value' => '#FF6A2B', 'type' => 'string', 'is_public' => true],
            ['group' => 'branding', 'key' => 'tagline', 'value' => 'Learn Craft, Build Systems, Ship Fast', 'type' => 'string', 'is_public' => true],
            ['group' => 'live_classes', 'key' => 'default_provider', 'value' => 'jitsi', 'type' => 'string', 'is_public' => false],
            ['group' => 'live_classes', 'key' => 'jitsi_domain', 'value' => 'meet.jit.si', 'type' => 'string', 'is_public' => false],
            ['group' => 'live_classes', 'key' => 'auto_send_reminders', 'value' => 'true', 'type' => 'boolean', 'is_public' => false],
            ['group' => 'payments', 'key' => 'currency', 'value' => 'USD', 'type' => 'string', 'is_public' => true],
            ['group' => 'payments', 'key' => 'tax_rate_percent', 'value' => '0', 'type' => 'integer', 'is_public' => false],
            ['group' => 'security', 'key' => 'allow_student_registration', 'value' => 'true', 'type' => 'boolean', 'is_public' => true],
        ];

        foreach ($settings as $setting) {
            Setting::query()->create($setting);
        }

        // Initial Audit Logs
        AuditLog::query()->create([
            'user_id' => $superAdmin->id,
            'action' => 'system.seeded',
            'auditable_type' => 'Setting',
            'auditable_id' => 1,
            'description' => 'Initialized Focotech LMS database with RBAC roles, courses, live classes, and billing.',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Laravel Seeder',
            'created_at' => now(),
        ]);
    }
}
