<?php

namespace Webkul\Lead\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Models\JobApplicationFollowUp;
use Webkul\User\Models\User;

/**
 * Responsibility is the current assignee (or creator when unassigned).
 * Historical work is credited to its recorded actor, independently of transfers.
 */
class JobTeamPerformanceService
{
    public function __construct(protected JobApplicationAccessService $access) {}

    private function visible(User $actor): Builder
    {
        return $this->access->applyVisibility(JobApplication::query(), $actor);
    }

    public function members(User $actor)
    {
        abort_unless($this->access->canViewTeamPerformance($actor), 403);

        return User::query()->whereIn('id', $this->access->teamPerformanceMemberIds($actor))
            ->orderByRaw('id = ? DESC', [$actor->id])->orderBy('name')->get(['id', 'name', 'status']);
    }

    public function summary(User $actor, Carbon $from, Carbon $to): array
    {
        $members = $this->members($actor);
        $memberIds = $members->pluck('id')->all();
        $owner = JobApplicationAccessService::RESPONSIBLE_USER_SQL;
        $visible = $this->visible($actor);
        $active = (clone $visible)->whereNull('job_applications.archived_at');
        $teamActive = (clone $active)->whereIn(DB::raw($owner), $memberIds);
        $now = now();

        $buckets = (clone $teamActive)->selectRaw("$owner as responsible_id, bucket, COUNT(*) as total")
            ->groupByRaw("$owner, bucket")->get()->groupBy('responsible_id');
        $archived = (clone $visible)->whereNotNull('job_applications.archived_at')->whereIn(DB::raw($owner), $memberIds)
            ->selectRaw("$owner as responsible_id, COUNT(*) as total")->groupByRaw($owner)->pluck('total', 'responsible_id');
        $created = (clone $visible)->whereIn('creator_id', $memberIds)->whereBetween('created_at', [$from, $to])
            ->selectRaw('creator_id, COUNT(*) as total')->groupBy('creator_id')->pluck('total', 'creator_id');
        $closed = (clone $teamActive)->whereIn('bucket', ['won','lost'])->whereBetween('closed_at', [$from, $to])
            ->selectRaw("$owner as responsible_id, bucket, COUNT(*) as total")->groupByRaw("$owner, bucket")->get()->groupBy('responsible_id');

        $visibleIds = fn () => (clone $visible)->select('job_applications.id');
        $activeIds = fn () => (clone $teamActive)->select('job_applications.id');

        $completed = DB::table('job_application_follow_ups')->whereIn('job_application_id', $visibleIds())
            ->whereIn('completed_by', $memberIds)->where('status', 'completed')->whereBetween('completed_at', [$from, $to])
            ->selectRaw('completed_by, COUNT(*) as total')->groupBy('completed_by')->pluck('total', 'completed_by');
        $createdActivities = DB::table('developer_job_activities')->whereIn('job_application_id', $visibleIds())
            ->whereIn('created_by', $memberIds)->whereBetween('created_at', [$from, $to])
            ->selectRaw('created_by, type, COUNT(*) as total')->groupBy('created_by', 'type')->get()->groupBy('created_by');

        $followUps = DB::table('job_application_follow_ups as f')
            ->join('job_applications', 'job_applications.id', '=', 'f.job_application_id')
            ->whereIn('f.job_application_id', $activeIds())->where('job_applications.bucket', 'follow_up')->where('f.status', 'pending')
            ->selectRaw("$owner as responsible_id, COUNT(*) as pending, SUM(CASE WHEN f.scheduled_at < ? THEN 1 ELSE 0 END) as overdue", [$now])
            ->groupByRaw($owner)->get()->keyBy('responsible_id');
        $activities = DB::table('developer_job_activities as a')
            ->join('job_applications', 'job_applications.id', '=', 'a.job_application_id')
            ->whereIn('a.job_application_id', $activeIds())
            ->selectRaw("$owner as responsible_id, a.type, a.status, COUNT(*) as total")
            ->selectRaw("SUM(CASE WHEN a.status = 'scheduled' AND (CASE WHEN a.type = 'interview' THEN a.scheduled_start ELSE a.deadline END) < ? THEN 1 ELSE 0 END) as overdue", [$now])
            ->groupByRaw("$owner, a.type, a.status")->get()->groupBy('responsible_id');

        $rows = $members->map(function ($member) use ($actor, $buckets, $archived, $created, $closed, $completed, $createdActivities, $followUps, $activities) {
            $id = $member->id;
            $bucketCounts = array_fill_keys(JobApplication::BUCKETS, 0);
            foreach ($buckets->get($id, collect()) as $bucket) {
                $bucketCounts[$bucket->bucket] = (int) $bucket->total;
            }
            $outcomes = $closed->get($id, collect())->pluck('total', 'bucket');
            $counts = $createdActivities->get($id, collect())->pluck('total', 'type');
            $currentActivities = [];
            foreach (DeveloperJobActivity::TYPES as $type) {
                $statuses = $activities->get($id, collect())->where('type', $type);
                $currentActivities[$type] = array_replace(
                    array_fill_keys(DeveloperJobActivity::STATUSES, 0),
                    $statuses->pluck('total', 'status')->map(fn ($count) => (int) $count)->all(),
                    ['overdue' => (int) $statuses->sum('overdue')]
                );
            }
            $won = (int) ($outcomes['won'] ?? 0);
            $lost = (int) ($outcomes['lost'] ?? 0);

            return [
                'id' => (int) $id,
                'name' => $member->name,
                'active' => (bool) $member->status,
                'is_self' => (int) $id === (int) $actor->id,
                'total' => array_sum($bucketCounts),
                'buckets' => $bucketCounts,
                'archived' => (int) ($archived[$id] ?? 0),
                'created' => (int) ($created[$id] ?? 0),
                'followups_completed' => (int) ($completed[$id] ?? 0),
                'interviews_created' => (int) ($counts['interview'] ?? 0),
                'assessments_created' => (int) ($counts['assessment'] ?? 0),
                'won_in_period' => $won,
                'lost_in_period' => $lost,
                'win_rate' => $won + $lost ? round(100 * $won / ($won + $lost), 1) : null,
                'followups_pending' => (int) ($followUps[$id]->pending ?? 0),
                'followups_overdue' => (int) ($followUps[$id]->overdue ?? 0),
                'activities' => $currentActivities,
                'overdue' => (int) ($followUps[$id]->overdue ?? 0) + $currentActivities['interview']['overdue'] + $currentActivities['assessment']['overdue'],
            ];
        })->values();

        return [
            'members' => $rows,
            'total' => $rows->sum('total'),
            'mine' => $rows->firstWhere('is_self', true)['total'] ?? 0,
            'team' => $rows->where('is_self', false)->sum('total'),
            'other_visible' => (clone $active)->where(function ($query) use ($owner, $memberIds) {
                $query->whereNotIn(DB::raw($owner), $memberIds)->orWhereRaw("$owner IS NULL");
            })->count(),
            'buckets' => collect(JobApplication::BUCKETS)->mapWithKeys(fn ($bucket) => [$bucket => $rows->sum("buckets.$bucket")])->all(),
            'created' => $rows->sum('created'),
            'followups_completed' => $rows->sum('followups_completed'),
            'interviews_created' => $rows->sum('interviews_created'),
            'assessments_created' => $rows->sum('assessments_created'),
            'overdue' => $rows->sum('overdue'),
        ];
    }

