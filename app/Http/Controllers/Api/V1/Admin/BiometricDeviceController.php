<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\BiometricAttendanceLog;
use App\Models\BiometricDevice;
use App\Models\BiometricUserMapping;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BiometricSchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BiometricDeviceController extends Controller
{
    private const ALLOWED_BRANDS = ['zkteco', 'essl', 'hikvision', 'suprema', 'realtime', 'generic_push'];
    private const ALLOWED_PROTOCOLS = ['adms_push', 'http_webhook', 'tcp_sdk'];

    public function indexDevices(): JsonResponse
    {
        BiometricSchemaService::ensureTables();

        $devices = BiometricDevice::query()
            ->withCount(['mappings', 'logs'])
            ->orderByDesc('is_active')
            ->latest('id')
            ->get();

        $todayStart = now()->startOfDay();
        $summary = [
            'total_devices' => $devices->count(),
            'active_devices' => $devices->where('is_active', true)->count(),
            'online_devices' => $devices->filter(
                fn (BiometricDevice $d) => $d->last_heartbeat_at && $d->last_heartbeat_at->greaterThan(now()->subMinutes(15))
            )->count(),
            'mapped_users' => BiometricUserMapping::query()->where('is_active', true)->count(),
            'punches_today' => BiometricAttendanceLog::query()->where('punch_time', '>=', $todayStart)->count(),
            'unmapped_punches' => BiometricAttendanceLog::query()->where('sync_status', 'unmapped')->count(),
        ];

        return response()->json([
            'data' => $devices,
            'summary' => $summary,
            'push_endpoint' => url('/api/v1/biometric/push'),
        ]);
    }

    public function storeDevice(Request $request): JsonResponse
    {
        BiometricSchemaService::ensureTables();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'brand' => ['required', Rule::in(self::ALLOWED_BRANDS)],
            'serial_number' => ['required', 'string', 'max:100', 'unique:biometric_devices,serial_number'],
            'ip_address' => ['nullable', 'string', 'max:64'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'protocol' => ['required', Rule::in(self::ALLOWED_PROTOCOLS)],
            'location' => ['nullable', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
            'auto_mark_attendance' => ['nullable', 'boolean'],
            'work_start_time' => ['nullable', 'date_format:H:i'],
            'late_grace_minutes' => ['nullable', 'integer', 'min:0', 'max:180'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $device = BiometricDevice::query()->create([
            'name' => trim($validated['name']),
            'brand' => $validated['brand'],
            'serial_number' => strtoupper(trim($validated['serial_number'])),
            'ip_address' => $validated['ip_address'] ?? null,
            'port' => $validated['port'] ?? 4370,
            'protocol' => $validated['protocol'],
            'location' => $validated['location'] ?? null,
            'api_key' => 'nbm_'.Str::random(44),
            'is_active' => $validated['is_active'] ?? true,
            'auto_mark_attendance' => $validated['auto_mark_attendance'] ?? true,
            'work_start_time' => $validated['work_start_time'] ?? '09:30',
            'late_grace_minutes' => $validated['late_grace_minutes'] ?? 15,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditLogger::log('biometric.device_created', "Configured biometric device {$device->name} ({$device->serial_number})", $device, null, null, $request->user()->id, $request);

        return response()->json([
            'message' => 'Biometric device configured successfully.',
            'data' => $device->loadCount(['mappings', 'logs']),
        ], 201);
    }

    public function updateDevice(Request $request, int $id): JsonResponse
    {
        BiometricSchemaService::ensureTables();
        $device = BiometricDevice::query()->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'brand' => ['sometimes', Rule::in(self::ALLOWED_BRANDS)],
            'serial_number' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('biometric_devices', 'serial_number')->ignore($device->id)],
            'ip_address' => ['nullable', 'string', 'max:64'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'protocol' => ['sometimes', Rule::in(self::ALLOWED_PROTOCOLS)],
            'location' => ['nullable', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
            'auto_mark_attendance' => ['nullable', 'boolean'],
            'work_start_time' => ['nullable', 'date_format:H:i'],
            'late_grace_minutes' => ['nullable', 'integer', 'min:0', 'max:180'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (isset($validated['serial_number'])) {
            $validated['serial_number'] = strtoupper(trim($validated['serial_number']));
        }

        $device->update($validated);
        AuditLogger::log('biometric.device_updated', "Updated biometric device {$device->name}", $device, null, $validated, $request->user()->id, $request);

        return response()->json([
            'message' => 'Biometric device updated.',
            'data' => $device->fresh()->loadCount(['mappings', 'logs']),
        ]);
    }

    public function regenerateKey(Request $request, int $id): JsonResponse
    {
        BiometricSchemaService::ensureTables();
        $device = BiometricDevice::query()->findOrFail($id);
        $device->update(['api_key' => 'nbm_'.Str::random(44)]);

        AuditLogger::log('biometric.key_rotated', "Rotated API key for {$device->name}", $device, null, null, $request->user()->id, $request);

        return response()->json([
            'message' => 'Device API key rotated. Update your device/bridge configuration with the new key.',
            'data' => $device->fresh()->loadCount(['mappings', 'logs']),
        ]);
    }

    public function testDevice(Request $request, int $id): JsonResponse
    {
        BiometricSchemaService::ensureTables();
        $device = BiometricDevice::query()->findOrFail($id);

        $reachable = false;
        $detail = 'Push-mode device configured. Waiting for incoming device webhook punches.';

        if ($device->ip_address && filter_var($device->ip_address, FILTER_VALIDATE_IP)) {
            $isPrivate = ! filter_var(
                $device->ip_address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );

            if ($isPrivate) {
                $detail = "Private LAN IP ({$device->ip_address}:{$device->port}) configured. Use ADMS Push / local bridge agent to push punches to Cloudways.";
            } else {
                $errno = 0;
                $errstr = '';
                $sock = @fsockopen($device->ip_address, (int) $device->port, $errno, $errstr, 3);
                if (is_resource($sock)) {
                    fclose($sock);
                    $reachable = true;
                    $device->update(['last_heartbeat_at' => now()]);
                    $detail = "TCP connection succeeded to {$device->ip_address}:{$device->port}.";
                } else {
                    $detail = "Unable to reach {$device->ip_address}:{$device->port} ({$errstr}). Use ADMS Push / Webhook mode if device is behind office NAT.";
                }
            }
        }

        return response()->json([
            'reachable' => $reachable,
            'message' => $detail,
            'data' => $device->fresh()->loadCount(['mappings', 'logs']),
        ]);
    }

    public function destroyDevice(Request $request, int $id): JsonResponse
    {
        BiometricSchemaService::ensureTables();
        $device = BiometricDevice::query()->findOrFail($id);
        $name = $device->name;
        $device->delete();

        AuditLogger::log('biometric.device_deleted', "Removed biometric device {$name}", null, null, null, $request->user()->id, $request);

        return response()->json(['message' => "Device {$name} deleted."]);
    }

    public function indexMappings(): JsonResponse
    {
        BiometricSchemaService::ensureTables();

        $mappings = BiometricUserMapping::query()
            ->with([
                'user:id,name,email,role,status',
                'user.employeeProfile:id,user_id,employee_code,department,designation',
                'device:id,name,serial_number',
            ])
            ->latest('id')
            ->get();

        $staff = User::query()
            ->whereIn('role', [User::ROLE_EMPLOYEE, User::ROLE_INSTRUCTOR, User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN])
            ->where('status', 'active')
            ->with('employeeProfile:id,user_id,employee_code,department,designation')
            ->select('id', 'name', 'email', 'role')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $mappings,
            'staff' => $staff,
        ]);
    }

    public function storeMapping(Request $request): JsonResponse
    {
        BiometricSchemaService::ensureTables();

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'device_id' => ['nullable', 'integer', 'exists:biometric_devices,id'],
            'device_user_id' => ['required', 'string', 'max:64'],
            'card_number' => ['nullable', 'string', 'max:64'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $mapping = BiometricUserMapping::query()->updateOrCreate(
            [
                'device_id' => $validated['device_id'] ?? null,
                'device_user_id' => trim($validated['device_user_id']),
            ],
            [
                'user_id' => (int) $validated['user_id'],
                'card_number' => isset($validated['card_number']) ? trim((string) $validated['card_number']) : null,
                'is_active' => $validated['is_active'] ?? true,
            ]
        );

        AuditLogger::log('biometric.mapping_saved', "Mapped biometric ID {$mapping->device_user_id} to user #{$mapping->user_id}", $mapping, null, null, $request->user()->id, $request);

        return response()->json([
            'message' => 'Biometric user mapping saved.',
            'data' => $mapping->load([
                'user:id,name,email,role,status',
                'user.employeeProfile:id,user_id,employee_code,department,designation',
                'device:id,name,serial_number',
            ]),
        ], 201);
    }

    public function destroyMapping(int $id): JsonResponse
    {
        BiometricSchemaService::ensureTables();
        $mapping = BiometricUserMapping::query()->findOrFail($id);
        $mapping->delete();

        return response()->json(['message' => 'Biometric mapping removed.']);
    }

    public function indexLogs(Request $request): JsonResponse
    {
        BiometricSchemaService::ensureTables();

        $deviceId = $request->integer('device_id');
        $status = trim($request->string('sync_status')->toString());
        $date = trim($request->string('date')->toString());

        $logs = BiometricAttendanceLog::query()
            ->with([
                'device:id,name,serial_number,brand',
                'user:id,name,email,role',
                'user.employeeProfile:id,user_id,employee_code',
            ])
            ->when($deviceId > 0, fn ($q) => $q->where('device_id', $deviceId))
            ->when($status !== '', fn ($q) => $q->where('sync_status', $status))
            ->when($date !== '', fn ($q) => $q->whereDate('punch_time', $date))
            ->latest('punch_time')
            ->limit(150)
            ->get();

        return response()->json(['data' => $logs]);
    }

    public function simulatePunch(Request $request): JsonResponse
    {
        BiometricSchemaService::ensureTables();

        $validated = $request->validate([
            'device_id' => ['required', 'integer', 'exists:biometric_devices,id'],
            'device_user_id' => ['required', 'string', 'max:64'],
            'punch_time' => ['nullable', 'date'],
            'punch_type' => ['nullable', Rule::in(['auto', 'check_in', 'check_out', 'break_in', 'break_out'])],
            'verify_mode' => ['nullable', Rule::in(['fingerprint', 'face', 'rfid', 'pin'])],
        ]);

        $device = BiometricDevice::query()->findOrFail((int) $validated['device_id']);
        $result = $this->processPunch($device, [
            'device_user_id' => $validated['device_user_id'],
            'punch_time' => $validated['punch_time'] ?? now()->toDateTimeString(),
            'punch_type' => $validated['punch_type'] ?? 'auto',
            'verify_mode' => $validated['verify_mode'] ?? 'fingerprint',
        ]);

        $device->update([
            'last_heartbeat_at' => now(),
            'last_sync_at' => now(),
            'total_punches' => $device->total_punches + 1,
        ]);

        return response()->json([
            'message' => $result['sync_status'] === 'synced'
                ? 'Test punch synced to Employee Attendance.'
                : 'Test punch logged as unmapped (map this Device User ID to an employee).',
            'data' => $result,
        ], 201);
    }

    /**
     * Public Webhook for Biometric Devices / Local Bridge Agents.
     * Authenticated via constant-time verification of `X-Device-Key` (or `api_key`) + `serial_number`.
     */
    public function pushWebhook(Request $request): JsonResponse
    {
        BiometricSchemaService::ensureTables();

        $apiKey = trim((string) ($request->header('X-Device-Key') ?: $request->input('api_key', '')));
        $serial = strtoupper(trim((string) $request->input('serial_number', '')));

        if ($apiKey === '' || $serial === '') {
            return response()->json(['message' => 'serial_number and X-Device-Key are required.'], 401);
        }

        $device = BiometricDevice::query()->where('serial_number', $serial)->first();
        if (! $device || ! hash_equals((string) $device->api_key, $apiKey)) {
            return response()->json(['message' => 'Invalid device credentials.'], 401);
        }

        if (! $device->is_active) {
            return response()->json(['message' => 'Device is disabled in Admin Dashboard.'], 403);
        }

        $punches = $request->input('punches');
        if (! is_array($punches)) {
            $validated = $request->validate([
                'device_user_id' => ['required', 'string', 'max:64'],
                'punch_time' => ['nullable', 'date'],
                'punch_type' => ['nullable', Rule::in(['auto', 'check_in', 'check_out', 'break_in', 'break_out'])],
                'verify_mode' => ['nullable', Rule::in(['fingerprint', 'face', 'rfid', 'pin'])],
            ]);
            $punches = [$validated];
        }

        $processed = 0;
        $synced = 0;
        $unmapped = 0;

        foreach (array_slice($punches, 0, 200) as $item) {
            if (! is_array($item) || empty($item['device_user_id'])) {
                continue;
            }
            $log = $this->processPunch($device, $item);
            $processed++;
            if ($log->sync_status === 'synced') {
                $synced++;
            } else {
                $unmapped++;
            }
        }

        $device->update([
            'last_heartbeat_at' => now(),
            'last_sync_at' => now(),
            'total_punches' => $device->total_punches + $processed,
        ]);

        return response()->json([
            'message' => 'Biometric punches processed.',
            'processed' => $processed,
            'synced' => $synced,
            'unmapped' => $unmapped,
        ]);
    }

    private function processPunch(BiometricDevice $device, array $payload): BiometricAttendanceLog
    {
        $deviceUserId = trim((string) $payload['device_user_id']);
        $punchAt = ! empty($payload['punch_time']) ? Carbon::parse($payload['punch_time']) : now();
        $punchType = in_array($payload['punch_type'] ?? 'auto', ['auto', 'check_in', 'check_out', 'break_in', 'break_out'], true)
            ? ($payload['punch_type'] ?? 'auto')
            : 'auto';
        $verifyMode = in_array($payload['verify_mode'] ?? 'fingerprint', ['fingerprint', 'face', 'rfid', 'pin'], true)
            ? ($payload['verify_mode'] ?? 'fingerprint')
            : 'fingerprint';

        // 1. Resolve mapped user (device-specific first, then global mapping, then employee_code fallback)
        $mapping = BiometricUserMapping::query()
            ->where('is_active', true)
            ->where('device_user_id', $deviceUserId)
            ->where(function ($q) use ($device) {
                $q->where('device_id', $device->id)->orWhereNull('device_id');
            })
            ->orderByRaw('CASE WHEN device_id IS NOT NULL THEN 0 ELSE 1 END')
            ->first();

        $userId = $mapping?->user_id;
        if (! $userId) {
            $userId = EmployeeProfile::query()
                ->where('employee_code', strtoupper($deviceUserId))
                ->value('user_id');
        }

        $syncStatus = $userId ? 'synced' : 'unmapped';

        // 2. Sync into EmployeeAttendance when mapped & auto_mark_attendance is enabled
        if ($userId && $device->auto_mark_attendance) {
            $dateStr = $punchAt->toDateString();
            $timeStr = $punchAt->format('H:i');

            $att = EmployeeAttendance::query()->firstWhere([
                'employee_id' => $userId,
                'attendance_date' => $dateStr,
            ]);

            if (! $att) {
                $status = 'present';
                if ($device->work_start_time) {
                    $cutoff = Carbon::parse("{$dateStr} {$device->work_start_time}")
                        ->addMinutes((int) $device->late_grace_minutes);
                    if ($punchAt->greaterThan($cutoff)) {
                        $status = 'late';
                    }
                }

                EmployeeAttendance::query()->create([
                    'employee_id' => $userId,
                    'attendance_date' => $dateStr,
                    'status' => $status,
                    'check_in_at' => $timeStr,
                    'note' => "Biometric ({$device->name} · {$verifyMode})",
                ]);
            } elseif ($punchType === 'check_out' || ($punchType === 'auto' && $att->check_in_at)) {
                $hours = $att->work_hours;
                if ($att->check_in_at) {
                    $in = Carbon::parse("{$dateStr} {$att->check_in_at}");
                    $hours = round(max(0, $in->diffInMinutes($punchAt) / 60), 2);
                }

                $att->update([
                    'check_out_at' => $timeStr,
                    'work_hours' => $hours,
                    'note' => trim(($att->note ? $att->note.' | ' : '')."Out via {$device->name}"),
                ]);
            }
        }

        return BiometricAttendanceLog::query()->create([
            'device_id' => $device->id,
            'user_id' => $userId,
            'device_user_id' => $deviceUserId,
            'punch_time' => $punchAt,
            'punch_type' => $punchType,
            'verify_mode' => $verifyMode,
            'sync_status' => $syncStatus,
            'raw_payload' => $payload,
        ]);
    }
}
