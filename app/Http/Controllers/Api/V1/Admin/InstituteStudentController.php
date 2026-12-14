<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Batch;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\StudentAdmission;
use App\Models\StudentFeeTransaction;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EnrollmentService;
use App\Services\InstituteAndChatSchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InstituteStudentController extends Controller
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    public function overview(): JsonResponse
    {
        InstituteAndChatSchemaService::ensureStudentAdmissionsBackfilled();

        $totalStudents = User::query()->where('role', User::ROLE_STUDENT)->count();
        $activeStudents = User::query()->where('role', User::ROLE_STUDENT)->where('status', 'active')->count();
        $activeBatches = Batch::query()->whereIn('status', ['active', 'upcoming'])->count();

        $feeAgg = StudentAdmission::query()
            ->selectRaw("
                COALESCE(SUM(GREATEST(0, fee_total - fee_discount)), 0) as total_collectible,
                COALESCE(SUM(fee_paid), 0) as total_collected,
                SUM(CASE WHEN fee_paid >= GREATEST(0, fee_total - fee_discount) AND fee_total > 0 THEN 1 ELSE 0 END) as fully_paid_count,
                SUM(CASE WHEN fee_paid < GREATEST(0, fee_total - fee_discount) THEN 1 ELSE 0 END) as pending_fee_students
            ")
            ->first();

        $totalCollectible = (float) ($feeAgg->total_collectible ?? 0);
        $totalCollected = (float) ($feeAgg->total_collected ?? 0);
        $pendingFeeAmount = max(0, $totalCollectible - $totalCollected);

        $todayAttTotal = Attendance::query()->whereDate('attendance_date', now()->toDateString())->count();
        $todayAttPresent = Attendance::query()
            ->whereDate('attendance_date', now()->toDateString())
            ->whereIn('status', ['present', 'late', 'excused'])
            ->count();
        $attendanceRate = $todayAttTotal > 0 ? round(($todayAttPresent / $todayAttTotal) * 100, 1) : 100;

        $recentReceipts = StudentFeeTransaction::query()
            ->with(['student:id,name,email', 'collector:id,name'])
            ->latest()
            ->limit(8)
            ->get();

        $batchSummary = Batch::query()
            ->with(['course:id,title', 'instructor:id,name'])
            ->withCount('enrollments')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $courses = Course::query()->select('id', 'title', 'price', 'status')->orderBy('title')->get();
        $batches = Batch::query()->select('id', 'course_id', 'name', 'code', 'status', 'schedule_summary')->orderByDesc('id')->get();

        return response()->json([
            'data' => [
                'kpis' => [
                    'total_students' => $totalStudents,
                    'active_students' => $activeStudents,
                    'active_batches' => $activeBatches,
                    'total_collectible' => $totalCollectible,
                    'total_collected' => $totalCollected,
                    'pending_fee_amount' => $pendingFeeAmount,
                    'fully_paid_count' => (int) ($feeAgg->fully_paid_count ?? 0),
                    'pending_fee_students' => (int) ($feeAgg->pending_fee_students ?? 0),
                    'attendance_rate' => $attendanceRate,
                    'certificates_issued' => Certificate::query()->where('status', 'issued')->count(),
                ],
                'recent_receipts' => $recentReceipts,
                'batches_summary' => $batchSummary,
                'courses' => $courses,
                'batches' => $batches,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        InstituteAndChatSchemaService::ensureStudentAdmissionsBackfilled();

        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();
        $batchId = $request->integer('batch_id');
        $courseId = $request->integer('course_id');
        $feeStatus = $request->string('fee_status')->toString();

        $query = User::query()
            ->where('role', User::ROLE_STUDENT)
            ->with([
                'studentAdmission.course:id,title,price',
                'studentAdmission.batch:id,name,code,schedule_summary',
            ])
            ->withCount(['enrollments', 'certificates', 'attendances'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($batchId > 0, fn ($q) => $q->whereHas('studentAdmission', fn ($a) => $a->where('batch_id', $batchId)))
            ->when($courseId > 0, fn ($q) => $q->whereHas('studentAdmission', fn ($a) => $a->where('course_id', $courseId)))
            ->when($feeStatus === 'paid', fn ($q) => $q->whereHas('studentAdmission', fn ($a) => $a->whereRaw('fee_paid >= GREATEST(0, fee_total - fee_discount)')))
            ->when($feeStatus === 'due', fn ($q) => $q->whereHas('studentAdmission', fn ($a) => $a->whereRaw('fee_paid < GREATEST(0, fee_total - fee_discount)')))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhereHas('studentAdmission', fn ($a) => $a->where('roll_number', 'like', "%{$search}%")
                            ->orWhere('guardian_name', 'like', "%{$search}%")
                            ->orWhere('city', 'like', "%{$search}%"));
                });
            })
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:3', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', Rule::in(['active', 'suspended', 'pending'])],
            'roll_number' => ['nullable', 'string', 'max:40', 'unique:student_admissions,roll_number'],
            'guardian_name' => ['nullable', 'string', 'max:120'],
            'guardian_phone' => ['nullable', 'string', 'max:32'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'admission_date' => ['nullable', 'date'],
            'fee_total' => ['nullable', 'numeric', 'min:0'],
            'fee_discount' => ['nullable', 'numeric', 'min:0'],
            'initial_paid' => ['nullable', 'numeric', 'min:0'],
            'payment_mode' => ['nullable', Rule::in(['upi', 'cash', 'bank_transfer', 'card'])],
            'installment_plan' => ['nullable', Rule::in(['full', 'two_part', 'monthly', 'custom'])],
            'next_fee_due_date' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:1500'],
        ]);

        $student = DB::transaction(function () use ($validated, $request) {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password'] ?? '123'),
                'role' => User::ROLE_STUDENT,
                'phone' => $validated['phone'] ?? null,
                'headline' => 'Netcoder Institute Student',
                'status' => $validated['status'] ?? 'active',
                'email_verified_at' => now(),
            ]);

            $roll = ! empty($validated['roll_number'])
                ? strtoupper(trim($validated['roll_number']))
                : 'NC-STU-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT);

            $initialPaid = (float) ($validated['initial_paid'] ?? 0);
            $feeTotal = (float) ($validated['fee_total'] ?? 0);
            if ($feeTotal <= 0 && ! empty($validated['course_id'])) {
                $feeTotal = (float) (Course::query()->whereKey($validated['course_id'])->value('price') ?? 0);
            }

            $admission = StudentAdmission::query()->create([
                'user_id' => $user->id,
                'roll_number' => $roll,
                'guardian_name' => $validated['guardian_name'] ?? null,
                'guardian_phone' => $validated['guardian_phone'] ?? null,
                'city' => $validated['city'] ?? null,
                'address' => $validated['address'] ?? null,
                'course_id' => $validated['course_id'] ?? null,
                'batch_id' => $validated['batch_id'] ?? null,
                'admission_date' => $validated['admission_date'] ?? now()->toDateString(),
                'fee_total' => $feeTotal,
                'fee_discount' => (float) ($validated['fee_discount'] ?? 0),
                'fee_paid' => $initialPaid,
                'installment_plan' => $validated['installment_plan'] ?? 'two_part',
                'next_fee_due_date' => $validated['next_fee_due_date'] ?? null,
                'academic_status' => 'active',
                'remarks' => $validated['remarks'] ?? null,
            ]);

            if ($initialPaid > 0) {
                StudentFeeTransaction::query()->create([
                    'student_id' => $user->id,
                    'admission_id' => $admission->id,
                    'receipt_number' => 'NC-FEE-'.strtoupper(Str::random(6)),
                    'amount' => $initialPaid,
                    'payment_mode' => $validated['payment_mode'] ?? 'upi',
                    'payment_date' => $validated['admission_date'] ?? now()->toDateString(),
                    'fee_type' => 'admission',
                    'notes' => 'Initial admission fee receipt',
                    'collected_by' => $request->user()->id,
                ]);
            }

            if (! empty($validated['course_id'])) {
                $this->enrollments->enroll($user, (int) $validated['course_id'], $validated['batch_id'] ?? null);
            }

            return $user->load(['studentAdmission.course:id,title', 'studentAdmission.batch:id,name,code']);
        });

        AuditLogger::log('institute.student_admitted', "Admitted student {$student->name} ({$student->studentAdmission?->roll_number})", $student, null, null, $request->user()->id, $request);

        return response()->json([
            'message' => 'Student admission created cleanly.',
            'data' => $student,
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        InstituteAndChatSchemaService::ensureStudentAdmissionsBackfilled();

        $student = User::query()
            ->where('role', User::ROLE_STUDENT)
            ->with([
                'studentAdmission.course:id,title,price',
                'studentAdmission.batch:id,name,code,schedule_summary',
                'enrollments.course:id,title,slug',
                'enrollments.batch:id,name,code',
                'studentFeeTransactions' => fn ($q) => $q->with('collector:id,name')->latest('payment_date')->latest('id'),
                'attendances' => fn ($q) => $q->latest('attendance_date')->limit(25),
                'examAttempts.exam:id,title',
                'certificates.course:id,title',
            ])
            ->withCount(['enrollments', 'attendances', 'certificates'])
            ->findOrFail($id);

        return response()->json(['data' => $student]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();

        $user = User::query()->where('role', User::ROLE_STUDENT)->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:3', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'status' => ['sometimes', Rule::in(['active', 'suspended', 'pending'])],
            'roll_number' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('student_admissions', 'roll_number')->ignore($user->studentAdmission?->id),
            ],
            'guardian_name' => ['nullable', 'string', 'max:120'],
            'guardian_phone' => ['nullable', 'string', 'max:32'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'fee_total' => ['nullable', 'numeric', 'min:0'],
            'fee_discount' => ['nullable', 'numeric', 'min:0'],
            'installment_plan' => ['nullable', Rule::in(['full', 'two_part', 'monthly', 'custom'])],
            'next_fee_due_date' => ['nullable', 'date'],
            'academic_status' => ['nullable', Rule::in(['active', 'completed', 'dropped', 'on_hold'])],
            'remarks' => ['nullable', 'string', 'max:1500'],
        ]);

        DB::transaction(function () use ($user, $validated) {
            $userPayload = array_filter([
                'name' => $validated['name'] ?? null,
                'email' => isset($validated['email']) ? strtolower(trim($validated['email'])) : null,
                'phone' => array_key_exists('phone', $validated) ? $validated['phone'] : $user->phone,
                'status' => $validated['status'] ?? $user->status,
            ], fn ($v) => $v !== null);

            if (! empty($validated['password'])) {
                $userPayload['password'] = Hash::make($validated['password']);
            }
            $user->update($userPayload);

            $admission = $user->studentAdmission;
            $admData = [
                'roll_number' => $validated['roll_number'] ?? $admission?->roll_number ?? ('NC-STU-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT)),
                'guardian_name' => array_key_exists('guardian_name', $validated) ? $validated['guardian_name'] : $admission?->guardian_name,
                'guardian_phone' => array_key_exists('guardian_phone', $validated) ? $validated['guardian_phone'] : $admission?->guardian_phone,
                'city' => array_key_exists('city', $validated) ? $validated['city'] : $admission?->city,
                'address' => array_key_exists('address', $validated) ? $validated['address'] : $admission?->address,
                'course_id' => array_key_exists('course_id', $validated) ? $validated['course_id'] : $admission?->course_id,
                'batch_id' => array_key_exists('batch_id', $validated) ? $validated['batch_id'] : $admission?->batch_id,
                'fee_total' => $validated['fee_total'] ?? $admission?->fee_total ?? 0,
                'fee_discount' => $validated['fee_discount'] ?? $admission?->fee_discount ?? 0,
                'installment_plan' => $validated['installment_plan'] ?? $admission?->installment_plan ?? 'two_part',
                'next_fee_due_date' => array_key_exists('next_fee_due_date', $validated) ? $validated['next_fee_due_date'] : $admission?->next_fee_due_date,
                'academic_status' => $validated['academic_status'] ?? $admission?->academic_status ?? 'active',
                'remarks' => array_key_exists('remarks', $validated) ? $validated['remarks'] : $admission?->remarks,
            ];

            StudentAdmission::query()->updateOrCreate(['user_id' => $user->id], $admData);

            if (! empty($validated['course_id'])) {
                $this->enrollments->enroll($user, (int) $validated['course_id'], $validated['batch_id'] ?? null);
            }
        });

        return response()->json([
            'message' => 'Student profile updated.',
            'data' => $user->fresh(['studentAdmission.course:id,title', 'studentAdmission.batch:id,name,code']),
        ]);
    }

    public function collectFee(Request $request, int $id): JsonResponse
    {
        InstituteAndChatSchemaService::ensureStudentAdmissionsBackfilled();
        $student = User::query()->where('role', User::ROLE_STUDENT)->findOrFail($id);
        $admission = $student->studentAdmission;

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_mode' => ['required', Rule::in(['upi', 'cash', 'bank_transfer', 'card'])],
            'payment_date' => ['nullable', 'date'],
            'fee_type' => ['nullable', Rule::in(['admission', 'tuition', 'installment', 'exam', 'certificate', 'other'])],
            'next_fee_due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $receipt = DB::transaction(function () use ($student, $admission, $validated, $request) {
            if (! $admission) {
                $admission = StudentAdmission::query()->create([
                    'user_id' => $student->id,
                    'roll_number' => 'NC-STU-'.str_pad((string) $student->id, 4, '0', STR_PAD_LEFT),
                    'admission_date' => now()->toDateString(),
                    'fee_total' => (float) $validated['amount'],
                    'fee_paid' => 0,
                ]);
            }

            $tx = StudentFeeTransaction::query()->create([
                'student_id' => $student->id,
                'admission_id' => $admission->id,
                'receipt_number' => 'NC-FEE-'.now()->format('ymd').'-'.strtoupper(Str::random(4)),
                'amount' => $validated['amount'],
                'payment_mode' => $validated['payment_mode'],
                'payment_date' => $validated['payment_date'] ?? now()->toDateString(),
                'fee_type' => $validated['fee_type'] ?? 'installment',
                'notes' => $validated['notes'] ?? null,
                'collected_by' => $request->user()->id,
            ]);

            $admission->increment('fee_paid', (float) $validated['amount']);
            if (array_key_exists('next_fee_due_date', $validated)) {
                $admission->update(['next_fee_due_date' => $validated['next_fee_due_date']]);
            }

            return $tx->load(['student:id,name,email', 'collector:id,name']);
        });

        AuditLogger::log('institute.fee_collected', "Collected ₹{$receipt->amount} from {$student->name} ({$receipt->receipt_number})", $receipt, null, null, $request->user()->id, $request);

        return response()->json([
            'message' => "Fee receipt {$receipt->receipt_number} recorded.",
            'data' => $receipt,
        ], 201);
    }

    public function feeLedger(Request $request): JsonResponse
    {
        InstituteAndChatSchemaService::ensureTables();
        $search = trim($request->string('search')->toString());

        $rows = StudentFeeTransaction::query()
            ->with(['student:id,name,email,phone', 'admission:id,roll_number', 'collector:id,name'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where('receipt_number', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            })
            ->latest('payment_date')
            ->latest('id')
            ->paginate($request->integer('per_page', 20));

        return response()->json($rows);
    }
}
