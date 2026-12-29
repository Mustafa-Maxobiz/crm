<?php

namespace Webkul\Lead\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Models\JobApplicationFollowUp;
use Webkul\Lead\Models\JobApplicationNotification;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

class SendJobApplicationFollowUpReminders extends Command
{
    protected $signature = 'job-applications:send-follow-up-reminders {--dry-run : Show due reminders without writing notifications}';

    protected $description = 'Queue idempotent LGE Jobs follow-up reminders for due application follow-ups.';

    public function handle(): int
    {
        $due = JobApplicationFollowUp::query()
            ->with('application')
            ->where('status', 'pending')
            ->where('scheduled_at', '<=', now(config('app.timezone')))
            ->whereHas('application', fn ($query) => $query->where('bucket', 'follow_up'))
            ->orderBy('scheduled_at')
            ->limit(500)
            ->get();

        $queued = 0;
        $skipped = 0;

        foreach ($due as $followUp) {
            $application = $followUp->application;
            $recipientId = (int) ($application->assigned_user_id ?: $application->creator_id);
            $recipient = User::query()->whereKey($recipientId)->where('status', 1)->first();

            if (! $recipient || ! $this->isLgeJobsUser($recipient)) {
                $skipped++;
                continue;
            }

            if ($this->option('dry-run')) {
                $queued++;
                continue;
            }

            $inserted = JobApplicationNotification::query()->insertOrIgnore([
                'job_application_id' => $application->id,
                'recipient_user_id' => $recipientId,
                'follow_up_id' => $followUp->id,
                'event_key' => 'follow-up-due-'.$followUp->id,
                'payload' => json_encode([
                    'type' => 'follow_up_due',
                    'attempt' => $followUp->attempt_number,
                    'scheduled_at' => $followUp->scheduled_at?->toIso8601String(),
                    'company_name' => $application->company_name,
                    'position' => $application->position,
                    'url' => route('admin.job_applications.show', $application->id),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $queued += $inserted;
            if ($inserted) app(\App\Services\CrmRealtime::class)->inbox([$recipientId]);
        }

        $this->info(sprintf(
            'Due follow-ups: %d | Notifications queued: %d | Skipped: %d',
            $due->count(),
            $queued,
            $skipped
        ));

        return self::SUCCESS;
    }

    protected function isLgeJobsUser(User $user): bool
    {
        $roleIds = Role::query()->whereRaw('LOWER(TRIM(name)) = ?', ['lge – jobs'])->pluck('id');

        return $roleIds->contains((int) $user->role_id)
            || $user->roles()->whereIn('roles.id', $roleIds)->exists();
    }
}
