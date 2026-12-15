<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

class BiometricSchemaService
{
    public static function ensureTables(): void
    {
        OfficeSchemaService::ensureTables();

        if (
            ! Schema::hasTable('biometric_devices')
            || ! Schema::hasTable('biometric_user_mappings')
            || ! Schema::hasTable('biometric_attendance_logs')
        ) {
            try {
                Artisan::call('migrate', [
                    '--path' => 'database/migrations/2026_12_15_000014_create_biometric_devices_tables.php',
                    '--force' => true,
                ]);
            } catch (\Throwable) {
                // Ignore race condition on concurrent requests
            }
        }
    }
}
