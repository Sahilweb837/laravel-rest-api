<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_admissions')) {
            Schema::create('student_admissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('roll_number', 40)->unique();
                $table->string('guardian_name', 120)->nullable();
                $table->string('guardian_phone', 32)->nullable();
                $table->string('city', 100)->nullable();
                $table->string('address', 255)->nullable();
                $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
                $table->foreignId('batch_id')->nullable()->constrained('batches')->nullOnDelete();
                $table->date('admission_date')->nullable();
                $table->decimal('fee_total', 12, 2)->default(0);
                $table->decimal('fee_discount', 12, 2)->default(0);
                $table->decimal('fee_paid', 12, 2)->default(0);
                $table->string('installment_plan', 32)->default('full');
                $table->date('next_fee_due_date')->nullable();
                $table->string('academic_status', 32)->default('active');
                $table->text('remarks')->nullable();
                $table->timestamps();

                $table->unique('user_id');
                $table->index(['batch_id', 'academic_status']);
            });
        }

        if (! Schema::hasTable('student_fee_transactions')) {
            Schema::create('student_fee_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('admission_id')->nullable()->constrained('student_admissions')->nullOnDelete();
                $table->string('receipt_number', 40)->unique();
                $table->decimal('amount', 12, 2);
                $table->string('payment_mode', 32)->default('upi');
                $table->date('payment_date');
                $table->string('fee_type', 32)->default('tuition');
                $table->string('notes', 500)->nullable();
                $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['student_id', 'payment_date']);
            });
        }

        if (! Schema::hasTable('team_channels')) {
            Schema::create('team_channels', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80);
                $table->string('slug', 100)->unique();
                $table->string('description', 255)->nullable();
                $table->string('type', 20)->default('public'); // public | private | dm
                $table->foreignId('dm_user_a')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('dm_user_b')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['type', 'dm_user_a', 'dm_user_b']);
            });
        }

        if (! Schema::hasTable('team_messages')) {
            Schema::create('team_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('channel_id')->constrained('team_channels')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->text('body');
                $table->string('attachment_path', 255)->nullable();
                $table->string('attachment_url', 500)->nullable();
                $table->string('attachment_name', 180)->nullable();
                $table->boolean('is_pinned')->default(false);
                $table->json('reactions_json')->nullable();
                $table->timestamps();

                $table->index(['channel_id', 'parent_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('team_messages');
        Schema::dropIfExists('team_channels');
        Schema::dropIfExists('student_fee_transactions');
        Schema::dropIfExists('student_admissions');
    }
};
