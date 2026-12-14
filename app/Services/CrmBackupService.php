<?php

namespace App\Services;

use App\Models\CrmBackup;
use App\Models\CrmLead;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Manages SQL snapshots and 30-day recoverable backups for CRM student leads.
 */
class CrmBackupService
{
    public const RETENTION_DAYS = 30;

    public function ensureBackupTable(): void
    {
        if (Schema::hasTable('crm_backups')) {
            return;
        }

        try {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/2026_11_27_000009_create_crm_backups_table.php',
                '--force' => true,
            ]);
        } catch (\Throwable) {
            // Concurrent request may have created the table already.
        }
    }

    public function purgeExpiredBackups(): int
    {
        $this->ensureBackupTable();

        $expired = CrmBackup::query()
            ->where('expires_at', '<=', now())
            ->get();

        $count = 0;
        foreach ($expired as $backup) {
            if ($backup->file_path && Storage::disk('local')->exists($backup->file_path)) {
                Storage::disk('local')->delete($backup->file_path);
            }
            $backup->delete();
            $count++;
        }

        // Clean any orphaned .sql files older than 30 days
        $cutoff = now()->subDays(self::RETENTION_DAYS)->timestamp;
        foreach (Storage::disk('local')->files('backups/crm') as $file) {
            if (str_ends_with($file, '.sql') && Storage::disk('local')->lastModified($file) <= $cutoff) {
                Storage::disk('local')->delete($file);
            }
        }

        return $count;
    }

    public function createSqlSnapshot(?int $actorId = null, ?string $label = null): CrmBackup
    {
        $this->purgeExpiredBackups();

        $leads = CrmLead::query()->orderBy('id')->get();
        $stamp = now()->format('Ymd-His').'-'.Str::lower(Str::random(4));
        $filePath = "backups/crm/crm-snapshot-{$stamp}.sql";
        $title = $label ?: "CRM SQL Snapshot ({$leads->count()} leads)";

        $sql = $this->buildSqlDump($leads, $title);
        Storage::disk('local')->put($filePath, $sql);

        return CrmBackup::query()->create([
            'backup_type' => 'sql_snapshot',
            'label' => $title,
            'file_path' => $filePath,
            'record_count' => $leads->count(),
            'file_size_bytes' => strlen($sql),
            'payload_json' => $leads->map(fn (CrmLead $l) => $this->serializeLead($l))->values()->all(),
            'sql_content' => $sql,
            'created_by' => $actorId,
            'expires_at' => now()->addDays(self::RETENTION_DAYS),
        ]);
    }

    /**
     * @param  Collection<int, CrmLead>|array<int, CrmLead>  $leads
     */
    public function backupDeletedLeads(Collection|array $leads, ?int $actorId = null, string $reason = 'delete'): CrmBackup
    {
        $this->purgeExpiredBackups();

        $collection = $leads instanceof Collection ? $leads : collect($leads);
        $count = $collection->count();
        $first = $collection->first();
        $label = $count === 1 && $first
            ? "Deleted Lead: {$first->name}"
            : "Bulk Delete ({$count} leads)";

        $stamp = now()->format('Ymd-His').'-'.Str::lower(Str::random(4));
        $filePath = "backups/crm/crm-{$reason}-{$stamp}.sql";
        $sql = $this->buildSqlDump($collection, $label);
        Storage::disk('local')->put($filePath, $sql);

        return CrmBackup::query()->create([
            'backup_type' => 'deleted_lead',
            'label' => $label,
            'file_path' => $filePath,
            'record_count' => $count,
            'file_size_bytes' => strlen($sql),
            'payload_json' => $collection->map(fn (CrmLead $l) => $this->serializeLead($l))->values()->all(),
            'sql_content' => $sql,
            'created_by' => $actorId,
            'expires_at' => now()->addDays(self::RETENTION_DAYS),
        ]);
    }

    public function restoreBackup(CrmBackup $backup, ?int $actorId = null): int
    {
        $rows = $backup->payload_json ?? [];
        if (count($rows) === 0) {
            return 0;
        }

        $restored = 0;
        DB::transaction(function () use ($rows, $actorId, &$restored) {
            foreach ($rows as $row) {
                $existing = null;
                if (! empty($row['email'])) {
                    $existing = CrmLead::query()->where('email', $row['email'])->first();
                } elseif (! empty($row['phone'])) {
                    $existing = CrmLead::query()->where('phone', $row['phone'])->first();
                }

                $data = [
                    'name' => $row['name'] ?? 'Restored Lead',
                    'phone' => $row['phone'] ?? null,
                    'email' => $row['email'] ?? null,
                    'city' => $row['city'] ?? null,
                    'course_interest' => $row['course_interest'] ?? null,
                    'course_id' => $row['course_id'] ?? null,
                    'source' => $row['source'] ?? 'restored',
                    'status' => $row['status'] ?? 'new',
                    'assigned_name' => $row['assigned_name'] ?? null,
                    'call_count' => (int) ($row['call_count'] ?? 0),
                    'last_called_at' => $row['last_called_at'] ?? null,
                    'next_follow_up_at' => $row['next_follow_up_at'] ?? null,
                    'notes' => $row['notes'] ?? null,
                    'call_logs_json' => $row['call_logs_json'] ?? null,
                ];

                if ($existing) {
                    $existing->update($data);
                } else {
                    CrmLead::query()->create([...$data, 'created_by' => $actorId]);
                }
                $restored++;
            }
        });

        return $restored;
    }

    /**
     * @param  Collection<int, CrmLead>  $leads
     */
    private function buildSqlDump(Collection $leads, string $title): string
    {
        $lines = [
            '-- Netcoder CRM SQL Backup',
            "-- Label: {$title}",
            '-- Generated At: '.now()->toIso8601String(),
            '-- Retention: Auto-expires after '.self::RETENTION_DAYS.' days ('.now()->addDays(self::RETENTION_DAYS)->toDateString().')',
            '',
            'SET NAMES utf8mb4;',
            '',
            'CREATE TABLE IF NOT EXISTS `crm_leads` (',
            '  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,',
            '  `name` VARCHAR(160) NOT NULL,',
            '  `phone` VARCHAR(40) NULL,',
            '  `email` VARCHAR(180) NULL,',
            '  `city` VARCHAR(100) NULL,',
            '  `course_interest` VARCHAR(200) NULL,',
            '  `course_id` BIGINT UNSIGNED NULL,',
            "  `source` VARCHAR(64) NOT NULL DEFAULT 'manual',",
            "  `status` VARCHAR(32) NOT NULL DEFAULT 'new',",
            '  `assigned_to` BIGINT UNSIGNED NULL,',
            '  `assigned_name` VARCHAR(120) NULL,',
            '  `call_count` INT UNSIGNED NOT NULL DEFAULT 0,',
            '  `last_called_at` TIMESTAMP NULL,',
            '  `next_follow_up_at` TIMESTAMP NULL,',
            '  `notes` TEXT NULL,',
            '  `call_logs_json` JSON NULL,',
            '  `converted_user_id` BIGINT UNSIGNED NULL,',
            '  `converted_at` TIMESTAMP NULL,',
            '  `created_by` BIGINT UNSIGNED NULL,',
            '  `created_at` TIMESTAMP NULL,',
            '  `updated_at` TIMESTAMP NULL,',
            '  PRIMARY KEY (`id`)',
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
            '',
        ];

        foreach ($leads as $lead) {
            $vals = [
                $this->sqlStr($lead->name),
                $this->sqlStr($lead->phone),
                $this->sqlStr($lead->email),
                $this->sqlStr($lead->city),
                $this->sqlStr($lead->course_interest),
                $lead->course_id !== null ? (string) $lead->course_id : 'NULL',
                $this->sqlStr($lead->source),
                $this->sqlStr($lead->status),
                $this->sqlStr($lead->assigned_name),
                (string) ((int) $lead->call_count),
                $this->sqlStr($lead->last_called_at?->toDateTimeString()),
                $this->sqlStr($lead->next_follow_up_at?->toDateTimeString()),
                $this->sqlStr($lead->notes),
                $this->sqlStr($lead->call_logs_json ? json_encode($lead->call_logs_json) : null),
                $this->sqlStr($lead->created_at?->toDateTimeString() ?? now()->toDateTimeString()),
                $this->sqlStr($lead->updated_at?->toDateTimeString() ?? now()->toDateTimeString()),
            ];

            $lines[] = 'INSERT INTO `crm_leads` (`name`, `phone`, `email`, `city`, `course_interest`, `course_id`, `source`, `status`, `assigned_name`, `call_count`, `last_called_at`, `next_follow_up_at`, `notes`, `call_logs_json`, `created_at`, `updated_at`) VALUES ('
                .implode(', ', $vals).');';
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    private function sqlStr(?string $val): string
    {
        if ($val === null) {
            return 'NULL';
        }
        $escaped = str_replace(["\\", "\0", "\n", "\r", "'", "\"", "\x1a"], ["\\\\", "\\0", "\\n", "\\r", "\\'", "\\\"", "\\Z"], $val);

        return "'{$escaped}'";
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeLead(CrmLead $lead): array
    {
        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'phone' => $lead->phone,
            'email' => $lead->email,
            'city' => $lead->city,
            'course_interest' => $lead->course_interest,
            'course_id' => $lead->course_id,
            'source' => $lead->source,
            'status' => $lead->status,
            'assigned_name' => $lead->assigned_name,
            'call_count' => $lead->call_count,
            'last_called_at' => $lead->last_called_at?->toDateTimeString(),
            'next_follow_up_at' => $lead->next_follow_up_at?->toDateTimeString(),
            'notes' => $lead->notes,
            'call_logs_json' => $lead->call_logs_json,
        ];
    }
}
