<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_profiles')) {
            Schema::create('employee_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('employee_code', 32)->unique();
                $table->string('department', 80)->default('Operations')->index();
                $table->string('designation', 100)->default('Executive');
                $table->decimal('monthly_salary', 12, 2)->default(0);
                $table->unsignedTinyInteger('monthly_leave_quota')->default(2);
                $table->date('joining_date')->nullable();
                $table->string('bank_account', 120)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('employee_tasks')) {
            Schema::create('employee_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('title', 200);
                $table->text('description')->nullable();
                $table->string('client_name', 160)->nullable();
                $table->string('priority', 24)->default('medium')->index();
                $table->string('status', 32)->default('pending')->index();
                $table->unsignedTinyInteger('progress_percent')->default(0);
                $table->date('due_date')->nullable()->index();
                $table->text('work_note')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('employee_attendances')) {
            Schema::create('employee_attendances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
                $table->date('attendance_date')->index();
                $table->string('status', 24)->default('present')->index();
                $table->string('check_in_at', 16)->nullable();
                $table->string('check_out_at', 16)->nullable();
                $table->decimal('work_hours', 5, 2)->default(0);
                $table->string('note', 255)->nullable();
                $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['employee_id', 'attendance_date']);
            });
        }

        if (! Schema::hasTable('employee_leaves')) {
            Schema::create('employee_leaves', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
                $table->string('leave_month', 7)->index();
                $table->string('leave_type', 32)->default('casual');
                $table->date('from_date');
                $table->date('to_date');
                $table->decimal('total_days', 4, 1)->default(1);
                $table->text('reason');
                $table->string('status', 24)->default('pending')->index();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('review_note', 255)->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('employee_salaries')) {
            Schema::create('employee_salaries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
                $table->string('salary_month', 7)->index();
                $table->decimal('base_salary', 12, 2)->default(0);
                $table->decimal('bonus', 12, 2)->default(0);
                $table->decimal('deductions', 12, 2)->default(0);
                $table->decimal('net_salary', 12, 2)->default(0);
                $table->string('status', 24)->default('pending')->index();
                $table->string('payment_method', 32)->default('bank_transfer');
                $table->timestamp('paid_at')->nullable();
                $table->string('notes', 255)->nullable();
                $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['employee_id', 'salary_month']);
            });
        }

        if (! Schema::hasTable('office_expenses')) {
            Schema::create('office_expenses', function (Blueprint $table) {
                $table->id();
                $table->string('title', 200);
                $table->string('category', 64)->default('other')->index();
                $table->string('vendor_name', 160)->nullable();
                $table->decimal('amount', 12, 2);
                $table->date('expense_date')->index();
                $table->string('payment_mode', 32)->default('upi');
                $table->string('status', 24)->default('paid')->index();
                $table->string('reference_no', 100)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('office_clients')) {
            Schema::create('office_clients', function (Blueprint $table) {
                $table->id();
                $table->string('company_name', 180);
                $table->string('contact_name', 140);
                $table->string('phone', 40)->nullable()->index();
                $table->string('email', 180)->nullable();
                $table->string('service_type', 120)->default('Web & Software');
                $table->foreignId('assigned_employee_id')->nullable()->constrained('users')->nullOnDelete();
                $table->decimal('project_value', 12, 2)->default(0);
                $table->decimal('paid_amount', 12, 2)->default(0);
                $table->string('status', 32)->default('active')->index();
                $table->date('next_followup_date')->nullable()->index();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('office_clients');
        Schema::dropIfExists('office_expenses');
        Schema::dropIfExists('employee_salaries');
        Schema::dropIfExists('employee_leaves');
        Schema::dropIfExists('employee_attendances');
        Schema::dropIfExists('employee_tasks');
        Schema::dropIfExists('employee_profiles');
    }
};
