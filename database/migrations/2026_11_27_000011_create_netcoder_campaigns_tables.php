<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('campaign_channels')) {
            Schema::create('campaign_channels', function (Blueprint $table) {
                $table->id();
                $table->string('channel', 24)->index(); // email | whatsapp
                $table->string('provider', 40)->index(); // smtp, resend, brevo, mailgun, log | meta_cloud, webhook, wa_me
                $table->boolean('is_active')->default(false)->index();
                $table->json('config_json')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['channel', 'provider']);
            });
        }

        if (! Schema::hasTable('campaigns')) {
            Schema::create('campaigns', function (Blueprint $table) {
                $table->id();
                $table->string('name', 200);
                $table->string('channel', 24)->default('email')->index(); // email | whatsapp | both
                $table->string('audience', 32)->default('crm_all')->index(); // crm_all | crm_status | students_all | all_contacts | custom
                $table->string('audience_filter', 100)->nullable();
                $table->text('custom_recipients')->nullable();
                $table->string('subject', 240)->nullable();
                $table->text('body');
                $table->string('image_path')->nullable();
                $table->string('image_url')->nullable();
                $table->string('brochure_path')->nullable();
                $table->string('brochure_url')->nullable();
                $table->string('status', 24)->default('draft')->index(); // draft | scheduled | sending | sent | failed | active
                $table->string('trigger_type', 40)->default('manual')->index(); // manual | scheduled | auto_lead_created | auto_lead_interested
                $table->boolean('is_automation_enabled')->default(false)->index();
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->timestamp('sent_at')->nullable();
                $table->unsignedInteger('total_recipients')->default(0);
                $table->unsignedInteger('sent_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('campaign_recipients')) {
            Schema::create('campaign_recipients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
                $table->string('recipient_name', 160);
                $table->string('email', 180)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('channel', 24)->index(); // email | whatsapp
                $table->string('status', 24)->default('pending')->index(); // pending | sent | failed | manual_link
                $table->text('error_message')->nullable();
                $table->text('wa_link')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_recipients');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('campaign_channels');
    }
};
