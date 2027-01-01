<?php

namespace Webkul\Lead\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Services\JobApplicationAccessService;
use Webkul\User\Contracts\User as UserContract;

class JobApplicationRepository
{
    public function __construct(protected JobApplicationAccessService $accessService) {}

    public function query(?UserContract $user = null): Builder
    {
        return $this->accessService->applyVisibility(
            JobApplication::query()->whereNull('job_applications.archived_at')->with(['creator', 'assignedUser', 'jobSource']),
            $user,
        );
    }

    public function archivedQuery(?UserContract $user = null): Builder
    {
        return $this->accessService->applyVisibility(
            JobApplication::query()->whereNotNull('job_applications.archived_at')->with(['creator', 'assignedUser', 'jobSource']),
            $user,
        );
    }

    public function findOrFail(int $id, ?UserContract $user = null): JobApplication
    {
        return $this->query($user)->with('activities.user')->findOrFail($id);
    }

    /**
     * Bound each Kanban column query so large histories do not load every card.
     * Each query uses the same SQL visibility scope as list and detail reads.
     *
     * @return array{applications: array<string, \Illuminate\Support\Collection>, has_more: array<string, bool>}
     */
    public function kanbanGroups(int $perBucket = 250, ?UserContract $user = null): array
    {
        $applications = [];
        $hasMore = [];

        foreach (JobApplication::BUCKETS as $bucket) {
            $records = $this->query($user)
                ->where('bucket', $bucket)
                ->orderByRaw(\Webkul\Lead\Services\RecordRecency::jobs().' DESC')
                ->orderByDesc('id')
                ->limit($perBucket + 1)
                ->get();

            $hasMore[$bucket] = $records->count() > $perBucket;
            $applications[$bucket] = $records->take($perBucket)->values();
        }

        return ['applications' => $applications, 'has_more' => $hasMore];
    }

    public function create(array $data): JobApplication
    {
        return JobApplication::query()->create($data);
    }
}
