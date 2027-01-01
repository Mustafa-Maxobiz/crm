<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meta_leads', function (Blueprint $table) {
            $table->string('import_status', 20)->default('pending');
            $table->unsignedInteger('import_attempts')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('processing_started_at')->nullable();
            $table->string('last_import_error', 64)->nullable();
            $table->index(['import_status', 'next_retry_at']);
        });

        DB::table('meta_leads')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $payload = json_decode($row->raw_payload ?? '', true);
                $status = match (true) {
                    $row->lead_id !== null => 'imported',
                    (bool) $row->is_duplicate => 'duplicate',
                    $row->leadgen_id === '444444444444' || ! preg_match('/^\d+$/D', $row->leadgen_id) => 'ignored',
                    ! empty($payload['graph_fetch_failed']) => 'pending',
                    default => 'failed',
                };
                DB::table('meta_leads')->where('id', $row->id)->update([
                    'import_status' => $status,
                    'last_import_error' => $status === 'failed' ? 'legacy_unlinked' : null,
                ]);
            }
        });

        Schema::create('meta_lead_import_locks', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
        });
        DB::table('meta_lead_import_locks')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_lead_import_locks');
        Schema::table('meta_leads', function (Blueprint $table) {
            $table->dropIndex(['import_status', 'next_retry_at']);
            $table->dropColumn(['import_status', 'import_attempts', 'next_retry_at', 'processing_started_at', 'last_import_error']);
        });
    }
};
