<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('biometric_devices')) {
            Schema::create('biometric_devices', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('brand', 40)->default('zkteco');
                $table->string('serial_number', 100)->unique();
                $table->string('ip_address', 64)->nullable();
                $table->unsignedInteger('port')->default(4370);
                $table->string('protocol', 32)->default('adms_push');
                $table->string('location', 160)->nullable();
                $table->string('api_key', 120)->unique();
                $table->boolean('is_active')->default(true);
                $table->boolean('auto_mark_attendance')->default(true);
                $table->string('work_start_time', 10)->default('09:30');
                $table->unsignedInteger('late_grace_minutes')->default(15);
                $table->timestamp('last_heartbeat_at')->nullable();
                $table->timestamp('last_sync_at')->nullable();
                $table->unsignedBigInteger('total_punches')->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('biometric_user_mappings')) {
            Schema::create('biometric_user_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('device_id')->nullable()->constrained('biometric_devices')->nullOnDelete();
                $table->string('device_user_id', 64);
                $table->string('card_number', 64)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['device_id', 'device_user_id']);
                $table->index(['user_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('biometric_attendance_logs')) {
            Schema::create('biometric_attendance_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('device_id')->constrained('biometric_devices')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('device_user_id', 64);
                $table->dateTime('punch_time');
                $table->string('punch_type', 24)->default('auto');
                $table->string('verify_mode', 24)->default('fingerprint');
                $table->string('sync_status', 24)->default('synced');
                $table->json('raw_payload')->nullable();
                $table->timestamps();

                $table->index(['device_id', 'punch_time']);
                $table->index(['user_id', 'punch_time']);
                $table->index(['sync_status', 'punch_time']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_attendance_logs');
        Schema::dropIfExists('biometric_user_mappings');
        Schema::dropIfExists('biometric_devices');
    }
};
