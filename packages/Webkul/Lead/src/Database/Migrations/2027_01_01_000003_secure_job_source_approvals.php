<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_sources', function (Blueprint $table) {
            $table->unsignedInteger('proposed_by')->nullable()->index();
            $table->timestamp('approved_at')->nullable();
        });
        DB::table('job_sources')->where('is_show', true)->update(['approved_at' => now()]);
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropForeign(['job_source_id']);
            $table->foreign('job_source_id')->references('id')->on('job_sources')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropForeign(['job_source_id']);
            $table->foreign('job_source_id')->references('id')->on('job_sources')->nullOnDelete();
        });
        Schema::table('job_sources', function (Blueprint $table) {
            $table->dropIndex(['proposed_by']);
            $table->dropColumn(['proposed_by', 'approved_at']);
        });
    }
};
