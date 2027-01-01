<?php

namespace Webkul\Lead\Providers;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Webkul\Lead\Console\Commands\BackfillLeadTitles;
use Webkul\Lead\Console\Commands\CaptureSalesNotifications;
use Webkul\Lead\Console\Commands\ArchiveExpiredJobApplications;
use Webkul\Lead\Console\Commands\ArchiveExpiredLeads;
use Webkul\Lead\Console\Commands\ReintroduceArchivedLeads;
use Webkul\Lead\Console\Commands\SendFollowupReminders;
use Webkul\Lead\Console\Commands\SendDeveloperActivityReminders;
use Webkul\Lead\Console\Commands\SendJobApplicationFollowUpReminders;

class LeadServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot(Router $router)
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'lead');

        if ($this->app->runningInConsole()) {
            $this->commands([
                SendFollowupReminders::class,
                CaptureSalesNotifications::class,
                BackfillLeadTitles::class,
                ArchiveExpiredJobApplications::class,
                ArchiveExpiredLeads::class,
                ReintroduceArchivedLeads::class,
                SendDeveloperActivityReminders::class,
                SendJobApplicationFollowUpReminders::class,
            ]);
        }
    }

    /**
     * Register services.
     *
     * @return void
     */
    public function register() {}
}
