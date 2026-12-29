<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->string('position');
            $table->string('developer_profile')->nullable();
            $table->string('country')->nullable();
            $table->date('application_date');
            $table->text('job_description')->nullable();
            $table->string('job_description_url', 2048)->nullable();
            $table->string('application_url', 2048)->nullable();
            $table->string('recruiter_name')->nullable();
            $table->string('recruiter_email')->nullable();
            $table->string('recruiter_phone')->nullable();
            $table->string('bucket', 32)->default('follow_up')->index();
            $table->text('remarks')->nullable();
            $table->unsignedInteger('creator_id');
            $table->foreign('creator_id')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedInteger('assigned_user_id')->nullable();
            $table->foreign('assigned_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_name', 'position']);
            $table->index(['creator_id', 'bucket']);
            $table->index(['assigned_user_id', 'bucket']);
            $table->index('application_date');
        });

        Schema::create('job_application_activities', function (Blueprint $table) {
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->unsignedInteger('activity_id');
            $table->foreign('activity_id')->references('id')->on('activities')->cascadeOnDelete();
            $table->primary(['job_application_id', 'activity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_application_activities');
        Schema::dropIfExists('job_applications');
    }
};
