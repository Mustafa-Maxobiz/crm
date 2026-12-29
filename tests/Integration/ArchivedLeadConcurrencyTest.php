<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class ArchivedLeadConcurrencyTest extends IntegrationTestCase
{
    private array $fixture = [];

    public function test_concurrent_manual_restore_and_reintroduction_only_apply_one_transition(): void
    {
        $this->fixture = $this->makeArchivedLead();
        $barrier = tempnam(sys_get_temp_dir(), 'crm-integration-barrier-');
        unlink($barrier);
        $workers = [
            new Process([PHP_BINARY, base_path('tests/Integration/concurrent-worker.php'), (string) $this->fixture['lead'], 'reintroduce', $barrier], base_path(), $this->workerEnvironment()),
            new Process([PHP_BINARY, base_path('tests/Integration/concurrent-worker.php'), (string) $this->fixture['lead'], 'restore', $barrier], base_path(), $this->workerEnvironment()),
        ];

        try {
            foreach ($workers as $worker) {
                $worker->start();
            }
            usleep(300000);
            touch($barrier);
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput().$worker->getOutput());
            }

            $results = array_map(function (Process $worker): array {
                $lines = array_values(array_filter(explode("\n", trim($worker->getOutput()))));
                foreach (array_reverse($lines) as $line) {
                    $decoded = json_decode($line, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
                throw new \RuntimeException('Worker returned no JSON: '.$worker->getOutput().' '.$worker->getErrorOutput());
            }, $workers);
            $wins = count(array_filter($results, fn (array $result) => in_array($result['result'], ['reintroduced', 'restored'], true)));
            $this->assertSame(1, $wins, json_encode($results));
            $lead = DB::table('leads')->where('id', $this->fixture['lead'])->first();
            $this->assertNull($lead->archived_at);
            $winner = collect($results)->first(fn (array $result) => in_array($result['result'], ['reintroduced', 'restored'], true));
            $expectedStage = $winner['result'] === 'reintroduced' ? $this->fixture['new'] : $this->fixture['followup'];
            $this->assertSame($expectedStage, (int) $lead->lead_pipeline_stage_id);
        } finally {
            @unlink($barrier);
            $this->cleanupFixture();
        }
    }

    public function test_concurrent_archive_evaluation_and_override_update_are_row_locked(): void
    {
        $this->fixture = $this->makeArchivedLead();
        DB::table('leads')->where('id', $this->fixture['lead'])->update([
            'archived_at' => null,
            'followup_count' => 3,
            'archive_attempt_baseline' => 2,
            'archive_days_baseline_at' => now(),
        ]);
        $barrier = tempnam(sys_get_temp_dir(), 'crm-integration-override-barrier-');
        unlink($barrier);
        $workers = [
            new Process([PHP_BINARY, base_path('tests/Integration/concurrent-worker.php'), (string) $this->fixture['lead'], 'archive', $barrier], base_path(), $this->workerEnvironment()),
            new Process([PHP_BINARY, base_path('tests/Integration/concurrent-worker.php'), (string) $this->fixture['lead'], 'update-override', $barrier], base_path(), $this->workerEnvironment()),
        ];

        try {
            foreach ($workers as $worker) {
                $worker->start();
            }
            usleep(300000);
            touch($barrier);
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput().$worker->getOutput());
            }
            $lead = DB::table('leads')->where('id', $this->fixture['lead'])->first();
            $this->assertSame(100, (int) $lead->archive_after_attempts_override);
            $this->assertNull($lead->closed_at);
            $this->assertSame($this->fixture['followup'], (int) $lead->lead_pipeline_stage_id);
            if ($lead->archived_at === null) {
                $fresh = \Webkul\Lead\Models\Lead::query()->findOrFail($this->fixture['lead']);
                $this->assertFalse(app(\Webkul\Lead\Services\FollowupScheduleService::class)->archiveIfLimitReached($fresh));
                $this->assertNull($fresh->fresh()->archived_at);
            }
        } finally {
            @unlink($barrier);
            $this->cleanupFixture();
        }
    }

    protected function tearDown(): void
    {
        $this->cleanupFixture();
        parent::tearDown();
    }

    private function makeArchivedLead(): array
    {
        $now = now();
        $pipeline = DB::table('lead_pipelines')->insertGetId(['name' => 'Concurrent '.uniqid(), 'created_at' => $now, 'updated_at' => $now]);
        $stage = function (string $code, string $name) use ($pipeline): int {
            return (int) DB::table('lead_pipeline_stages')->insertGetId([
                'lead_pipeline_id' => $pipeline, 'code' => $code, 'name' => $name, 'probability' => 0, 'sort_order' => 1,
            ]);
        };
        $new = $stage('new', 'New');
        $followup = $stage('follow-up', 'Follow-up');
        $source = DB::table('lead_sources')->insertGetId(['name' => 'Concurrent source '.uniqid(), 'created_at' => $now, 'updated_at' => $now]);
        $type = DB::table('lead_types')->insertGetId(['name' => 'Concurrent type '.uniqid(), 'created_at' => $now, 'updated_at' => $now]);
        $person = DB::table('persons')->insertGetId(['name' => 'Concurrent person', 'emails' => json_encode(['race@example.test']), 'created_at' => $now, 'updated_at' => $now]);
        $lead = DB::table('leads')->insertGetId([
            'title' => 'Concurrent archived lead', 'user_id' => 1, 'lead_owner_id' => 1, 'person_id' => $person,
            'lead_source_id' => $source, 'lead_type_id' => $type, 'lead_pipeline_id' => $pipeline,
            'lead_pipeline_stage_id' => $followup, 'status' => 1, 'followup_count' => 2,
            'archive_attempt_baseline' => 2, 'archive_days_baseline_at' => $now->subDays(2),
            'archived_at' => $now->subDays(2), 'created_at' => $now->subDays(10), 'updated_at' => $now,
        ]);

        $configCodes = [
            'general.settings.followup_schedule.automatic_reintroduction_enabled' => '1',
            'general.settings.followup_schedule.reintroduction_after_days' => '1',
            'general.settings.followup_schedule.archive_after_attempts' => '1',
            'general.settings.followup_schedule.archive_after_days' => '3650',
        ];
        $configBefore = [];
        foreach ($configCodes as $code => $value) {
            $configBefore[$code] = DB::table('core_config')->where('code', $code)->value('value');
            DB::table('core_config')->updateOrInsert(['code' => $code], ['value' => $value, 'created_at' => $now, 'updated_at' => $now]);
        }

        return $this->fixture = compact('pipeline', 'new', 'followup', 'source', 'type', 'person', 'lead', 'configBefore');
    }

    private function cleanupFixture(): void
    {
        if (! $this->fixture) {
            return;
        }
        $activityIds = DB::table('lead_activities')->where('lead_id', $this->fixture['lead'])->pluck('activity_id');
        DB::table('lead_activities')->where('lead_id', $this->fixture['lead'])->delete();
        if ($activityIds->isNotEmpty()) {
            DB::table('activities')->whereIn('id', $activityIds)->delete();
        }
        DB::table('leads')->where('id', $this->fixture['lead'])->delete();
        DB::table('persons')->where('id', $this->fixture['person'])->delete();
        DB::table('lead_sources')->where('id', $this->fixture['source'])->delete();
        DB::table('lead_types')->where('id', $this->fixture['type'])->delete();
        DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $this->fixture['pipeline'])->delete();
        DB::table('lead_pipelines')->where('id', $this->fixture['pipeline'])->delete();
        foreach ($this->fixture['configBefore'] as $code => $value) {
            if ($value === null) {
                DB::table('core_config')->where('code', $code)->delete();
            } else {
                DB::table('core_config')->where('code', $code)->update(['value' => $value, 'updated_at' => now()]);
            }
        }
        $this->fixture = [];
    }

    private function workerEnvironment(): array
    {
        $username = getenv('DB_USERNAME');
        $password = getenv('DB_PASSWORD');
        if ($username !== 'crm_integration_test' || ! is_string($password) || $password === '') {
            throw new \RuntimeException('Concurrent integration workers require explicitly exported restricted database credentials.');
        }

        return [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306',
            'DB_DATABASE' => 'krayin_crm_integration_test', 'DB_USERNAME' => $username, 'DB_PASSWORD' => $password,
            'MAIL_MAILER' => 'array', 'CACHE_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
        ];
    }
}
