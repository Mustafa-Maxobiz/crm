<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->string('follow_up_mode', 16)->default('auto')->after('bucket');
            $table->unsignedTinyInteger('follow_up_attempt')->default(0)->after('follow_up_mode');
            $table->dateTime('next_follow_up_at')->nullable()->after('follow_up_attempt');
            $table->decimal('offer_salary', 14, 2)->nullable()->after('next_follow_up_at');
            $table->string('offer_currency', 3)->nullable()->after('offer_salary');
            $table->date('offer_date')->nullable()->after('offer_currency');
            $table->date('expected_joining_date')->nullable()->after('offer_date');
            $table->string('loss_reason', 64)->nullable()->after('expected_joining_date');
            $table->text('loss_notes')->nullable()->after('loss_reason');
            $table->dateTime('closed_at')->nullable()->after('loss_notes');

            $table->index(['bucket', 'next_follow_up_at'], 'job_apps_follow_up_due_idx');
        });

        Schema::create('job_application_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_number');
            $table->dateTime('scheduled_at');
            $table->string('status', 16)->default('pending');
            $table->text('notes')->nullable();
            $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('completed_by')->nullable();
            $table->foreign('completed_by')->references('id')->on('users')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->index(['job_application_id', 'attempt_number'], 'job_app_follow_up_attempt_idx');
            $table->index(['status', 'scheduled_at'], 'job_app_follow_up_due_idx');
        });

        Schema::create('job_application_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->unsignedInteger('recipient_user_id');
            $table->foreign('recipient_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreignId('follow_up_id')->nullable()->constrained('job_application_follow_ups')->cascadeOnDelete();
            $table->string('event_key', 96);
            $table->json('payload');
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->unique(['job_application_id', 'recipient_user_id', 'event_key'], 'job_app_notification_once');
            $table->index(['recipient_user_id', 'read_at', 'created_at'], 'job_app_notifications_inbox_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_application_notifications');
        Schema::dropIfExists('job_application_follow_ups');

        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropIndex('job_apps_follow_up_due_idx');
            $table->dropColumn([
                'follow_up_mode', 'follow_up_attempt', 'next_follow_up_at',
                'offer_salary', 'offer_currency', 'offer_date', 'expected_joining_date',
                'loss_reason', 'loss_notes', 'closed_at',
            ]);
        });
    }
};
