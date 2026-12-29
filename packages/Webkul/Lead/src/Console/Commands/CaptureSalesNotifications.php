<?php

namespace Webkul\Lead\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Lead\Services\SalesNotificationCaptureService;

class CaptureSalesNotifications extends Command
{
    protected $signature = 'crm:capture-notifications';

    protected $description = 'Persist due sales follow-up and activity reminders for active recipients';

    public function handle(SalesNotificationCaptureService $capture): int
    {
        $this->info('Notifications captured: '.$capture->capture());

        return self::SUCCESS;
    }
}
