<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ROLE_MARKER = 'Dedicated role for assigned Job Application interviews and assessments.';

    public function up(): void
    {
        if (Schema::hasTable('roles') && ! DB::table('roles')->whereRaw('LOWER(TRIM(name)) = ?', ['developer'])->exists()) {
            DB::table('roles')->insert([
                'name' => 'Developer',
                'description' => self::ROLE_MARKER,
                'permission_type' => 'custom',
                'permissions' => json_encode(['developer_dashboard', 'developer_activities']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('developer_job_activities')) {
            Schema::create('developer_job_activities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('job_application_id')->constrained('job_applications', 'id', 'dev_activity_application_fk')->cascadeOnDelete();
                $table->string('type', 16);
                $table->string('title');
                $table->unsignedInteger('assigned_developer_id');
                $table->foreign('assigned_developer_id')->references('id')->on('users')->restrictOnDelete();
                $table->unsignedInteger('created_by');
                $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
                $table->string('status', 16)->default('scheduled');
                $table->text('instructions')->nullable();
                $table->text('notes')->nullable();
                $table->text('review')->nullable();
                $table->string('outcome', 64)->nullable();
                $table->dateTime('scheduled_start')->nullable();
                $table->dateTime('scheduled_end')->nullable();
                $table->string('meeting_location')->nullable();
                $table->string('meeting_url', 2048)->nullable();
                $table->string('assessment_url', 2048)->nullable();
                $table->dateTime('deadline')->nullable();
                $table->string('submission_url', 2048)->nullable();
                $table->text('submission_notes')->nullable();
                $table->dateTime('completed_at')->nullable();
                $table->unsignedInteger('completed_by')->nullable();
                $table->foreign('completed_by')->references('id')->on('users')->nullOnDelete();
                $table->unsignedInteger('assignment_version')->default(1);
                $table->unsignedInteger('schedule_version')->default(1);
                $table->timestamps();
                $table->index(['assigned_developer_id', 'scheduled_start', 'status'], 'developer_activity_schedule_idx');
                $table->index(['assigned_developer_id', 'deadline', 'status'], 'developer_activity_deadline_idx');
                $table->index(['job_application_id', 'created_at'], 'developer_activity_application_idx');
            });
        }

        if (! Schema::hasTable('developer_job_activity_events')) {
            Schema::create('developer_job_activity_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('developer_job_activity_id')->constrained('developer_job_activities', 'id', 'dev_activity_event_activity_fk')->cascadeOnDelete();
                $table->unsignedInteger('actor_user_id')->nullable();
                $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
                $table->string('event_type', 32);
                $table->json('payload')->nullable();
                $table->timestamps();
                $table->index(['developer_job_activity_id', 'created_at'], 'developer_activity_event_history_idx');
            });
        }

        if (! Schema::hasTable('developer_job_activity_notifications')) {
            Schema::create('developer_job_activity_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('developer_job_activity_id')->constrained('developer_job_activities', 'id', 'dev_activity_notice_activity_fk')->cascadeOnDelete();
                $table->unsignedInteger('recipient_user_id');
                $table->foreign('recipient_user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('event_key', 96);
                $table->json('payload');
                $table->dateTime('read_at')->nullable();
                $table->timestamps();
                $table->unique(['developer_job_activity_id', 'recipient_user_id', 'event_key'], 'dev_activity_notification_once');
                $table->index(['recipient_user_id', 'read_at', 'created_at'], 'developer_activity_notifications_inbox_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('developer_job_activity_notifications');
        Schema::dropIfExists('developer_job_activity_events');
        Schema::dropIfExists('developer_job_activities');

        $role = DB::table('roles')->where('description', self::ROLE_MARKER)->first();
        if ($role && ! DB::table('user_roles')->where('role_id', $role->id)->exists()
            && ! DB::table('users')->where('role_id', $role->id)->exists()) {
            DB::table('roles')->where('id', $role->id)->delete();
        }
    }
};
