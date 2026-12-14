<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('team_channels')) {
            Schema::table('team_channels', function (Blueprint $table) {
                if (! Schema::hasColumn('team_channels', 'icon')) {
                    $table->string('icon', 40)->default('hash')->after('type');
                }
                if (! Schema::hasColumn('team_channels', 'is_archived')) {
                    $table->boolean('is_archived')->default(false)->after('icon');
                }
            });
        }

        if (Schema::hasTable('team_messages')) {
            Schema::table('team_messages', function (Blueprint $table) {
                if (! Schema::hasColumn('team_messages', 'is_edited')) {
                    $table->boolean('is_edited')->default(false)->after('is_pinned');
                }
                if (! Schema::hasColumn('team_messages', 'edited_at')) {
                    $table->timestamp('edited_at')->nullable()->after('is_edited');
                }
            });
        }

        if (! Schema::hasTable('team_channel_members')) {
            Schema::create('team_channel_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('channel_id')->constrained('team_channels')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('role', 24)->default('member'); // owner | admin | member
                $table->timestamp('last_read_at')->nullable();
                $table->timestamps();

                $table->unique(['channel_id', 'user_id']);
                $table->index(['user_id', 'channel_id']);
            });
        }

        if (Schema::hasTable('employee_tasks')) {
            Schema::table('employee_tasks', function (Blueprint $table) {
                if (! Schema::hasColumn('employee_tasks', 'category')) {
                    $table->string('category', 60)->default('general')->after('client_name');
                }
            });
        }

        if (! Schema::hasTable('employee_task_comments')) {
            Schema::create('employee_task_comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('task_id')->constrained('employee_tasks')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->text('comment');
                $table->timestamps();

                $table->index(['task_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_task_comments');
        Schema::dropIfExists('team_channel_members');
    }
};
