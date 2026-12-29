<?php

namespace Webkul\Admin\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Services\DeveloperJobActivityService;
use Webkul\Lead\Services\JobApplicationAccessService;
use Webkul\Lead\Services\SourceAccessService;
use Webkul\User\Models\User;

class PersonalActivitiesService
{
    public function __construct(
        private NotificationInboxService $links,
        private SourceAccessService $salesAccess,
        private JobApplicationAccessService $jobAccess,
        private DeveloperJobActivityService $developerAccess,
    ) {}

    public function page(User $user, string $status, ?string $from, ?string $to): LengthAwarePaginator
    {
        $id = (int) $user->id;
        $now = now()->toDateTimeString();
        $salesRoute = lead_route_name('view', lead_variant_for_user($user));
        $canSeeSales = $this->links->allowedRoute($user, $salesRoute);
        $canSeeJobs = $this->links->allowedRoute($user, 'admin.job_applications.show');
        $isDeveloper = $this->developerAccess->isDeveloper($user);

        // Every branch is scoped to the current user before being combined.
        $activities = DB::table('activities')
            ->where(fn ($q) => $q->where('user_id', $id)
                ->orWhereExists(fn ($p) => $p->selectRaw('1')->from('activity_participants')
                    ->whereColumn('activity_participants.activity_id', 'activities.id')->where('user_id', $id)))
            ->whereNotNull('schedule_from')
            ->selectRaw("'sales' as source, 'activity' as kind, id as reference_id, id as item_id, title, type, schedule_from as due_at")
            ->selectRaw("CASE WHEN is_done = 1 THEN 'completed' WHEN COALESCE(schedule_to, schedule_from) < ? THEN 'overdue' ELSE 'scheduled' END as status", [$now]);
        if (! $canSeeSales && ! $this->links->allowedRoute($user, 'admin.activities.index')) {
            $activities->whereRaw('1 = 0');
        }

        if ($canSeeSales) {
            $leads = Lead::query()->where('leads.user_id', $id)
                ->whereNull('leads.closed_at')->whereNotNull('leads.next_followup_date');
            $this->salesAccess->applyLeadQueryScope($leads);
            $allowed = $this->salesAccess->getExpandedSourceIds($user);
            if ($allowed === []) {
                $leads->whereRaw('1 = 0');
            } elseif ($allowed !== null) {
                $leads->where(fn ($q) => $q->whereIn('lead_source_id', $allowed)->orWhereIn('lead_sub_source_id', $allowed)
                    ->orWhere(fn ($s) => $s->whereNull('lead_source_id')->whereNull('lead_sub_source_id')));
            }
            $leads->selectRaw("'sales' as source, 'lead-followup' as kind, leads.id as reference_id, leads.id as item_id, title, 'followup' as type, next_followup_date as due_at")
                ->selectRaw("CASE WHEN next_followup_date < ? THEN 'overdue' ELSE 'scheduled' END as status", [$now]);
            $activities->unionAll($leads->toBase());
        }

        if ($canSeeJobs) {
            $applications = $this->jobAccess->applyVisibility(JobApplication::query(), $user)
                ->whereRaw('COALESCE(assigned_user_id, creator_id) = ?', [$id])->select('id');
            $jobs = DB::table('job_application_follow_ups as f')->join('job_applications as j', 'j.id', '=', 'f.job_application_id')
                ->whereIn('f.job_application_id', clone $applications)
                ->selectRaw("'job' as source, 'job' as kind, j.id as reference_id, f.id as item_id, CONCAT(j.company_name, ' · ', j.position) as title, 'followup' as type, f.scheduled_at as due_at")
                ->selectRaw("CASE WHEN f.status = 'pending' THEN CASE WHEN f.scheduled_at < ? THEN 'overdue' ELSE 'scheduled' END ELSE f.status END as status", [$now]);
            $activities->unionAll($jobs);
        }

        if ($isDeveloper || $canSeeJobs) {
            $developer = DB::table('developer_job_activities')
                ->selectRaw("'developer' as source, 'developer' as kind, id as reference_id, id as item_id, title, type, COALESCE(scheduled_start, deadline) as due_at")
                ->selectRaw("CASE WHEN status IN ('scheduled', 'in_progress') AND COALESCE(scheduled_end, deadline, scheduled_start) < ? THEN 'overdue' ELSE status END as status", [$now]);
            if ($isDeveloper) {
                $developer->where('assigned_developer_id', $id);
            } else {
                $developer->whereIn('job_application_id', clone $applications);
            }
            $activities->unionAll($developer);
        }

        $query = DB::query()->fromSub($activities, 'personal_activities');
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($from && $to) {
            $query->whereBetween('due_at', [$from, $to]);
        }
        $page = $query->orderByRaw("CASE WHEN status = 'overdue' THEN 0 ELSE 1 END")
            ->orderByDesc('due_at')->orderBy('source')->orderBy('kind')->orderByDesc('item_id')->paginate(20)->withQueryString();
        $page->getCollection()->each(function ($item) use ($user) {
            $item->url = $this->links->recordLink($item->source, $item->kind, (int) $item->reference_id, $user);
            // The SQL list scope is deliberately not a substitute for detail access.
            if ($item->kind === 'lead-followup' && ! $item->url) {
                $item->title = __('admin::notifications.restricted-record');
            }
        });

        return $page;
    }
}
