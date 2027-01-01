<?php

namespace Webkul\Lead\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\DeveloperJobActivity;

class SendDeveloperActivityReminders extends Command
{
    protected $signature = 'developer-activities:send-reminders';

    protected $description = 'Queue due interview and assessment reminders for assigned developers.';

    public function handle(): int
    {
        $now = now(config('app.timezone'));
        $windows = [
            ['type' => 'interview', 'column' => 'scheduled_start', 'from' => $now->copy()->addMinutes(14), 'to' => $now->copy()->addMinutes(15), 'key' => 'interview-15m'],
            ['type' => 'assessment', 'column' => 'deadline', 'from' => $now->copy()->addHours(23)->addMinutes(59), 'to' => $now->copy()->addDay(), 'key' => 'assessment-1d'],
        ];
        $queued = 0;

        foreach ($windows as $window) {
            DeveloperJobActivity::query()->whereHas('application', fn ($query) => $query->active())->with('application')
                ->where('type', $window['type'])
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->whereBetween($window['column'], [$window['from'], $window['to']])
                ->orderBy('id')->chunkById(200, function ($activities) use ($window, &$queued) {
                    foreach ($activities as $activity) {
                        $created = DB::transaction(function () use ($activity, $window) {
                            if (! \Webkul\Lead\Models\JobApplication::query()->active()->lockForUpdate()->find($activity->job_application_id)) {
                                return false;
                            }
                            $locked = DeveloperJobActivity::query()->lockForUpdate()->with('application')->find($activity->id);
                            if (! $locked || $locked->type !== $window['type'] || ! in_array($locked->status, ['scheduled', 'in_progress'], true)
                                || ! $locked->{$window['column']}?->betweenIncluded($window['from'], $window['to'])) {
                                return false;
                            }

                            $inserted = DB::table('developer_job_activity_notifications')->insertOrIgnore([
                                'developer_job_activity_id' => $locked->id,
                                'recipient_user_id' => $locked->assigned_developer_id,
                                'event_key' => 'reminder-'.$window['key'].'-schedule-'.$locked->schedule_version.'-assignment-'.$locked->assignment_version,
                                'payload' => json_encode([
                                    'type' => 'reminder', 'activity_type' => $locked->type,
                                    'title' => $locked->title, 'company_name' => $locked->application?->company_name,
                                    'position' => $locked->application?->position,
                                    'url' => route('admin.developer.activities.show', $locked->id),
                                    'due_at' => $locked->{$window['column']}?->toIso8601String(),
                                    'reminder_column' => $window['column'],
                                    'window_from' => $window['from']->toIso8601String(),
                                    'window_to' => $window['to']->toIso8601String(),
                                    'schedule_version' => (int) $locked->schedule_version,
                                    'assignment_version' => (int) $locked->assignment_version,
                                ]),
                                'created_at' => now(), 'updated_at' => now(),
                            ]);
                            if ($inserted) {
                                app(\App\Services\CrmRealtime::class)->inbox([(int) $locked->assigned_developer_id]);
                                $locked->events()->create(['event_type' => 'reminder_queued', 'payload' => ['reminder' => $window['key']]]);
                            }

                            return (bool) $inserted;
                        });
                        $queued += (int) $created;
                    }
                });
        }

        $this->info("Queued {$queued} developer reminders.");

        return self::SUCCESS;
    }
}
