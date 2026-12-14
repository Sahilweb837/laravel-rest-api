<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('batches')->nullOnDelete();
            $table->foreignId('instructor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('provider', 32)->default('jitsi')->index();
            $table->string('meeting_id', 120)->nullable();
            $table->text('meeting_url');
            $table->text('host_url')->nullable();
            $table->string('passcode', 40)->nullable();
            $table->timestamp('scheduled_at')->index();
            $table->unsignedInteger('duration_minutes')->default(60);
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 32)->default('scheduled')->index();
            $table->string('cancel_reason')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->string('recording_url')->nullable();
            $table->unsignedInteger('recording_duration_seconds')->nullable();
            $table->foreignId('rescheduled_from_id')->nullable()->constrained('live_classes')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_class_id')->nullable()->constrained('live_classes')->nullOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('batches')->nullOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('attendance_date')->index();
            $table->string('status', 32)->default('present')->index();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->unsignedInteger('duration_minutes')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['course_id', 'student_id', 'attendance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('live_classes');
    }
};
