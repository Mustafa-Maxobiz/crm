<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('job_applications')
            ->where('bucket', 'follow_up')
            ->whereNull('next_follow_up_at')
            ->orderBy('id')
            ->chunkById(200, function ($applications) {
                foreach ($applications as $application) {
                    $followUpId = DB::table('job_application_follow_ups')->insertGetId([
                        'job_application_id' => $application->id,
                        'attempt_number' => 1,
                        'scheduled_at' => now()->addDays(3),
                        'status' => 'pending',
                        'created_by' => $application->assigned_user_id ?: $application->creator_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('job_applications')->where('id', $application->id)->update([
                        'follow_up_mode' => 'auto',
                        'follow_up_attempt' => 0,
                        'next_follow_up_at' => now()->addDays(3),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Existing application follow-up history is retained on rollback.
    }
};
