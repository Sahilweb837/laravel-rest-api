<?php

use App\Http\Controllers\Api\V1\Admin\AssignmentController;
use App\Http\Controllers\Api\V1\Admin\AttendanceController;
use App\Http\Controllers\Api\V1\Admin\BatchController;
use App\Http\Controllers\Api\V1\Admin\BillingController;
use App\Http\Controllers\Api\V1\Admin\BiometricDeviceController;
use App\Http\Controllers\Api\V1\Admin\CampaignController;
use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Admin\CertificateController;
use App\Http\Controllers\Api\V1\Admin\CourseController;
use App\Http\Controllers\Api\V1\Admin\CrmLeadController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\EmployeeAccessController;
use App\Http\Controllers\Api\V1\Admin\EnrollmentController;
use App\Http\Controllers\Api\V1\Admin\ExamController;
use App\Http\Controllers\Api\V1\Admin\InstituteStudentController;
use App\Http\Controllers\Api\V1\Admin\LiveClassController;
use App\Http\Controllers\Api\V1\Admin\OfficeOperationsController;
use App\Http\Controllers\Api\V1\Admin\OperationsController;
use App\Http\Controllers\Api\V1\Admin\QuestionBankController;
use App\Http\Controllers\Api\V1\Admin\SuperAdminController;
use App\Http\Controllers\Api\V1\Admin\UserManagementController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CommunicationController;
use App\Http\Controllers\Api\V1\Employee\EmployeePortalController;
use App\Http\Controllers\Api\V1\Instructor\InstructorPortalController;
use App\Http\Controllers\Api\V1\Student\StudentPortalController;
use App\Http\Controllers\Api\V1\TeamChatController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Health & Public Catalog
    $healthHandler = function () {
        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        return response()->json([
            'status' => $dbOk ? 'ok' : 'degraded',
            'api_version' => 'v1',
            'database' => $dbOk ? 'connected' : 'disconnected',
            'timestamp' => now()->toIso8601String(),
        ], $dbOk ? 200 : 503);
    };

    Route::get('/', $healthHandler);
    Route::get('/health', $healthHandler);

    Route::get('/settings/public', [CatalogController::class, 'publicSettings']);
    Route::get('/catalog/categories', [CatalogController::class, 'categories']);
    Route::get('/catalog/courses', [CatalogController::class, 'courses']);
    Route::get('/catalog/courses/{slug}', [CatalogController::class, 'courseDetail']);
    Route::get('/catalog/plans', [CatalogController::class, 'plans']);
    Route::post('/catalog/inquire', [CatalogController::class, 'inquire'])->middleware('throttle:15,1');
    Route::get('/certificates/verify/{code}', [CatalogController::class, 'verifyCertificate'])->middleware('throttle:30,1');
    Route::get('/files/{path}', [CommunicationController::class, 'serveFile'])->where('path', '.*');
    Route::post('/biometric/push', [BiometricDeviceController::class, 'pushWebhook'])->middleware('throttle:120,1');

    // Authentication
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
        Route::post('/check-employee-email', [AuthController::class, 'checkEmployeeEmail'])->middleware('throttle:20,1');
        Route::post('/firebase-login', [AuthController::class, 'firebaseLogin'])->middleware('throttle:20,1');

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
            Route::put('/profile', [AuthController::class, 'updateProfile']);
            Route::put('/password', [AuthController::class, 'changePassword']);
        });
    });

    // Shared Authenticated Communication & Uploads
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/notifications', [CommunicationController::class, 'notifications']);
        Route::post('/notifications/{id}/read', [CommunicationController::class, 'markNotificationRead']);
        Route::post('/notifications/read-all', [CommunicationController::class, 'markAllNotificationsRead']);

        Route::get('/messages', [CommunicationController::class, 'messages']);
        Route::post('/messages', [CommunicationController::class, 'sendMessage']);
        Route::post('/messages/{id}/read', [CommunicationController::class, 'markMessageRead']);
        Route::get('/users/directory', [CommunicationController::class, 'directoryUsers']);

        Route::get('/announcements', [CommunicationController::class, 'announcements']);

        Route::get('/support-tickets', [CommunicationController::class, 'supportTickets']);
        Route::post('/support-tickets', [CommunicationController::class, 'createTicket']);
        Route::get('/support-tickets/{id}', [CommunicationController::class, 'showTicket']);
        Route::post('/support-tickets/{id}/reply', [CommunicationController::class, 'replyTicket']);

        Route::post('/uploads', [CommunicationController::class, 'uploadFile'])->middleware('throttle:30,1');
    });

    // Admin & Super Admin Portal APIs
    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'role:super_admin,admin'])
        ->group(function () {
            Route::get('/dashboard', [DashboardController::class, 'overview']);
            Route::get('/search', [DashboardController::class, 'globalSearch']);
            Route::get('/reports', [DashboardController::class, 'reports']);
            Route::get('/reports/export', [DashboardController::class, 'exportCsv']);

            // CRM Calling & Student Lead Management
            Route::prefix('crm')->group(function () {
                Route::get('/dashboard', [CrmLeadController::class, 'dashboard']);
                Route::get('/leads', [CrmLeadController::class, 'index']);
                Route::post('/leads', [CrmLeadController::class, 'store']);
                Route::post('/leads/import', [CrmLeadController::class, 'importSpreadsheet']);
                Route::get('/leads/export', [CrmLeadController::class, 'exportCsv']);
                Route::post('/leads/bulk-status', [CrmLeadController::class, 'bulkStatus']);
                Route::post('/leads/bulk-delete', [CrmLeadController::class, 'bulkDelete']);
                Route::put('/leads/{id}', [CrmLeadController::class, 'update']);
                Route::post('/leads/{id}/log-call', [CrmLeadController::class, 'logCall']);
                Route::post('/leads/{id}/convert', [CrmLeadController::class, 'convertToStudent']);
                Route::delete('/leads/{id}', [CrmLeadController::class, 'destroy']);

                Route::get('/backups', [CrmLeadController::class, 'backupsIndex']);
                Route::post('/backups', [CrmLeadController::class, 'createBackup']);
                Route::get('/backups/{id}/download', [CrmLeadController::class, 'downloadBackup']);
                Route::post('/backups/{id}/restore', [CrmLeadController::class, 'restoreBackup']);
                Route::delete('/backups/{id}', [CrmLeadController::class, 'destroyBackup']);
            });

            // Office Expenses, Client Handling & Employee Management
            Route::prefix('office')->group(function () {
                Route::get('/overview', [OfficeOperationsController::class, 'overview']);

                Route::get('/employees', [OfficeOperationsController::class, 'employeesIndex']);
                Route::post('/employees', [OfficeOperationsController::class, 'storeEmployee']);
                Route::put('/employees/{id}', [OfficeOperationsController::class, 'updateEmployee']);
                Route::delete('/employees/{id}', [OfficeOperationsController::class, 'destroyEmployee']);

                Route::get('/tasks', [OfficeOperationsController::class, 'tasksIndex']);
                Route::post('/tasks', [OfficeOperationsController::class, 'storeTask']);
                Route::put('/tasks/{id}', [OfficeOperationsController::class, 'updateTask']);
                Route::delete('/tasks/{id}', [OfficeOperationsController::class, 'destroyTask']);
                Route::get('/tasks/{id}/comments', [OfficeOperationsController::class, 'taskComments']);
                Route::post('/tasks/{id}/comments', [OfficeOperationsController::class, 'addTaskComment']);

                Route::get('/attendance', [OfficeOperationsController::class, 'attendanceIndex']);
                Route::post('/attendance', [OfficeOperationsController::class, 'upsertAttendance']);

                Route::get('/leaves', [OfficeOperationsController::class, 'leavesIndex']);
                Route::post('/leaves/{id}/review', [OfficeOperationsController::class, 'reviewLeave']);

                Route::get('/salaries', [OfficeOperationsController::class, 'salariesIndex']);
                Route::post('/salaries', [OfficeOperationsController::class, 'upsertSalary']);
                Route::post('/salaries/generate', [OfficeOperationsController::class, 'generateMonthlySalaries']);
                Route::post('/salaries/{id}/mark-paid', [OfficeOperationsController::class, 'markSalaryPaid']);

                Route::get('/expenses', [OfficeOperationsController::class, 'expensesIndex']);
                Route::post('/expenses', [OfficeOperationsController::class, 'storeExpense']);
                Route::put('/expenses/{id}', [OfficeOperationsController::class, 'updateExpense']);
                Route::delete('/expenses/{id}', [OfficeOperationsController::class, 'destroyExpense']);

                Route::get('/clients', [OfficeOperationsController::class, 'clientsIndex']);
                Route::post('/clients', [OfficeOperationsController::class, 'storeClient']);
                Route::put('/clients/{id}', [OfficeOperationsController::class, 'updateClient']);
                Route::delete('/clients/{id}', [OfficeOperationsController::class, 'destroyClient']);
            });

            // Netcoder Campaigns (Email, WhatsApp, Brochure Uploads & Lead Automation)
            Route::prefix('campaigns')->group(function () {
                Route::get('/overview', [CampaignController::class, 'overview']);
                Route::get('/', [CampaignController::class, 'index']);
                Route::post('/', [CampaignController::class, 'store']);
                Route::post('/upload', [CampaignController::class, 'uploadAsset']);
                Route::post('/{id}/send', [CampaignController::class, 'sendNow']);
                Route::post('/{id}/toggle', [CampaignController::class, 'toggleAutomation']);
                Route::get('/{id}/recipients', [CampaignController::class, 'recipients']);
                Route::delete('/{id}', [CampaignController::class, 'destroy']);

                Route::get('/settings', [CampaignController::class, 'settings']);
                Route::post('/settings', [CampaignController::class, 'saveSettings']);
                Route::post('/test-email', [CampaignController::class, 'testEmail']);
                Route::post('/test-whatsapp', [CampaignController::class, 'testWhatsApp']);
            });

            // Users (Students, Instructors, Admins)
            Route::get('/users', [UserManagementController::class, 'index']);
            Route::post('/users', [UserManagementController::class, 'store']);
            Route::get('/users/{id}', [UserManagementController::class, 'show']);
            Route::put('/users/{id}', [UserManagementController::class, 'update']);
            Route::delete('/users/{id}', [UserManagementController::class, 'destroy']);

            Route::get('/students', fn (Request $r) => app(UserManagementController::class)->index($r, 'student'));
            Route::post('/students', fn (Request $r) => app(UserManagementController::class)->store($r, 'student'));
            Route::get('/instructors', fn (Request $r) => app(UserManagementController::class)->index($r, 'instructor'));
            Route::post('/instructors', fn (Request $r) => app(UserManagementController::class)->store($r, 'instructor'));

            // Admin Panel Employee Email Whitelist & Access Configuration
            Route::prefix('employee-access')->group(function () {
                Route::get('/', [EmployeeAccessController::class, 'index']);
                Route::post('/', [EmployeeAccessController::class, 'store']);
                Route::post('/bulk', [EmployeeAccessController::class, 'bulkAuthorize']);
                Route::put('/{id}', [EmployeeAccessController::class, 'update']);
                Route::post('/{id}/toggle', [EmployeeAccessController::class, 'toggleStatus']);
                Route::delete('/{id}', [EmployeeAccessController::class, 'destroy']);
                Route::post('/firebase', [EmployeeAccessController::class, 'saveFirebase']);
            });

            // Complete Institute & Student Management System
            Route::prefix('institute')->group(function () {
                Route::get('/overview', [InstituteStudentController::class, 'overview']);
                Route::get('/students', [InstituteStudentController::class, 'index']);
                Route::post('/students', [InstituteStudentController::class, 'store']);
                Route::get('/students/{id}', [InstituteStudentController::class, 'show']);
                Route::put('/students/{id}', [InstituteStudentController::class, 'update']);
                Route::post('/students/{id}/collect-fee', [InstituteStudentController::class, 'collectFee']);
                Route::get('/fee-ledger', [InstituteStudentController::class, 'feeLedger']);
            });

            // Categories & Courses
            Route::get('/categories', [CategoryController::class, 'index']);
            Route::post('/categories', [CategoryController::class, 'store']);
            Route::put('/categories/{id}', [CategoryController::class, 'update']);
            Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);

            Route::get('/courses', [CourseController::class, 'index']);
            Route::post('/courses', [CourseController::class, 'store']);
            Route::get('/courses/{id}', [CourseController::class, 'show']);
            Route::put('/courses/{id}', [CourseController::class, 'update']);
            Route::delete('/courses/{id}', [CourseController::class, 'destroy']);
            Route::post('/courses/{courseId}/modules', [CourseController::class, 'storeModule']);
            Route::post('/courses/{courseId}/lessons', [CourseController::class, 'storeLesson']);
            Route::post('/courses/{courseId}/materials', [CourseController::class, 'storeMaterial']);

            // Batches & Enrollments
            Route::get('/batches', [BatchController::class, 'index']);
            Route::post('/batches', [BatchController::class, 'store']);
            Route::get('/batches/{id}', [BatchController::class, 'show']);
            Route::put('/batches/{id}', [BatchController::class, 'update']);
            Route::delete('/batches/{id}', [BatchController::class, 'destroy']);
            Route::post('/batches/{id}/enroll', [BatchController::class, 'enrollStudent']);

            Route::get('/enrollments', [EnrollmentController::class, 'index']);
            Route::post('/enrollments', [EnrollmentController::class, 'store']);
            Route::put('/enrollments/{id}', [EnrollmentController::class, 'update']);
            Route::delete('/enrollments/{id}', [EnrollmentController::class, 'destroy']);

            // Live Classes & Attendance
            Route::get('/live-classes', [LiveClassController::class, 'index']);
            Route::post('/live-classes', [LiveClassController::class, 'store']);
            Route::get('/live-classes/{id}', [LiveClassController::class, 'show']);
            Route::put('/live-classes/{id}', [LiveClassController::class, 'update']);
            Route::delete('/live-classes/{id}', [LiveClassController::class, 'destroy']);
            Route::post('/live-classes/{id}/reschedule', [LiveClassController::class, 'reschedule']);
            Route::post('/live-classes/{id}/cancel', [LiveClassController::class, 'cancel']);
            Route::post('/live-classes/{id}/reminder', [LiveClassController::class, 'sendReminder']);
            Route::post('/live-classes/{id}/recording', [LiveClassController::class, 'attachRecording']);
            Route::post('/live-classes/{id}/attendance', [LiveClassController::class, 'markAttendance']);

            Route::get('/attendance', [AttendanceController::class, 'index']);
            Route::post('/attendance/bulk', [AttendanceController::class, 'bulkStore']);
            Route::put('/attendance/{id}', [AttendanceController::class, 'update']);

            // Assignments, Question Bank, Exams, Results, Certificates
            Route::get('/assignments', [AssignmentController::class, 'index']);
            Route::post('/assignments', [AssignmentController::class, 'store']);
            Route::get('/assignments/{id}', [AssignmentController::class, 'show']);
            Route::put('/assignments/{id}', [AssignmentController::class, 'update']);
            Route::delete('/assignments/{id}', [AssignmentController::class, 'destroy']);
            Route::get('/assignments/{id}/submissions', [AssignmentController::class, 'submissions']);
            Route::post('/submissions/{submissionId}/grade', [AssignmentController::class, 'gradeSubmission']);

            Route::get('/question-bank', [QuestionBankController::class, 'index']);
            Route::post('/question-bank', [QuestionBankController::class, 'store']);
            Route::put('/question-bank/{id}', [QuestionBankController::class, 'update']);
            Route::delete('/question-bank/{id}', [QuestionBankController::class, 'destroy']);

            Route::get('/exams', [ExamController::class, 'index']);
            Route::post('/exams', [ExamController::class, 'store']);
            Route::get('/exams/{id}', [ExamController::class, 'show']);
            Route::put('/exams/{id}', [ExamController::class, 'update']);
            Route::delete('/exams/{id}', [ExamController::class, 'destroy']);
            Route::post('/exams/{id}/questions', [ExamController::class, 'syncQuestions']);

            Route::get('/results', [ExamController::class, 'results']);
            Route::post('/results/{attemptId}/grade', [ExamController::class, 'gradeAttempt']);

            Route::get('/certificates', [CertificateController::class, 'index']);
            Route::post('/certificates/issue', [CertificateController::class, 'issue']);
            Route::post('/certificates/{id}/revoke', [CertificateController::class, 'revoke']);

            // Payments, Subscriptions, Coupons
            Route::get('/payments', [BillingController::class, 'payments']);
            Route::post('/payments', [BillingController::class, 'storePayment']);
            Route::post('/payments/{id}/refund', [BillingController::class, 'refundPayment']);

            Route::get('/subscription-plans', [BillingController::class, 'subscriptionPlans']);
            Route::post('/subscription-plans', [BillingController::class, 'storePlan']);
            Route::get('/subscriptions', [BillingController::class, 'subscriptions']);
            Route::post('/subscriptions/{id}/cancel', [BillingController::class, 'cancelSubscription']);

            Route::get('/coupons', [BillingController::class, 'coupons']);
            Route::post('/coupons', [BillingController::class, 'storeCoupon']);
            Route::post('/coupons/{id}/toggle', [BillingController::class, 'toggleCoupon']);
            Route::delete('/coupons/{id}', [BillingController::class, 'destroyCoupon']);

            // Notifications, Announcements, Tickets, Roles, Settings, Audit Logs
            Route::get('/notifications', [OperationsController::class, 'notificationsIndex']);
            Route::post('/notifications/broadcast', [OperationsController::class, 'broadcastNotification']);

            Route::get('/announcements', [OperationsController::class, 'announcementsIndex']);
            Route::post('/announcements', [OperationsController::class, 'storeAnnouncement']);
            Route::delete('/announcements/{id}', [OperationsController::class, 'destroyAnnouncement']);

            Route::put('/support-tickets/{id}', [OperationsController::class, 'updateTicketStatus']);

            Route::get('/roles', [OperationsController::class, 'rolesIndex']);
            Route::put('/roles/{roleId}/permissions', [OperationsController::class, 'syncRolePermissions']);

            Route::get('/settings', [OperationsController::class, 'settingsIndex']);
            Route::put('/settings', [OperationsController::class, 'updateSettings']);

            Route::get('/audit-logs', [OperationsController::class, 'auditLogs']);

            // Biometric Device Configuration, User Mappings & Punch Logs
            Route::prefix('biometric')->group(function () {
                Route::get('/devices', [BiometricDeviceController::class, 'indexDevices']);
                Route::post('/devices', [BiometricDeviceController::class, 'storeDevice']);
                Route::put('/devices/{id}', [BiometricDeviceController::class, 'updateDevice']);
                Route::post('/devices/{id}/regenerate-key', [BiometricDeviceController::class, 'regenerateKey']);
                Route::post('/devices/{id}/test', [BiometricDeviceController::class, 'testDevice']);
                Route::delete('/devices/{id}', [BiometricDeviceController::class, 'destroyDevice']);

                Route::get('/mappings', [BiometricDeviceController::class, 'indexMappings']);
                Route::post('/mappings', [BiometricDeviceController::class, 'storeMapping']);
                Route::delete('/mappings/{id}', [BiometricDeviceController::class, 'destroyMapping']);

                Route::get('/logs', [BiometricDeviceController::class, 'indexLogs']);
                Route::post('/logs/simulate', [BiometricDeviceController::class, 'simulatePunch']);
            });

            // Super Admin Master Control Center (/superadmin)
            Route::prefix('superadmin')
                ->middleware('role:super_admin')
                ->group(function () {
                    Route::get('/overview', [SuperAdminController::class, 'overview']);
                    Route::get('/staff', [SuperAdminController::class, 'staffIndex']);
                    Route::post('/staff', [SuperAdminController::class, 'storeStaff']);
                    Route::put('/staff/{id}', [SuperAdminController::class, 'updateStaff']);
                    Route::post('/staff/{id}/reset-password', [SuperAdminController::class, 'resetPassword']);
                    Route::post('/staff/{id}/toggle-status', [SuperAdminController::class, 'toggleStatus']);
                    Route::post('/staff/{id}/revoke-sessions', [SuperAdminController::class, 'revokeSessions']);
                    Route::delete('/staff/{id}', [SuperAdminController::class, 'destroyStaff']);
                    Route::post('/broadcast-staff', [SuperAdminController::class, 'broadcastStaffNotice']);
                    Route::get('/firebase-config', [SuperAdminController::class, 'firebaseConfigIndex']);
                    Route::post('/firebase-config', [SuperAdminController::class, 'saveFirebaseConfig']);
                });
        });

    // Instructor Portal APIs
    Route::prefix('instructor')
        ->middleware(['auth:sanctum', 'role:instructor,admin,super_admin'])
        ->group(function () {
            Route::get('/dashboard', [InstructorPortalController::class, 'dashboard']);
            Route::get('/courses', [InstructorPortalController::class, 'courses']);
            Route::post('/courses/{courseId}/modules', [InstructorPortalController::class, 'storeModule']);
            Route::post('/courses/{courseId}/lessons', [InstructorPortalController::class, 'storeLesson']);
            Route::post('/courses/{courseId}/materials', [InstructorPortalController::class, 'uploadMaterial']);

            Route::get('/live-classes', [InstructorPortalController::class, 'liveClasses']);
            Route::post('/live-classes', [InstructorPortalController::class, 'scheduleLiveClass']);
            Route::post('/live-classes/{id}/reschedule', [InstructorPortalController::class, 'rescheduleLiveClass']);
            Route::post('/live-classes/{id}/cancel', [InstructorPortalController::class, 'cancelLiveClass']);
            Route::post('/live-classes/{id}/recording', [InstructorPortalController::class, 'attachRecording']);
            Route::get('/recordings', [InstructorPortalController::class, 'recordings']);

            Route::get('/students', [InstructorPortalController::class, 'students']);
            Route::get('/attendance', [InstructorPortalController::class, 'attendance']);
            Route::post('/attendance', [InstructorPortalController::class, 'markAttendance']);

            Route::get('/assignments', [InstructorPortalController::class, 'assignments']);
            Route::post('/assignments', [InstructorPortalController::class, 'storeAssignment']);
            Route::get('/assignments/{assignmentId}/submissions', [InstructorPortalController::class, 'assignmentSubmissions']);
            Route::post('/submissions/{submissionId}/grade', [InstructorPortalController::class, 'gradeSubmission']);

            Route::get('/exams', [InstructorPortalController::class, 'exams']);
            Route::post('/exams', [InstructorPortalController::class, 'storeExam']);
            Route::get('/results', [InstructorPortalController::class, 'results']);
            Route::post('/results/{attemptId}/grade', [InstructorPortalController::class, 'gradeAttempt']);

            Route::get('/announcements', [InstructorPortalController::class, 'announcements']);
            Route::post('/announcements', [InstructorPortalController::class, 'storeAnnouncement']);
            Route::get('/reports', [InstructorPortalController::class, 'reports']);
        });

    // Student Portal APIs
    Route::prefix('student')
        ->middleware(['auth:sanctum', 'role:student,admin,super_admin'])
        ->group(function () {
            Route::get('/dashboard', [StudentPortalController::class, 'dashboard']);
            Route::get('/courses', [StudentPortalController::class, 'courses']);
            Route::get('/courses/{courseId}/player', [StudentPortalController::class, 'coursePlayer']);
            Route::post('/lessons/{lessonId}/progress', [StudentPortalController::class, 'recordLessonProgress']);
            Route::get('/study-materials', [StudentPortalController::class, 'studyMaterials']);

            Route::get('/live-classes', [StudentPortalController::class, 'liveClasses']);
            Route::post('/live-classes/{id}/join', [StudentPortalController::class, 'joinLiveClass']);
            Route::get('/calendar', [StudentPortalController::class, 'calendar']);
            Route::get('/attendance', [StudentPortalController::class, 'attendance']);

            Route::get('/assignments', [StudentPortalController::class, 'assignments']);
            Route::post('/assignments/{assignmentId}/submit', [StudentPortalController::class, 'submitAssignment']);

            Route::get('/exams', [StudentPortalController::class, 'exams']);
            Route::post('/exams/{examId}/start', [StudentPortalController::class, 'startExam']);
            Route::post('/exam-attempts/{attemptId}/submit', [StudentPortalController::class, 'submitExam']);
            Route::get('/results', [StudentPortalController::class, 'results']);
            Route::get('/certificates', [StudentPortalController::class, 'certificates']);

            Route::get('/payments', [StudentPortalController::class, 'payments']);
            Route::post('/checkout/course', [StudentPortalController::class, 'checkoutCourse']);
            Route::post('/checkout/subscription', [StudentPortalController::class, 'checkoutSubscription']);
        });

    // NetChat (Team Channels, Groups, Direct Messages & Threads)
    Route::prefix('team-chat')
        ->middleware(['auth:sanctum', 'role:employee,instructor,admin,super_admin'])
        ->group(function () {
            Route::get('/bootstrap', [TeamChatController::class, 'bootstrap']);
            Route::post('/channels', [TeamChatController::class, 'createChannel']);
            Route::put('/channels/{channelId}', [TeamChatController::class, 'updateChannel']);
            Route::delete('/channels/{channelId}', [TeamChatController::class, 'destroyChannel']);
            Route::get('/channels/{channelId}/members', [TeamChatController::class, 'channelMembers']);
            Route::post('/channels/{channelId}/members', [TeamChatController::class, 'addMember']);
            Route::delete('/channels/{channelId}/members/{userId}', [TeamChatController::class, 'removeMember']);
            Route::post('/channels/{channelId}/read', [TeamChatController::class, 'markRead']);
            Route::post('/dm', [TeamChatController::class, 'openDirectMessage']);
            Route::get('/channels/{channelId}/messages', [TeamChatController::class, 'messages']);
            Route::post('/channels/{channelId}/messages', [TeamChatController::class, 'sendMessage']);
            Route::put('/messages/{messageId}', [TeamChatController::class, 'updateMessage']);
            Route::get('/messages/{messageId}/thread', [TeamChatController::class, 'thread']);
            Route::post('/messages/{messageId}/react', [TeamChatController::class, 'toggleReaction']);
            Route::post('/messages/{messageId}/pin', [TeamChatController::class, 'togglePin']);
            Route::delete('/messages/{messageId}', [TeamChatController::class, 'destroyMessage']);
        });

    // Faculty & Employee Portal APIs (accessible via /employee-login)
    Route::prefix('employee')
        ->middleware(['auth:sanctum', 'role:employee,instructor,admin,super_admin'])
        ->group(function () {
            Route::get('/dashboard', [EmployeePortalController::class, 'dashboard']);
            Route::get('/tasks', [EmployeePortalController::class, 'tasks']);
            Route::post('/tasks', [EmployeePortalController::class, 'storeTask']);
            Route::put('/tasks/{id}', [EmployeePortalController::class, 'updateTaskStatus']);
            Route::get('/tasks/{id}/comments', [EmployeePortalController::class, 'taskComments']);
            Route::post('/tasks/{id}/comments', [EmployeePortalController::class, 'addTaskComment']);
            Route::get('/attendance', [EmployeePortalController::class, 'attendance']);
            Route::post('/attendance/check-in', [EmployeePortalController::class, 'checkIn']);
            Route::post('/attendance/check-out', [EmployeePortalController::class, 'checkOut']);
            Route::get('/leaves', [EmployeePortalController::class, 'leaves']);
            Route::post('/leaves', [EmployeePortalController::class, 'applyLeave']);
            Route::get('/salaries', [EmployeePortalController::class, 'salaries']);
        });
});
