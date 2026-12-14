<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['slug' => 'dashboard.view', 'name' => 'View Dashboard', 'module' => 'dashboard'],
            ['slug' => 'students.manage', 'name' => 'Manage Students', 'module' => 'students'],
            ['slug' => 'instructors.manage', 'name' => 'Manage Instructors', 'module' => 'instructors'],
            ['slug' => 'courses.manage', 'name' => 'Manage Courses', 'module' => 'courses'],
            ['slug' => 'categories.manage', 'name' => 'Manage Categories', 'module' => 'categories'],
            ['slug' => 'batches.manage', 'name' => 'Manage Batches', 'module' => 'batches'],
            ['slug' => 'enrollments.manage', 'name' => 'Manage Enrollments', 'module' => 'enrollments'],
            ['slug' => 'live_classes.manage', 'name' => 'Manage Live Classes', 'module' => 'live_classes'],
            ['slug' => 'attendance.manage', 'name' => 'Manage Attendance', 'module' => 'attendance'],
            ['slug' => 'assignments.manage', 'name' => 'Manage Assignments', 'module' => 'assignments'],
            ['slug' => 'exams.manage', 'name' => 'Manage Exams', 'module' => 'exams'],
            ['slug' => 'question_bank.manage', 'name' => 'Manage Question Bank', 'module' => 'question_bank'],
            ['slug' => 'results.manage', 'name' => 'Manage Results', 'module' => 'results'],
            ['slug' => 'certificates.manage', 'name' => 'Manage Certificates', 'module' => 'certificates'],
            ['slug' => 'payments.manage', 'name' => 'Manage Payments', 'module' => 'payments'],
            ['slug' => 'subscriptions.manage', 'name' => 'Manage Subscriptions', 'module' => 'subscriptions'],
            ['slug' => 'coupons.manage', 'name' => 'Manage Coupons', 'module' => 'coupons'],
            ['slug' => 'notifications.manage', 'name' => 'Send & Manage Notifications', 'module' => 'notifications'],
            ['slug' => 'announcements.manage', 'name' => 'Manage Announcements', 'module' => 'announcements'],
            ['slug' => 'reports.view', 'name' => 'View & Export Reports', 'module' => 'reports'],
            ['slug' => 'roles.manage', 'name' => 'Manage Roles & Permissions', 'module' => 'roles'],
            ['slug' => 'settings.manage', 'name' => 'Manage Platform Settings', 'module' => 'settings'],
            ['slug' => 'tickets.manage', 'name' => 'Manage Support Tickets', 'module' => 'support_tickets'],
            ['slug' => 'audit_logs.view', 'name' => 'View Audit Logs', 'module' => 'audit_logs'],
        ];

        $permissionModels = [];
        foreach ($permissions as $item) {
            $permissionModels[$item['slug']] = Permission::query()->updateOrCreate(
                ['slug' => $item['slug']],
                ['name' => $item['name'], 'module' => $item['module'], 'description' => $item['name']]
            );
        }

        $rolesConfig = [
            'super_admin' => [
                'name' => 'Super Admin',
                'description' => 'Unrestricted platform owner with full security, role, and system control.',
                'permissions' => array_keys($permissionModels),
            ],
            'admin' => [
                'name' => 'Admin',
                'description' => 'Operations administrator managing users, courses, live classes, billing, and support.',
                'permissions' => array_values(array_diff(array_keys($permissionModels), ['roles.manage'])),
            ],
            'instructor' => [
                'name' => 'Instructor',
                'description' => 'Course facilitator managing assigned courses, lessons, live classes, grading, and attendance.',
                'permissions' => [
                    'dashboard.view',
                    'courses.manage',
                    'live_classes.manage',
                    'attendance.manage',
                    'assignments.manage',
                    'exams.manage',
                    'question_bank.manage',
                    'results.manage',
                    'announcements.manage',
                    'reports.view',
                ],
            ],
            'employee' => [
                'name' => 'Employee',
                'description' => 'Internal staff member managing assigned tasks, daily attendance, monthly leave requests, and salary status.',
                'permissions' => ['dashboard.view'],
            ],
            'student' => [
                'name' => 'Student',
                'description' => 'Learner accessing enrolled courses, live classes, assignments, exams, and certificates.',
                'permissions' => ['dashboard.view'],
            ],
        ];

        foreach ($rolesConfig as $slug => $cfg) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $cfg['name'], 'description' => $cfg['description'], 'is_system' => true]
            );

            $ids = collect($cfg['permissions'])->map(fn ($p) => $permissionModels[$p]->id)->all();
            $role->permissions()->sync($ids);
        }
    }
}
