<?php

namespace Webkul\Admin\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Services\DeveloperJobActivityService;
use Webkul\Lead\Services\JobApplicationAccessService;
use Webkul\Lead\Services\SourceAccessService;
use Webkul\User\Models\User;

class NotificationInboxService
{
    private const TABLES = [
        'sales' => 'crm_activity_notifications',
        'job' => 'job_application_notifications',
        'developer' => 'developer_job_activity_notifications',
    ];

    public function __construct(
        private SourceAccessService $salesAccess,
        private JobApplicationAccessService $jobAccess,
        private DeveloperJobActivityService $developerAccess,
    ) {}

    private function recipientQuery(string $source, int $userId): Builder
    {
        abort_unless(isset(self::TABLES[$source]), 404);

        return DB::table(self::TABLES[$source])->where('recipient_user_id', $userId);
    }

    private function inboxQuery(int $userId, string $filter): Builder
    {
        $union = null;
        foreach (self::TABLES as $source => $table) {
            $query = $this->recipientQuery($source, $userId);
            if ($filter === 'unread') {
                $query->whereNull('read_at');
            } elseif ($filter === 'read') {
                $query->whereNotNull('read_at');
            }
            $reference = match ($source) {
                'sales' => 'reference_id',
                'job' => 'job_application_id',
                'developer' => 'developer_job_activity_id',
            };
            $query->select('id', 'payload', 'created_at', 'read_at', "$reference as reference_id")
                ->selectRaw('? as source', [$source])
                ->selectRaw($source === 'sales' ? 'kind, scheduled_at' : "'$source' as kind, NULL as scheduled_at");
            $union = $union ? $union->unionAll($query) : $query;
        }

        return DB::query()->fromSub($union, 'inbox')->orderByDesc('created_at')->orderByDesc('source')->orderByDesc('id');
    }

    public function unreadCount(int $userId): int
    {
        return array_sum(array_map(fn ($source) => $this->recipientQuery($source, $userId)->whereNull('read_at')->count(), array_keys(self::TABLES)));
    }

    public function page(User $user, string $filter, int $size): CursorPaginator
    {
        $page = $this->inboxQuery((int) $user->id, $filter)->cursorPaginate($size);
        // Preserve the raw cursor fields for stable keyset pagination across all sources.
        $page->getCollection()->each(fn ($row) => $row->presentation = $this->present($row, $user));

        return $page;
    }

    public function preview(User $user): array
    {
        return $this->inboxQuery((int) $user->id, 'unread')->limit(10)->get()
            ->map(fn ($row) => $this->present($row, $user))->all();
    }

    public function markRead(int $userId, string $key): void
    {
        abort_unless(preg_match('/^(sales|job|developer)-([1-9][0-9]*)$/D', $key, $match), 404);
        $query = $this->recipientQuery($match[1], $userId)->where('id', $match[2]);
        abort_unless($query->exists(), 404);
        if ($query->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()])) {
            app(\App\Services\CrmRealtime::class)->inbox([$userId]);
        }
    }

    public function markAllRead(int $userId): void
    {
        DB::transaction(function () use ($userId) {
            $changed = 0;
            foreach (array_keys(self::TABLES) as $source) {
                $changed += $this->recipientQuery($source, $userId)->whereNull('read_at')
                    ->update(['read_at' => now(), 'updated_at' => now()]);
            }
            if ($changed) app(\App\Services\CrmRealtime::class)->inbox([$userId]);
        });
    }

    private function present(object $row, User $user): array
    {
        $payload = json_decode((string) $row->payload, true) ?: [];
        $type = (string) ($payload['type'] ?? 'notification');
        $title = $payload['title'] ?? implode(' · ', array_filter([$payload['company_name'] ?? null, $payload['position'] ?? null]));
        $title = $title ?: str($type)->replace('_', ' ')->title()->toString();

        if ($row->source === 'developer' && in_array($type, ['assigned', 'updated', 'rescheduled', 'reassigned_away', 'cancelled', 'started', 'completed'], true)) {
            $activityType = ucfirst($payload['activity_type'] ?? 'Activity');
            $action = match ($type) {
                'reassigned_away' => 'reassigned to another developer',
                default => str_replace('_', ' ', $type),
            };
            $title = $activityType.' '.$action.': '.$title;
            if (! empty($payload['company_name'])) {
                $title .= ' · '.$payload['company_name'];
            }
            if (in_array($type, ['started', 'completed'], true) && ! empty($payload['developer_name'])) {
                $title .= ' · '.$payload['developer_name'];
            }
        }


        $url = $this->recordLink($row->source, $row->kind, (int) $row->reference_id, $user);
        if ($row->kind === 'lead-followup' && ! $url) {
            $title = __('admin::notifications.restricted-followup');
        }

        return [
            'id' => $row->source.'-'.$row->id,
            'type' => $type,
            'title' => $title,
            'source' => $row->source,
            'created_at' => $row->created_at,
            'schedule_from' => $row->scheduled_at ?? $payload['scheduled_at'] ?? $payload['scheduled_start'] ?? $payload['deadline'] ?? null,
            'read_at' => $row->read_at,
            'edit_url' => $url,
        ];
    }

    public function allowedRoute(User $user, string $route): bool
    {
        $permission = acl()->getRoles()->get($route);

        return $permission && $user->hasPermission($permission);
    }

    // Never replay a stored URL; resolve current role and authorization at read time.
    public function recordLink(string $source, string $kind, int $id, User $user): ?string
    {
        if ($source === 'sales') {
            if ($kind === 'lead-followup') {
                $route = lead_route_name('view', lead_variant_for_user($user));
                if ($this->allowedRoute($user, $route) && ($lead = Lead::query()->find($id))
                    && $this->salesAccess->canViewLead($lead, $user)) {
                    return route($route, $id);
                }

                return null;
            }

            if ($this->allowedRoute($user, 'admin.activities.edit') && DB::table('activities')->where('id', $id)
                ->where('user_id', $user->id)->exists()) {
                return route('admin.activities.edit', $id);
            }

            return null;
        }

        if ($source === 'developer') {
            if ($this->allowedRoute($user, 'admin.developer.activities.show')
                && $this->developerAccess->visibleQuery($user)->whereKey($id)->exists()) {
                return route('admin.developer.activities.show', $id);
            }
            $id = (int) DeveloperJobActivity::query()->whereKey($id)->value('job_application_id');
        }

        if ($id && $this->allowedRoute($user, 'admin.job_applications.show')
            && $this->jobAccess->applyVisibility(JobApplication::query(), $user)->whereKey($id)->exists()) {
            return route('admin.job_applications.show', $id);
        }

        return null;
    }
}
