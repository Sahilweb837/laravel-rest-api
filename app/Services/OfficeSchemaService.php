<?php

namespace App\Services;

use App\Models\EmployeeAttendance;
use App\Models\EmployeeLeave;
use App\Models\EmployeeProfile;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTask;
use App\Models\OfficeClient;
use App\Models\OfficeExpense;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class OfficeSchemaService
{
    public static function ensureTables(): void
    {
        if (
            ! Schema::hasTable('employee_profiles')
            || ! Schema::hasTable('employee_tasks')
            || ! Schema::hasTable('employee_attendances')
            || ! Schema::hasTable('employee_leaves')
            || ! Schema::hasTable('employee_salaries')
            || ! Schema::hasTable('office_expenses')
            || ! Schema::hasTable('office_clients')
        ) {
            try {
                Artisan::call('migrate', [
                    '--path' => 'database/migrations/2026_11_27_000010_create_office_and_employee_tables.php',
                    '--force' => true,
                ]);
            } catch (\Throwable) {
                // Ignore race condition on concurrent requests
            }
        }

        if (
            ! Schema::hasTable('employee_task_comments')
            || ! Schema::hasColumn('employee_tasks', 'category')
        ) {
            try {
                Artisan::call('migrate', [
                    '--path' => 'database/migrations/2026_12_14_000013_enhance_netchat_and_tasks_tables.php',
                    '--force' => true,
                ]);
            } catch (\Throwable) {
                // Ignore race condition on concurrent requests
            }
        }

        if (Schema::hasTable('roles')) {
            Role::query()->firstOrCreate(
                ['slug' => User::ROLE_EMPLOYEE],
                [
                    'name' => 'Employee',
                    'description' => 'Internal Netcoder staff managing assigned tasks, attendance, leave requests, and salary tracking.',
                    'is_system' => true,
                ]
            );
        }
    }

    public static function seedDefaultsIfEmpty(): void
    {
        self::ensureTables();

        if (! User::query()->where('role', User::ROLE_EMPLOYEE)->exists()) {
            $emp = User::query()->updateOrCreate(
                ['email' => 'employee@netcoder.in'],
                [
                    'name' => 'Rohan Verma',
                    'password' => Hash::make('123'),
                    'role' => User::ROLE_EMPLOYEE,
                    'phone' => '+91-9876501122',
                    'headline' => 'Full-Stack Developer & Operations Executive',
                    'status' => 'active',
                    'email_verified_at' => now(),
                    'last_active_at' => now(),
                ]
            );

            EmployeeProfile::query()->firstOrCreate(
                ['user_id' => $emp->id],
                [
                    'employee_code' => 'NC-EMP-001',
                    'department' => 'Development',
                    'designation' => 'Software Engineer',
                    'monthly_salary' => 35000,
                    'monthly_leave_quota' => 2,
                    'joining_date' => now()->subMonths(4)->toDateString(),
                ]
            );

            EmployeeTask::query()->firstOrCreate(
                ['employee_id' => $emp->id, 'title' => 'Build client CRM onboarding flow'],
                [
                    'description' => 'Finalize lead calling drawer & export modules for client portal.',
                    'client_name' => 'Netcoder Internal',
                    'priority' => 'high',
                    'status' => 'in_progress',
                    'progress_percent' => 65,
                    'due_date' => now()->addDays(3)->toDateString(),
                    'work_note' => 'API routes wired, finishing frontend table filters.',
                ]
            );

            EmployeeAttendance::query()->firstOrCreate(
                ['employee_id' => $emp->id, 'attendance_date' => now()->toDateString()],
                [
                    'status' => 'present',
                    'check_in_at' => '09:30',
                    'work_hours' => 0,
                    'note' => 'On time',
                ]
            );

            EmployeeSalary::query()->firstOrCreate(
                ['employee_id' => $emp->id, 'salary_month' => now()->format('Y-m')],
                [
                    'base_salary' => 35000,
                    'bonus' => 2000,
                    'deductions' => 0,
                    'net_salary' => 37000,
                    'status' => 'pending',
                    'payment_method' => 'bank_transfer',
                    'notes' => 'Current month payroll',
                ]
            );

            EmployeeLeave::query()->firstOrCreate(
                ['employee_id' => $emp->id, 'from_date' => now()->addDays(7)->toDateString()],
                [
                    'leave_month' => now()->format('Y-m'),
                    'leave_type' => 'casual',
                    'to_date' => now()->addDays(7)->toDateString(),
                    'total_days' => 1,
                    'reason' => 'Family function',
                    'status' => 'pending',
                ]
            );
        }

        if (! OfficeExpense::query()->exists()) {
            OfficeExpense::query()->create([
                'title' => 'Office Internet & Cloud Servers',
                'category' => 'utilities',
                'vendor_name' => 'Airtel Fiber & AWS',
                'amount' => 8500,
                'expense_date' => now()->toDateString(),
                'payment_mode' => 'upi',
                'status' => 'paid',
                'reference_no' => 'INV-NC-104',
                'notes' => 'Monthly office broadband + staging host',
            ]);
        }

        if (! OfficeClient::query()->exists()) {
            $empId = User::query()->where('role', User::ROLE_EMPLOYEE)->value('id');
            OfficeClient::query()->create([
                'company_name' => 'Apex Retail Solutions',
                'contact_name' => 'Vikram Mehta',
                'phone' => '+91-9811223344',
                'email' => 'vikram@apexretail.in',
                'service_type' => 'LMS & Web Portal',
                'assigned_employee_id' => $empId,
                'project_value' => 120000,
                'paid_amount' => 60000,
                'status' => 'active',
                'next_followup_date' => now()->addDays(2)->toDateString(),
                'notes' => 'Phase 2 dashboard milestone scheduled this week.',
            ]);
        }
    }
}
