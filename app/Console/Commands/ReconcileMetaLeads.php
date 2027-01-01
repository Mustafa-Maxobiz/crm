<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Webkul\MetaLead\Jobs\ProcessMetaLeadWebhookJob;
use Webkul\MetaLead\Models\MetaLead;
use Webkul\MetaLead\Services\MetaGraphApiService;

class ReconcileMetaLeads extends Command
{
    protected $signature = 'meta-leads:reconcile {--dry-run} {--discover} {--retry-failed= : Retry one failed leadgen ID}';

    protected $description = 'Recover pending Meta imports and optionally discover recent missed webhooks';

    public function handle(MetaGraphApiService $graph): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $retryId = $this->option('retry-failed');
        if ($retryId !== null) {
            $query = MetaLead::query()->where('leadgen_id', $retryId)->where('import_status', 'failed')
                ->whereIn('last_import_error', ['graph_fetch_failed', 'crm_import_failed', 'attempts_exhausted']);
            if (! $query->exists()) {
                $this->error('No retryable failed import found.');
                return self::FAILURE;
            }
            if (! $dryRun) {
                $query->update(['import_status' => 'pending', 'import_attempts' => 0, 'next_retry_at' => null, 'processing_started_at' => null]);
            } else {
                $this->info('One failed import is eligible for explicit retry.');
            }
        }

        $count = $errors = 0;
        MetaLead::query()->whereRaw("leadgen_id REGEXP '^[0-9]+$'")->where(function ($query) {
            $query->where(function ($pending) {
                $pending->where('import_status', 'pending')->where(function ($due) {
                    $due->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now());
                });
            })->orWhere(function ($stale) {
                $stale->where('import_status', 'processing')->where(function ($expired) {
                    $expired->whereNull('processing_started_at')->orWhere('processing_started_at', '<=', now()->subMinutes(5));
                });
            });
        })->chunkById(100, function ($rows) use (&$count, &$errors, $dryRun) {
            foreach ($rows as $row) {
                $count++;
                if (! $dryRun) {
                    try {
                        ProcessMetaLeadWebhookJob::dispatch($row->leadgen_id);
                    } catch (\Throwable) {
                        $errors++;
                    }
                }
            }
        });
        $this->info(($dryRun ? 'Eligible' : 'Submitted').' existing imports: '.$count);

        if ($this->option('discover') || config('meta_lead.reconcile_enabled')) {
            try {
                $pageId = (string) config('meta_lead.page_id');
                if (! preg_match('/^\d+$/D', $pageId)) {
                    throw new \RuntimeException('Page ID missing.');
                }
                $discovered = 0;
                foreach ($graph->recentLeadIds($pageId, now()->subHours(max(1, min(168, (int) config('meta_lead.reconcile_lookback_hours', 48))))) as $id) {
                    if ($id === '444444444444' || MetaLead::query()->where('leadgen_id', $id)->exists()
                        || \Illuminate\Support\Facades\DB::table('meta_lead_import_tombstones')->where('leadgen_id', $id)->exists()) {
                        continue;
                    }
                    $discovered++;
                    if (! $dryRun) {
                        try {
                            ProcessMetaLeadWebhookJob::dispatch($id, (int) $pageId);
                        } catch (\Throwable) {
                            $errors++;
                        }
                    }
                }
                $this->info(($dryRun ? 'Potential missing' : 'Submitted missing').' imports: '.$discovered);
            } catch (\Throwable) {
                $this->error('Meta discovery incomplete; check safe Graph diagnostics.');
                $errors++;
            }
        }
        if ($errors) {
            $this->error("Import/reconciliation errors: {$errors}");
        }
        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
