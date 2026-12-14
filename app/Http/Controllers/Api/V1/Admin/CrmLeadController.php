<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CrmBackup;
use App\Models\CrmLead;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CampaignDispatchService;
use App\Services\CrmBackupService;
use App\Services\EnrollmentService;
use App\Services\SpreadsheetLeadParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrmLeadController extends Controller
{
    public function __construct(
        private readonly SpreadsheetLeadParser $parser,
        private readonly EnrollmentService $enrollments,
        private readonly CrmBackupService $backups,
        private readonly CampaignDispatchService $campaigns,
    ) {}

    public function dashboard(): JsonResponse
    {
        $this->ensureCrmTable();

        $countsRow = CrmLead::query()
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) as new_count,
                SUM(CASE WHEN status = 'called' THEN 1 ELSE 0 END) as called_count,
                SUM(CASE WHEN status = 'interested' THEN 1 ELSE 0 END) as interested_count,
                SUM(CASE WHEN status = 'follow_up' THEN 1 ELSE 0 END) as follow_up_count,
                SUM(CASE WHEN status = 'no_answer' THEN 1 ELSE 0 END) as no_answer_count,
                SUM(CASE WHEN status = 'not_interested' THEN 1 ELSE 0 END) as not_interested_count,
                SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) as converted_count,
                COALESCE(SUM(call_count), 0) as total_calls
            ")
            ->first();

        $total = (int) ($countsRow->total ?? 0);
        $converted = (int) ($countsRow->converted_count ?? 0);
        $dueFollowUps = CrmLead::query()
            ->whereIn('status', ['follow_up', 'interested', 'called'])
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', now()->endOfDay())
            ->count();

        $bySource = CrmLead::query()
            ->selectRaw("source, COUNT(*) as total, SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) as converted")
            ->groupBy('source')
            ->orderByDesc('total')
            ->get();

        $byMarketer = CrmLead::query()
            ->selectRaw("
                COALESCE(NULLIF(assigned_name, ''), 'Unassigned') as marketer,
                COUNT(*) as total_leads,
                COALESCE(SUM(call_count), 0) as total_calls,
                SUM(CASE WHEN status = 'interested' THEN 1 ELSE 0 END) as interested,
                SUM(CASE WHEN status = 'not_interested' THEN 1 ELSE 0 END) as not_interested,
                SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) as converted
            ")
            ->groupBy('marketer')
            ->orderByDesc('total_leads')
            ->get();

        $recentCalls = CrmLead::query()
            ->with(['course:id,title', 'convertedUser:id,name,email'])
            ->whereNotNull('last_called_at')
            ->orderByDesc('last_called_at')
            ->limit(8)
            ->get();

        return response()->json([
            'data' => [
                'kpis' => [
                    'total_leads' => $total,
                    'new_leads' => (int) ($countsRow->new_count ?? 0),
                    'called' => (int) ($countsRow->called_count ?? 0),
                    'interested' => (int) ($countsRow->interested_count ?? 0),
                    'follow_up' => (int) ($countsRow->follow_up_count ?? 0),
                    'no_answer' => (int) ($countsRow->no_answer_count ?? 0),
                    'not_interested' => (int) ($countsRow->not_interested_count ?? 0),
                    'converted' => $converted,
                    'total_calls' => (int) ($countsRow->total_calls ?? 0),
                    'due_follow_ups' => $dueFollowUps,
                    'conversion_rate' => $total > 0 ? round(($converted / $total) * 100, 1) : 0,
                ],
                'by_source' => $bySource,
                'by_marketer' => $byMarketer,
                'recent_calls' => $recentCalls,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->ensureCrmTable();

        $query = CrmLead::query()
            ->with(['course:id,title', 'assignee:id,name,email', 'convertedUser:id,name,email'])
            ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->string('source')->toString() !== '', fn ($q) => $q->where('source', $request->string('source')->toString()))
            ->when($request->string('marketer')->toString() !== '', fn ($q) => $q->where('assigned_name', 'like', '%'.$request->string('marketer')->toString().'%'))
            ->when($request->string('search')->toString() !== '', function ($q) use ($request) {
                $s = $request->string('search')->toString();
                $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('course_interest', 'like', "%{$s}%")
                    ->orWhere('assigned_name', 'like', "%{$s}%"));
            })
            ->latest();

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'city' => ['nullable', 'string', 'max:100'],
            'course_interest' => ['nullable', 'string', 'max:200'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'source' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', Rule::in(CrmLead::STATUSES)],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_name' => ['nullable', 'string', 'max:120'],
            'next_follow_up_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $courseName = $validated['course_interest'] ?? null;
        if (! $courseName && ! empty($validated['course_id'])) {
            $courseName = Course::query()->whereKey($validated['course_id'])->value('title');
        }

        $lead = CrmLead::query()->create([
            ...$validated,
            'course_interest' => $courseName,
            'source' => $validated['source'] ?? 'manual',
            'status' => $validated['status'] ?? 'new',
            'created_by' => $request->user()->id,
        ]);

        AuditLogger::log('crm_lead.created', "Added CRM lead '{$lead->name}'", $lead, null, $lead->toArray(), $request->user()->id, $request);
        $this->campaigns->triggerLeadAutomation($lead, 'auto_lead_created');

        return response()->json(['message' => 'Lead created.', 'data' => $lead->load(['course:id,title'])], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $lead = CrmLead::query()->findOrFail($id);
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'city' => ['nullable', 'string', 'max:100'],
            'course_interest' => ['nullable', 'string', 'max:200'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'source' => ['sometimes', 'string', 'max:64'],
            'status' => ['sometimes', Rule::in(CrmLead::STATUSES)],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_name' => ['nullable', 'string', 'max:120'],
            'next_follow_up_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $oldStatus = $lead->status;
        $lead->update($validated);

        AuditLogger::log('crm_lead.updated', "Updated CRM lead '{$lead->name}' ({$oldStatus} -> {$lead->status})", $lead, ['status' => $oldStatus], $validated, $request->user()->id, $request);
        if ($oldStatus !== 'interested' && $lead->status === 'interested') {
            $this->campaigns->triggerLeadAutomation($lead, 'auto_lead_interested');
        }

        return response()->json(['message' => 'Lead updated.', 'data' => $lead->fresh(['course:id,title', 'convertedUser:id,name,email'])]);
    }

    public function logCall(Request $request, int $id): JsonResponse
    {
        $lead = CrmLead::query()->findOrFail($id);
        $validated = $request->validate([
            'status' => ['required', Rule::in(CrmLead::STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
            'marketer_name' => ['nullable', 'string', 'max:120'],
            'next_follow_up_at' => ['nullable', 'date'],
        ]);

        $logs = $lead->call_logs_json ?? [];
        array_unshift($logs, [
            'status' => $validated['status'],
            'note' => $validated['note'] ?? '',
            'called_by' => $validated['marketer_name'] ?: ($lead->assigned_name ?: $request->user()->name),
            'called_at' => now()->toIso8601String(),
        ]);

        $oldStatus = $lead->status;
        $lead->update([
            'status' => $validated['status'],
            'assigned_name' => $validated['marketer_name'] ?: $lead->assigned_name,
            'next_follow_up_at' => $validated['next_follow_up_at'] ?? $lead->next_follow_up_at,
            'notes' => ! empty($validated['note']) ? $validated['note'] : $lead->notes,
            'call_count' => $lead->call_count + 1,
            'last_called_at' => now(),
            'call_logs_json' => array_slice($logs, 0, 25),
        ]);

        AuditLogger::log('crm_lead.call_logged', "Logged call for '{$lead->name}' -> {$validated['status']}", $lead, null, $validated, $request->user()->id, $request);
        if ($oldStatus !== 'interested' && $lead->status === 'interested') {
            $this->campaigns->triggerLeadAutomation($lead, 'auto_lead_interested');
        }

        return response()->json(['message' => 'Call status updated.', 'data' => $lead->fresh(['course:id,title', 'convertedUser:id,name,email'])]);
    }

    public function bulkStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1'],
            'lead_ids.*' => ['integer', 'exists:crm_leads,id'],
            'status' => ['required', Rule::in(CrmLead::STATUSES)],
            'assigned_name' => ['nullable', 'string', 'max:120'],
        ]);

        $update = ['status' => $validated['status']];
        if (! empty($validated['assigned_name'])) {
            $update['assigned_name'] = $validated['assigned_name'];
        }

        $count = CrmLead::query()->whereIn('id', $validated['lead_ids'])->update($update);
        AuditLogger::log('crm_lead.bulk_updated', "Updated {$count} CRM leads to {$validated['status']}", null, null, $validated, $request->user()->id, $request);

        return response()->json(['message' => "Updated {$count} leads.", 'updated_count' => $count]);
    }

    public function convertToStudent(Request $request, int $id): JsonResponse
    {
        $lead = CrmLead::query()->findOrFail($id);
        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:180'],
            'password' => ['nullable', 'string', 'min:3'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
        ]);

        $result = DB::transaction(function () use ($lead, $validated, $request) {
            $email = strtolower(trim($validated['email'] ?? $lead->email ?? ''));
            if ($email === '') {
                $slug = Str::slug($lead->name) ?: 'student';
                $email = "{$slug}.lead{$lead->id}@netcoder.in";
            }

            $student = User::query()->where('email', $email)->first();
            if (! $student) {
                $student = User::query()->create([
                    'name' => $lead->name,
                    'email' => $email,
                    'password' => Hash::make($validated['password'] ?? 'Password@123'),
                    'role' => User::ROLE_STUDENT,
                    'phone' => $lead->phone,
                    'headline' => $lead->course_interest ? "Interested in {$lead->course_interest}" : null,
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]);
            }

            $courseId = $validated['course_id'] ?? $lead->course_id;
            if (! $courseId && $lead->course_interest) {
                $courseId = Course::query()
                    ->where('title', 'like', '%'.$lead->course_interest.'%')
                    ->value('id');
            }

            if ($courseId) {
                $this->enrollments->enrollStudent((int) $student->id, (int) $courseId, null, $request->user()->id);
            }

            $lead->update([
                'email' => $email,
                'status' => 'converted',
                'converted_user_id' => $student->id,
                'converted_at' => now(),
                'course_id' => $courseId ?? $lead->course_id,
            ]);

            return ['lead' => $lead->fresh(['course:id,title', 'convertedUser:id,name,email']), 'student' => $student];
        });

        AuditLogger::log('crm_lead.converted', "Converted CRM lead '{$lead->name}' to student #{$result['student']->id}", $lead, null, ['student_id' => $result['student']->id], $request->user()->id, $request);

        return response()->json([
            'message' => "Converted '{$lead->name}' to Student account.",
            'data' => $result['lead'],
            'student' => $result['student'],
        ]);
    }

    public function importSpreadsheet(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'default_source' => ['nullable', 'string', 'max:64'],
            'default_marketer' => ['nullable', 'string', 'max:120'],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'csv');
        $rows = $this->parser->parseUploadedFile($file);

        if (count($rows) === 0) {
            return response()->json(['message' => 'No valid student lead rows found in spreadsheet.'], 422);
        }

        $defaultSource = $request->string('default_source')->toString() ?: ($ext === 'xlsx' || $ext === 'xls' ? 'excel_import' : 'csv_import');
        $defaultMarketer = $request->string('default_marketer')->toString() ?: null;

        $courseMap = Course::query()->pluck('id', 'title')->mapWithKeys(fn ($id, $title) => [strtolower($title) => $id]);

        $imported = 0;
        $updated = 0;
        $createdLeads = [];

        DB::transaction(function () use ($rows, $defaultSource, $defaultMarketer, $courseMap, $request, &$imported, &$updated, &$createdLeads) {
            foreach ($rows as $row) {
                $status = $this->normalizeStatus($row['status'] ?? null);
                $courseInterest = $row['course_interest'] ?? null;
                $courseId = $courseInterest ? ($courseMap[strtolower($courseInterest)] ?? null) : null;

                $existing = null;
                if (! empty($row['email'])) {
                    $existing = CrmLead::query()->where('email', strtolower($row['email']))->first();
                } elseif (! empty($row['phone'])) {
                    $existing = CrmLead::query()->where('phone', $row['phone'])->first();
                }

                $payload = [
                    'name' => $row['name'] ?? 'Student Lead',
                    'phone' => $row['phone'] ?? null,
                    'email' => ! empty($row['email']) ? strtolower($row['email']) : null,
                    'city' => $row['city'] ?? null,
                    'course_interest' => $courseInterest,
                    'course_id' => $courseId,
                    'source' => $row['source'] ?? $defaultSource,
                    'status' => $status,
                    'assigned_name' => $row['assigned_name'] ?? $defaultMarketer,
                    'notes' => $row['notes'] ?? null,
                ];

                if ($existing) {
                    $existing->update(array_filter($payload, fn ($v) => $v !== null));
                    $updated++;
                } else {
                    $createdLeads[] = CrmLead::query()->create([
                        ...$payload,
                        'created_by' => $request->user()->id,
                    ]);
                    $imported++;
                }
            }
        });

        foreach ($createdLeads as $lead) {
            $this->campaigns->triggerLeadAutomation($lead, 'auto_lead_created');
        }

        AuditLogger::log('crm_lead.imported', "Imported {$imported} leads (updated {$updated}) from {$ext}", null, null, ['imported' => $imported, 'updated' => $updated], $request->user()->id, $request);

        return response()->json([
            'message' => "Imported {$imported} new leads and updated {$updated} existing leads.",
            'imported_count' => $imported,
            'updated_count' => $updated,
        ], 201);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        if ($request->boolean('template')) {
            return response()->streamDownload(function () {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Name', 'Phone', 'Email', 'City', 'Course Interest', 'Source', 'Status', 'Marketer', 'Notes']);
                fputcsv($out, ['Aarav Sharma', '+91 9876543210', 'aarav@example.com', 'Dharamshala', 'Full-Stack Laravel & Next.js', 'instagram', 'new', 'Riya', 'Requested evening batch info']);
                fputcsv($out, ['Priya Verma', '+91 9812345678', 'priya@example.com', 'Chandigarh', 'Python & Data Science', 'website', 'interested', 'Karan', 'Interested in weekend cohort']);
                fclose($out);
            }, 'netcoder-crm-leads-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $filename = 'netcoder-crm-leads-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($request) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Name', 'Phone', 'Email', 'City', 'Course Interest', 'Source', 'Status', 'Marketer', 'Calls', 'Last Called', 'Next Follow Up', 'Notes', 'Converted User ID']);

            CrmLead::query()
                ->when($request->string('status')->toString() !== '', fn ($q) => $q->where('status', $request->string('status')->toString()))
                ->orderByDesc('id')
                ->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            $row->id,
                            $row->name,
                            $row->phone,
                            $row->email,
                            $row->city,
                            $row->course_interest,
                            $row->source,
                            $row->status,
                            $row->assigned_name,
                            $row->call_count,
                            $row->last_called_at?->toDateTimeString(),
                            $row->next_follow_up_at?->toDateTimeString(),
                            $row->notes,
                            $row->converted_user_id,
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function bulkDelete(Request $request): JsonResponse
    {
        $this->ensureCrmTable();

        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1'],
            'lead_ids.*' => ['integer', 'exists:crm_leads,id'],
        ]);

        $leads = CrmLead::query()->whereIn('id', $validated['lead_ids'])->get();
        if ($leads->isEmpty()) {
            return response()->json(['message' => 'No matching leads found.'], 404);
        }

        $backup = $this->backups->backupDeletedLeads($leads, $request->user()->id, 'bulk_delete');
        $deletedCount = CrmLead::query()->whereIn('id', $leads->pluck('id'))->delete();

        AuditLogger::log('crm_lead.bulk_deleted', "Bulk deleted {$deletedCount} CRM leads (backup #{$backup->id})", null, null, ['count' => $deletedCount, 'backup_id' => $backup->id], $request->user()->id, $request);

        return response()->json([
            'message' => "Deleted {$deletedCount} leads. Saved 30-day SQL backup (#{$backup->id}).",
            'deleted_count' => $deletedCount,
            'backup_id' => $backup->id,
        ]);
    }

    public function backupsIndex(): JsonResponse
    {
        $this->backups->purgeExpiredBackups();

        $items = CrmBackup::query()
            ->with('creator:id,name')
            ->select(['id', 'backup_type', 'label', 'file_path', 'record_count', 'file_size_bytes', 'created_by', 'expires_at', 'created_at'])
            ->latest()
            ->limit(50)
            ->get()
            ->map(function (CrmBackup $b) {
                return [
                    'id' => $b->id,
                    'backup_type' => $b->backup_type,
                    'label' => $b->label,
                    'file_path' => $b->file_path,
                    'record_count' => $b->record_count,
                    'file_size_bytes' => $b->file_size_bytes,
                    'creator' => $b->creator,
                    'expires_at' => $b->expires_at?->toIso8601String(),
                    'days_remaining' => $b->expires_at ? max(0, (int) ceil(now()->diffInHours($b->expires_at, false) / 24)) : 30,
                    'created_at' => $b->created_at?->toIso8601String(),
                ];
            });

        return response()->json(['data' => $items]);
    }

    public function createBackup(Request $request): JsonResponse
    {
        $this->ensureCrmTable();
        $validated = $request->validate(['label' => ['nullable', 'string', 'max:200']]);

        $backup = $this->backups->createSqlSnapshot($request->user()->id, $validated['label'] ?? null);
        AuditLogger::log('crm_backup.created', "Created CRM SQL backup '{$backup->label}'", $backup, null, ['record_count' => $backup->record_count], $request->user()->id, $request);

        return response()->json([
            'message' => "SQL backup created ({$backup->record_count} leads). Auto-deletes after 30 days.",
            'data' => $backup,
        ], 201);
    }

    public function downloadBackup(int $id): StreamedResponse|JsonResponse
    {
        $this->backups->ensureBackupTable();
        $backup = CrmBackup::query()->findOrFail($id);
        $sql = $backup->sql_content ?? '';
        $filename = 'netcoder-crm-backup-'.$backup->id.'-'.now()->format('Ymd').'.sql';

        return response()->streamDownload(function () use ($sql) {
            echo $sql;
        }, $filename, ['Content-Type' => 'application/sql; charset=UTF-8']);
    }

    public function restoreBackup(Request $request, int $id): JsonResponse
    {
        $this->ensureCrmTable();
        $this->backups->ensureBackupTable();
        $backup = CrmBackup::query()->findOrFail($id);
        $restored = $this->backups->restoreBackup($backup, $request->user()->id);

        AuditLogger::log('crm_backup.restored', "Restored {$restored} leads from backup #{$backup->id}", $backup, null, ['restored' => $restored], $request->user()->id, $request);

        return response()->json([
            'message' => "Restored {$restored} student lead(s) into CRM database.",
            'restored_count' => $restored,
        ]);
    }

    public function destroyBackup(Request $request, int $id): JsonResponse
    {
        $this->backups->ensureBackupTable();
        $backup = CrmBackup::query()->findOrFail($id);
        if ($backup->file_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($backup->file_path)) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($backup->file_path);
        }
        $backup->delete();
        AuditLogger::log('crm_backup.deleted', "Permanently deleted CRM backup #{$id}", null, null, null, $request->user()->id, $request);

        return response()->json(['message' => 'Backup permanently deleted.']);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $lead = CrmLead::query()->findOrFail($id);
        $backup = $this->backups->backupDeletedLeads([$lead], $request->user()->id, 'single_delete');
        $lead->delete();
        AuditLogger::log('crm_lead.deleted', "Deleted CRM lead '{$lead->name}' (backup #{$backup->id})", $lead, null, ['backup_id' => $backup->id], $request->user()->id, $request);

        return response()->json(['message' => 'Lead deleted and backed up for 30 days.']);
    }

    private function ensureCrmTable(): void
    {
        if (Schema::hasTable('crm_leads')) {
            return;
        }

        try {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/2026_11_27_000008_create_crm_leads_table.php',
                '--force' => true,
            ]);
        } catch (\Throwable) {
            // Another concurrent request may have just created the table.
        }

        if (Schema::hasTable('crm_leads')) {
            CrmLead::seedDefaultsIfEmpty();
        }
    }

    private function normalizeStatus(?string $raw): string
    {
        if (! $raw) {
            return 'new';
        }
        $norm = str_replace([' ', '-'], '_', strtolower(trim($raw)));

        return in_array($norm, CrmLead::STATUSES, true) ? $norm : 'new';
    }
}
