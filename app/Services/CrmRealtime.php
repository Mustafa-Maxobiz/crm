<?php

namespace App\Services;

use App\Events\CrmWorkspaceChanged;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Authorize delivery by recipient, not by the session performing a mutation.
 * The socket carries only an invalidation; existing HTTP policies decide which
 * records the recipient can actually retrieve under their current active role.
 */
final class CrmRealtime
{
    private bool $deliveryFailed = false;

    public function enabled(): bool
    {
        return ! $this->deliveryFailed && config('crm-realtime.enabled') && config('broadcasting.default') === 'reverb';
    }

    public function inbox(array $ids): void
    {
        $this->publish($ids, false, 'inbox');
    }

    public function workspace(array $ids): void
    {
        $this->publish($ids, true, 'workspace');
    }

    public function lead(int $id, array $extra = []): void
    {
        if (! $this->enabled()) return;

        $this->safely(function () use ($id, $extra) {
            $record = DB::table('leads')->where('id', $id)->first(['user_id', 'lead_owner_id']);
            $previous = DB::table('lead_forwards')->where('lead_id', $id)->pluck('from_user_id')->all();
            $this->workspace(array_merge($extra, [$record?->user_id, $record?->lead_owner_id], $previous));
        });
    }

    public function job(int $id, array $extra = []): void
    {
        if (! $this->enabled()) return;

        $this->safely(function () use ($id, $extra) {
            $record = DB::table('job_applications')->where('id', $id)->first(['creator_id', 'assigned_user_id']);
            $developers = DB::table('developer_job_activities')->where('job_application_id', $id)->distinct()->pluck('assigned_developer_id')->all();
            $this->workspace(array_merge($extra, [$record?->creator_id, $record?->assigned_user_id], $developers));
        });
    }

    public function activity(Model $activity, array $extra = []): void
    {
        if (! $this->enabled()) return;

        $this->safely(function () use ($activity, $extra) {
            $id = (int) $activity->getKey();
            $ids = array_merge($extra, [$activity->user_id, $activity->getRawOriginal('user_id')], DB::table('activity_participants')->where('activity_id', $id)->pluck('user_id')->all());
            // Capture both linked record audiences before a possible deletion.
            foreach (DB::table('lead_activities')->where('activity_id', $id)->pluck('lead_id') as $leadId) {
                $record = DB::table('leads')->where('id', $leadId)->first(['user_id', 'lead_owner_id']);
                $ids = array_merge($ids, [$record?->user_id, $record?->lead_owner_id], DB::table('lead_forwards')->where('lead_id', $leadId)->pluck('from_user_id')->all());
            }
            foreach (DB::table('job_application_activities')->where('activity_id', $id)->pluck('job_application_id') as $jobId) {
                $record = DB::table('job_applications')->where('id', $jobId)->first(['creator_id', 'assigned_user_id']);
                $ids = array_merge($ids, [$record?->creator_id, $record?->assigned_user_id]);
            }
            $this->workspace($ids);
        });
    }

    /**
     * Exact direct recipients for notifications; record participants, same-role
     * team leads, and all-access administrators for workspace refreshes.
     */
    public function recipientIds(array $ids, bool $includeSupervisors): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($id) => $id > 0)));
        if (! $includeSupervisors && ! $ids) return [];

        $query = DB::table('users as u')->where('u.status', 1)->where(function ($scope) use ($ids, $includeSupervisors) {
            $scope->whereIn('u.id', $ids);
            if (! $includeSupervisors) return;

            $scope->orWhereExists(function ($role) {
                $role->selectRaw('1')->from('user_roles as ur')->join('roles as r', 'r.id', '=', 'ur.role_id')
                    ->whereColumn('ur.user_id', 'u.id')->where('r.permission_type', 'all');
            })->orWhere(function ($legacy) {
                $legacy->whereNotExists(fn ($q) => $q->selectRaw('1')->from('user_roles as ur')->whereColumn('ur.user_id', 'u.id'))
                    ->whereExists(fn ($q) => $q->selectRaw('1')->from('roles as r')->whereColumn('r.id', 'u.role_id')->where('r.permission_type', 'all'));
            });
            if ($ids) {
                $scope->orWhereExists(function ($tl) use ($ids) {
                    $tl->selectRaw('1')->from('user_roles as tl')->whereColumn('tl.user_id', 'u.id')->where('tl.is_tl', 1)
                        ->where(function ($membership) use ($ids) {
                            $membership->whereExists(fn ($q) => $q->selectRaw('1')->from('user_roles as m')->whereColumn('m.role_id', 'tl.role_id')->whereIn('m.user_id', $ids))
                                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('users as m')->whereColumn('m.role_id', 'tl.role_id')->whereIn('m.id', $ids));
                        });
                });
            }
        });

        return $query->orderBy('u.id')->pluck('u.id')->map(static fn ($id) => (int) $id)->all();
    }

    private function publish(array $ids, bool $includeSupervisors, string $scope): void
    {
        if (! $this->enabled()) return;

        $this->safely(function () use ($ids, $includeSupervisors, $scope) {
            $send = fn () => $this->safely(function () use ($ids, $includeSupervisors, $scope) {
                if ($this->deliveryFailed) return;
                // Limit each Pusher-compatible request to 100 channels.
                foreach (array_chunk($this->recipientIds($ids, $includeSupervisors), 100) as $chunk) {
                    event(new CrmWorkspaceChanged($chunk, $scope));
                }
            });
            if (DB::transactionLevel() > 0) {
                DB::afterCommit($send);
            } else {
                $send();
            }
        });
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            // A failed websocket must never undo a committed CRM change.
            $this->deliveryFailed = true;
            Log::warning('CRM real-time delivery unavailable.', ['exception' => $exception::class]);
        }
    }
}
