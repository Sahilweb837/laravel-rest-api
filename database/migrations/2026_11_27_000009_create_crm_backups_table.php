<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_backups', function (Blueprint $table) {
            $table->id();
            $table->string('backup_type', 32)->default('sql_snapshot')->index();
            $table->string('label', 200);
            $table->string('file_path', 255)->nullable();
            $table->unsignedInteger('record_count')->default(0);
            $table->unsignedBigInteger('file_size_bytes')->default(0);
            $table->json('payload_json')->nullable();
            $table->longText('sql_content')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_backups');
    }
};
