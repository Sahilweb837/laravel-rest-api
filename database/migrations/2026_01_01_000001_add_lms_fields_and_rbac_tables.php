<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default('student')->after('password')->index();
            $table->string('phone', 32)->nullable()->after('role');
            $table->string('avatar_url')->nullable()->after('phone');
            $table->string('headline')->nullable()->after('avatar_url');
            $table->text('bio')->nullable()->after('headline');
            $table->string('status', 32)->default('active')->after('bio')->index();
            $table->unsignedInteger('streak_days')->default(0)->after('status');
            $table->unsignedInteger('points')->default(0)->after('streak_days');
            $table->unsignedInteger('goals_in_month')->default(0)->after('points');
            $table->timestamp('last_active_at')->nullable()->after('goals_in_month');
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 64)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(true);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 100)->unique();
            $table->string('module', 64)->index();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['role_id', 'permission_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'role',
                'phone',
                'avatar_url',
                'headline',
                'bio',
                'status',
                'streak_days',
                'points',
                'goals_in_month',
                'last_active_at',
            ]);
        });
    }
};
