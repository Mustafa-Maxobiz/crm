<?php

namespace Webkul\Lead\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webkul\Lead\Services\ArchivedLeadReintroductionService;
use Webkul\Lead\Services\FollowupScheduleService;

class ReintroduceArchivedLeads extends Command
{
    protected $signature = 'leads:reintroduce-archived {--dry-run : Report eligible leads without changing data}';
    protected $description = 'Reintroduce archived leads after their configured waiting period';

    public function __construct(protected ArchivedLeadReintroductionService $service, protected FollowupScheduleService $settings)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $counts = ['processed' => 0, 'reintroduced' => 0, 'skipped' => 0, 'failed' => 0];
        if (! $this->settings->automaticReintroductionEnabled()) {
            $this->info('Automatic lead reintroduction is disabled.');
            return self::SUCCESS;
        }

        $this->service->eligibleQuery()->select('leads.id')->chunkById(200, function ($rows) use (&$counts) {
            foreach ($rows as $row) {
                $counts['processed']++;
                try {
                    $result = $this->service->reintroduce((int) $row->id, (bool) $this->option('dry-run'));
                    if ($result === 'reintroduced' || $result === 'dry_run') $counts['reintroduced']++;
                    else $counts['skipped']++;
                } catch (Throwable $e) {
                    $counts['failed']++;
                    Log::error('Automatic archived lead reintroduction failed.', [
                        'lead_id' => (int) $row->id,
                        'error_class' => $e::class,
                    ]);
                }
            }
        });

        $this->info(sprintf('Processed %d; reintroduced %d%s; skipped %d; failed %d.', $counts['processed'], $counts['reintroduced'], $this->option('dry-run') ? ' eligible (dry run)' : '', $counts['skipped'], $counts['failed']));
        return $counts['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
