<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Course;
use App\Models\StudentAdmission;
use App\Models\StudentFeeTransaction;
use App\Models\TeamChannel;
use App\Models\TeamMessage;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

class InstituteAndChatSchemaService
{
    public static function ensureTables(): void
    {
        if (
            ! Schema::hasTable('student_admissions')
            || ! Schema::hasTable('student_fee_transactions')
            || ! Schema::hasTable('team_channels')
            || ! Schema::hasTable('team_messages')
        ) {
            try {
                Artisan::call('migrate', [
                    '--path' => 'database/migrations/2026_12_14_000012_create_institute_student_and_team_chat_tables.php',
                    '--force' => true,
                ]);
            } catch (\Throwable) {
                // Ignore concurrent migration race
            }
        }

        if (
            ! Schema::hasTable('team_channel_members')
            || ! Schema::hasColumn('team_channels', 'icon')
            || ! Schema::hasColumn('team_channels', 'is_archived')
            || ! Schema::hasColumn('team_messages', 'is_edited')
        ) {
            try {
                Artisan::call('migrate', [
                    '--path' => 'database/migrations/2026_12_14_000013_enhance_netchat_and_tasks_tables.php',
                    '--force' => true,
                ]);
            } catch (\Throwable) {
                // Ignore concurrent migration race
            }
        }
    }

    public static function ensureStudentAdmissionsBackfilled(): void
    {
        self::ensureTables();
        if (! Schema::hasTable('student_admissions')) {
            return;
        }

        $students = User::query()
            ->where('role', User::ROLE_STUDENT)
            ->doesntHave('studentAdmission')
            ->with(['enrollments' => fn ($q) => $q->latest()])
            ->limit(100)
            ->get();

        $defaultCourse = Course::query()->value('id');
        $defaultBatch = Batch::query()->value('id');

        foreach ($students as $student) {
            $firstEnroll = $student->enrollments->first();
            $courseId = $firstEnroll?->course_id ?? $defaultCourse;
            $batchId = $firstEnroll?->batch_id ?? $defaultBatch;
            $coursePrice = $courseId ? (float) (Course::query()->whereKey($courseId)->value('price') ?? 25000) : 25000;
            $totalFee = $coursePrice > 0 ? $coursePrice : 25000;

            $admission = StudentAdmission::query()->create([
                'user_id' => $student->id,
                'roll_number' => 'NC-STU-'.str_pad((string) $student->id, 4, '0', STR_PAD_LEFT),
                'city' => 'Chandigarh',
                'course_id' => $courseId,
                'batch_id' => $batchId,
                'admission_date' => $student->created_at?->toDateString() ?? now()->toDateString(),
                'fee_total' => $totalFee,
                'fee_discount' => 0,
                'fee_paid' => 0,
                'installment_plan' => 'two_part',
                'academic_status' => $student->status === 'active' ? 'active' : 'on_hold',
            ]);

            // Record sample admission fee receipt if paid payments exist or initialize 50% for first student
            $paidViaLms = (float) $student->payments()->where('status', 'paid')->sum('total_amount');
            if ($paidViaLms > 0) {
                $admission->update(['fee_paid' => $paidViaLms]);
            }
        }
    }

    public static function seedTeamChannelsIfEmpty(?int $creatorId = null): void
    {
        self::ensureTables();
        if (! Schema::hasTable('team_channels')) {
            return;
        }

        if (TeamChannel::query()->where('type', 'public')->exists()) {
            return;
        }

        $ownerId = $creatorId
            ?? User::query()->where('role', User::ROLE_SUPER_ADMIN)->value('id')
            ?? User::query()->value('id');

        $defaults = [
            [
                'slug' => 'general',
                'name' => 'general',
                'icon' => 'hash',
                'description' => 'Company-wide Netcoder updates, daily standups, and team coordination.',
                'welcome' => 'Welcome to NetChat #general! All Netcoder employees, faculty instructors, and admins collaborate here.',
            ],
            [
                'slug' => 'announcements',
                'name' => 'announcements',
                'icon' => 'megaphone',
                'description' => 'Official notices from Super Admin, HR, and Management.',
                'welcome' => 'Official Netcoder institute circulars, holiday notices, and cohort schedules are posted here.',
            ],
            [
                'slug' => 'tasks-and-sprints',
                'name' => 'tasks-and-sprints',
                'icon' => 'target',
                'description' => 'Daily work tasks, sprint blockers, client milestones, and progress updates.',
                'welcome' => 'Coordinate task handoffs, sprint blockers, and completion updates directly here.',
            ],
            [
                'slug' => 'faculty-desk',
                'name' => 'faculty-desk',
                'icon' => 'graduation-cap',
                'description' => 'Syllabus updates, batch handoffs, live class links & student doubt coordination.',
                'welcome' => 'Faculty & Lab Mentors: share class recordings, batch attendance alerts, and syllabus notes here.',
            ],
            [
                'slug' => 'admissions-crm',
                'name' => 'admissions-crm',
                'icon' => 'briefcase',
                'description' => 'Hot student leads, counseling follow-ups, and admission fee confirmations.',
                'welcome' => 'Counselors & Marketers: coordinate campus visits, demo classes, and new student admissions here.',
            ],
            [
                'slug' => 'tech-operations',
                'name' => 'tech-operations',
                'icon' => 'code',
                'description' => 'LMS portal support, dev tasks, client deliverables, and IT issues.',
                'welcome' => 'Report client deliverables, server status, and quick engineering help requests here.',
            ],
        ];

        foreach ($defaults as $item) {
            $channel = TeamChannel::query()->create([
                'slug' => $item['slug'],
                'name' => $item['name'],
                'description' => $item['description'],
                'type' => 'public',
                'icon' => $item['icon'],
                'created_by' => $ownerId,
            ]);

            if ($ownerId) {
                TeamMessage::query()->create([
                    'channel_id' => $channel->id,
                    'user_id' => $ownerId,
                    'body' => $item['welcome'],
                    'is_pinned' => true,
                    'reactions_json' => ['👍' => [$ownerId]],
                ]);
            }
        }
    }
}
