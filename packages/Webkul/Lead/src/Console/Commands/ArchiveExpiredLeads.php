<?php

namespace Webkul\Lead\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Services\FollowupScheduleService;

class ArchiveExpiredLeads extends Command
{
    protected $signature = 'leads:archive-expired';

    protected $description = 'Archive active follow-up leads when their attempt or age limit is reached';

    public function __construct(protected FollowupScheduleService $followupScheduleService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $archived = 0;

        Lead::query()
            ->whereNull('closed_at')
            ->whereNull('lead_disqualification_reason')
            ->whereHas('stage', fn ($query) => $query->where('code', 'follow-up'))
            ->chunkById(200, function ($leads) use (&$archived) {
                foreach ($leads as $lead) {
                    if ($this->followupScheduleService->archiveIfLimitReached($lead)) {
                        $archived++;
                    }
                }
            });

        $this->info("Archived {$archived} expired follow-up lead(s).");

        return self::SUCCESS;
    }
}