    public function details(User $actor, int $memberId): array
    {
        abort_unless($this->members($actor)->contains('id', $memberId), 404);
        $visible = $this->visible($actor);
        $owner = JobApplicationAccessService::RESPONSIBLE_USER_SQL;
        $owned = (clone $visible)->whereRaw("$owner = ?", [$memberId]);
        $visibleIds = fn () => (clone $visible)->select('job_applications.id');
        $ownedIds = fn () => (clone $owned)->select('job_applications.id');
        $params = request()->except('fragment');
        $applications = (clone $owned)->with(['creator:id,name', 'assignedUser:id,name', 'jobSource:id,name'])
            ->orderByRaw('job_applications.archived_at IS NOT NULL ASC')->orderByRaw(RecordRecency::jobs().' DESC')
            ->orderByDesc('job_applications.id')->paginate(20, ['job_applications.*'], 'applications_page')->appends($params);

        // Activity rows can include work performed on a transferred application,
        // but never outside the caller's existing application visibility.
        $followups = JobApplicationFollowUp::query()->whereIn('job_application_id', $visibleIds())
            ->where(fn ($query) => $query->whereIn('job_application_id', $ownedIds())->orWhere('created_by', $memberId)->orWhere('completed_by', $memberId))
            ->with(['application:id,job_id,company_name,archived_at', 'creator:id,name', 'completer:id,name'])
            ->orderByDesc('scheduled_at')->orderByDesc('id')->paginate(15, ['*'], 'followups_page')->appends($params);
        $activities = DeveloperJobActivity::query()->whereIn('job_application_id', $visibleIds())
            ->where(fn ($query) => $query->whereIn('job_application_id', $ownedIds())->orWhere('created_by', $memberId)->orWhere('completed_by', $memberId))
            ->with(['application:id,job_id,company_name,archived_at', 'developer:id,name', 'creator:id,name', 'completer:id,name'])
            ->orderByRaw('COALESCE(scheduled_start, deadline) DESC')->orderByDesc('id')->paginate(15, ['*'], 'activities_page')->appends($params);

        return compact('applications', 'followups', 'activities');
    }
}
