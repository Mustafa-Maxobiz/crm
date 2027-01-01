<?php

namespace App\Providers;

use App\Services\CrmRealtime;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\Activity\Models\Activity;
use Webkul\Email\Models\Email;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\Lead\Models\JobApplicationFollowUp;

/** Observe writes from HTTP, imports, background commands and services alike. */
class CrmRealtimeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CrmRealtime::class);
    }

    public function boot(): void
    {
        $sync = fn () => app(CrmRealtime::class);

        $leadChanged = fn (Lead $lead) => $sync()->lead((int) $lead->id, [$lead->user_id, $lead->lead_owner_id, $lead->getRawOriginal('user_id'), $lead->getRawOriginal('lead_owner_id')]);
        Lead::saved(function (Lead $lead) use ($leadChanged) {
            if ($lead->wasRecentlyCreated || $lead->wasChanged()) $leadChanged($lead);
        });
        Lead::deleted($leadChanged);
        Lead::restored($leadChanged);
        // Controller events cover relationship-only edits after pivot changes.
        Event::listen('lead.update.after', $leadChanged);
        Event::listen('lead.create.after', $leadChanged);
        Event::listen('leads.tag.create.after', $leadChanged);
        Event::listen('leads.tag.delete.after', $leadChanged);

        $jobChanged = fn (JobApplication $job) => $sync()->job((int) $job->id, [$job->creator_id, $job->assigned_user_id, $job->getRawOriginal('assigned_user_id')]);
        JobApplication::saved(function (JobApplication $job) use ($jobChanged) {
            if ($job->wasRecentlyCreated || $job->wasChanged()) $jobChanged($job);
        });
        JobApplication::deleting($jobChanged);

        $developerChanged = fn (DeveloperJobActivity $activity) => $sync()->job((int) $activity->job_application_id, [$activity->assigned_developer_id, $activity->getRawOriginal('assigned_developer_id'), $activity->created_by, $activity->completed_by]);
        DeveloperJobActivity::saved(function (DeveloperJobActivity $activity) use ($developerChanged) {
            if ($activity->wasRecentlyCreated || $activity->wasChanged()) $developerChanged($activity);
        });
        DeveloperJobActivity::deleted($developerChanged);
        $followUpChanged = fn (JobApplicationFollowUp $followup) => $sync()->job((int) $followup->job_application_id, [$followup->created_by, $followup->completed_by]);
        JobApplicationFollowUp::saved($followUpChanged);
        JobApplicationFollowUp::deleted($followUpChanged);

        Activity::saved(function (Activity $activity) use ($sync) {
            if ($activity->wasRecentlyCreated || $activity->wasChanged()) $sync()->activity($activity);
        });
        Activity::deleting(fn (Activity $activity) => $sync()->activity($activity));
        Event::listen('activity.create.after', fn (Activity $activity) => $sync()->activity($activity));
        Event::listen('activity.update.after', fn (Activity $activity) => $sync()->activity($activity));

        Email::created(function (Email $email) use ($sync) {
            if ($email->lead_id) $sync()->lead((int) $email->lead_id);
        });
    }
}
