<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('inbound-emails:process')->everyFiveMinutes();

        // Send follow-up reminders daily at 9:00 AM with email notifications
        $schedule->command('leads:send-followup-reminders --email')
            ->dailyAt('09:00')
            ->timezone(config('app.timezone'));

        $schedule->command('leads:archive-expired')
            ->dailyAt('00:05')
            ->timezone(config('app.timezone'))
            ->withoutOverlapping();

        $schedule->command('job-applications:archive-expired')
            ->dailyAt('00:10')
            ->timezone(config('app.timezone'))
            ->withoutOverlapping();

        $schedule->command('leads:reintroduce-archived')
            ->dailyAt('00:15')
            ->timezone(config('app.timezone'))
            ->withoutOverlapping();

        $schedule->command('job-applications:send-follow-up-reminders')
            ->everyFifteenMinutes()
            ->timezone(config('app.timezone'))
            ->withoutOverlapping();

        $schedule->command('meta-leads:reconcile')->everyFifteenMinutes()->withoutOverlapping();

        $schedule->command('crm:capture-notifications')
            ->everyMinute()
            ->withoutOverlapping();

        $schedule->command('developer-activities:send-reminders')
            ->everyMinute()
            ->timezone(config('app.timezone'))
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
