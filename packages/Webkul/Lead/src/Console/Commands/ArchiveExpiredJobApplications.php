<?php

namespace Webkul\Lead\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Lead\Services\JobApplicationService;

class ArchiveExpiredJobApplications extends Command
{
    protected $signature = 'job-applications:archive-expired {--dry-run : Report eligible applications without changing them}';

    protected $description = 'Archive job applications that remain in New Application for 1 month';

    public function __construct(protected JobApplicationService $jobApplicationService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $archived = $this->jobApplicationService->archiveExpiredNewApplications(1, (bool) $this->option('dry-run'));

        $this->info(($this->option('dry-run') ? 'Would archive ' : 'Archived ')."{$archived} expired job application(s).");

        return self::SUCCESS;
    }
}
