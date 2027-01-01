<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->string('follow_up_mode', 16)->nullable()->default(null)->change();
            $table->timestamp('archived_at')->nullable()->after('closed_at')->index();
        });
    }

    public function down(): void
    {
        // Older releases cannot represent these records. Refuse rollback
        // rather than silently changing buckets or losing archive history.
        if (DB::table('job_applications')->where('bucket', 'new_application')
            ->orWhereNull('follow_up_mode')->orWhereNotNull('archived_at')->exists()) {
            throw new \RuntimeException('Resolve New/archived applications and nullable follow-up modes before rolling back this migration.');
        }
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropIndex(['archived_at']);
            $table->dropColumn('archived_at');
            $table->string('follow_up_mode', 16)->default('auto')->nullable(false)->change();
        });
    }
};
