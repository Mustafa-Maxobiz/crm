<?php

namespace Webkul\Lead\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\Lead\Models\JobApplication;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\User\Services\ActiveRoleService;

class DeveloperJobActivityService
{
    public function __construct(
        protected ActiveRoleService $activeRoleService,
        protected JobApplicationAccessService $applicationAccess,
    ) {}

    public function isDeveloper(?User $user = null): bool
    {
        $user ??= auth()->guard('user')->user();
        $role = $user ? $this->activeRoleService->getActiveRole($user) : null;

        return $role && mb_strtolower(trim((string) $role->name)) === 'developer' && $user->hasPermission('developer_activities');
    }

    public function canManageApplications(?User $user = null): bool
    {
        $user ??= auth()->guard('user')->user();
        $role = $user ? $this->activeRoleService->getActiveRole($user) : null;

        return $user && ! $this->isDeveloper($user)
            && ($this->applicationAccess->isAdministrator($user)
                || ($role && $this->isLgeJobsRole((string) $role->name) && $user->hasPermission('job_applications.edit')));
    }

    public function developerUsers(): Builder
    {
        $roleIds = Role::query()->whereRaw('LOWER(TRIM(name)) = ?', ['developer'])->pluck('id');

        return User::query()->where('status', 1)
            ->where(function (Builder $query) use ($roleIds) {
                $query->whereIn('users.role_id', $roleIds);
                if ($roleIds->isNotEmpty()) {
                    $query->orWhereExists(function ($pivot) use ($roleIds) {
                        $pivot->selectRaw('1')->from('user_roles')->whereColumn('user_roles.user_id', 'users.id')->whereIn('user_roles.role_id', $roleIds);
                    });
                }
            });
    }

    public function visibleQuery(?User $user = null): Builder
    {
        $user ??= auth()->guard('user')->user();
        $query = DeveloperJobActivity::query()->whereHas('application', fn ($query) => $query->active())->with(['application', 'developer', 'creator']);

        if ($this->isDeveloper($user)) {
            return $query->where('assigned_developer_id', $user->id);
        }

        if (! $this->canManageApplications($user)) {
            return $query->whereRaw('1 = 0');
        }

        if ($this->applicationAccess->isAdministrator($user)) {
            return $query;
        }

        $applications = JobApplication::query()->select('id');
        $this->applicationAccess->applyVisibility($applications, $user);

        return $query->whereIn('job_application_id', $applications);
    }

    /** Current-assignment scoped activities for the authenticated Developer. */
    public function assignedActivitiesQuery(User $user): Builder
    {
        abort_unless($this->isDeveloper($user), 403);

        return DeveloperJobActivity::query()->whereHas('application', fn ($query) => $query->active())->with(['application', 'developer', 'completer'])
            ->where('assigned_developer_id', $user->id);
    }

    /** A Developer may see an application's full history while any current assignment remains. */
    public function developerCanViewApplication(JobApplication $application, User $user): bool
    {
        return ! $application->archived_at && $this->isDeveloper($user) && DeveloperJobActivity::query()
            ->where('job_application_id', $application->id)
            ->where('assigned_developer_id', $user->id)
            ->exists();
    }

    public function start(DeveloperJobActivity $activity, User $actor): DeveloperJobActivity
    {
        return DB::transaction(function () use ($activity, $actor) {
            JobApplication::query()->active()->lockForUpdate()->findOrFail($activity->job_application_id);
            $activity = DeveloperJobActivity::query()->lockForUpdate()->findOrFail($activity->id);
            abort_unless($this->isDeveloper($actor) && (int) $activity->assigned_developer_id === (int) $actor->id, 404);
            abort_if(in_array($activity->status, ['completed', 'cancelled'], true), 409, 'Completed or cancelled activities cannot be started.');

            if ($activity->status === 'scheduled') {
                $activity->status = 'in_progress';
                $activity->save();
                $this->event($activity, $actor, 'started', ['status' => 'in_progress']);
                $this->notifyResponsibleLge($activity, $actor, 'started');
            }

            return $activity->fresh(['application', 'developer', 'events']);
        });
    }

    public function markNotificationRead(int $notificationId, User $actor): void
    {
        abort_unless($this->isDeveloper($actor), 403);
        if (DB::table('developer_job_activity_notifications')->where('id', $notificationId)
            ->where('recipient_user_id', $actor->id)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()])) {
            app(\App\Services\CrmRealtime::class)->inbox([(int) $actor->id]);
        }
    }

    public function markAllNotificationsRead(User $actor): void
    {
        abort_unless($this->isDeveloper($actor), 403);
        if (DB::table('developer_job_activity_notifications')->where('recipient_user_id', $actor->id)
            ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()])) {
            app(\App\Services\CrmRealtime::class)->inbox([(int) $actor->id]);
        }
    }

    public function create(JobApplication $application, array $data, User $actor): DeveloperJobActivity
    {
        return DB::transaction(function () use ($application, $data, $actor) {
            $application = JobApplication::query()->active()->lockForUpdate()->findOrFail($application->id);
            $this->assertManageApplication($application, $actor);
            $this->assertDeveloper($data['assigned_developer_id']);
            $activity = DeveloperJobActivity::query()->create($data + [
                'job_application_id' => $application->id,
                'created_by' => $actor->id,
                'status' => 'scheduled',
            ]);
            $this->event($activity, $actor, 'created', [
                'type' => $activity->type,
                'title' => $activity->title,
                'assigned_developer_id' => $activity->assigned_developer_id,
                'scheduled_start' => $activity->scheduled_start?->toIso8601String(),
                'scheduled_end' => $activity->scheduled_end?->toIso8601String(),
                'deadline' => $activity->deadline?->toIso8601String(),
            ]);
            $this->event($activity, $actor, 'assigned', ['assigned_developer_id' => $activity->assigned_developer_id]);
            $this->notify($activity, (int) $activity->assigned_developer_id, 'assignment-'.$activity->assignment_version, 'assigned', $this->summary($activity));

            return $activity->fresh(['application', 'developer', 'events']);
        });
    }

    public function update(DeveloperJobActivity $activity, array $data, User $actor): DeveloperJobActivity
    {
        return DB::transaction(function () use ($activity, $data, $actor) {
            JobApplication::query()->active()->lockForUpdate()->findOrFail($activity->job_application_id);
            $activity = DeveloperJobActivity::query()->lockForUpdate()->findOrFail($activity->id);
            $this->assertManageApplication($activity->application, $actor);
            abort_unless(in_array($activity->status, ['scheduled', 'in_progress'], true), 409, 'Completed or cancelled activities cannot be edited.');
            $oldDeveloper = (int) $activity->assigned_developer_id;
            $oldSchedule = [$activity->scheduled_start?->toDateTimeString(), $activity->scheduled_end?->toDateTimeString(), $activity->deadline?->toDateTimeString()];
            if (isset($data['assigned_developer_id'])) {
                $this->assertDeveloper((int) $data['assigned_developer_id']);
                if ((int) $data['assigned_developer_id'] !== $oldDeveloper) {
                    $activity->assignment_version++;
                }
            }
            $activity->fill($data);
            // Compare persisted datetime values, not raw request formatting.
            $newSchedule = [$activity->scheduled_start?->toDateTimeString(), $activity->scheduled_end?->toDateTimeString(), $activity->deadline?->toDateTimeString()];
            $scheduleChanged = $newSchedule !== $oldSchedule;
            if ($scheduleChanged) {
                $activity->schedule_version++;
            }
            $changedFields = array_keys($activity->getDirty());
            if (empty($changedFields)) {
                return $activity->fresh(['application', 'developer', 'events']);
            }
            $activity->save();

            if ($scheduleChanged) {
                DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)
                    ->where('recipient_user_id', $oldDeveloper)->where('event_key', 'like', 'reminder-%')
                    ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
            }

            if ($oldDeveloper !== (int) $activity->assigned_developer_id) {
                DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)->where('recipient_user_id', $oldDeveloper)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
                $this->event($activity, $actor, 'reassigned', ['from' => $oldDeveloper, 'to' => (int) $activity->assigned_developer_id]);
                $this->notify($activity, $oldDeveloper, 'reassigned-away-'.$activity->assignment_version, 'reassigned_away', $this->summary($activity));
                $this->notify($activity, (int) $activity->assigned_developer_id, 'assignment-'.$activity->assignment_version, 'assigned', $this->summary($activity));
            } elseif ($newSchedule !== $oldSchedule) {
                $this->event($activity, $actor, 'rescheduled', ['from' => $oldSchedule, 'to' => $newSchedule]);
                $this->notify($activity, (int) $activity->assigned_developer_id, 'rescheduled-'.$activity->schedule_version, 'rescheduled', $this->summary($activity));
            } else {
                $event = $this->event($activity, $actor, 'updated', ['fields' => $changedFields]);
                $this->notify($activity, (int) $activity->assigned_developer_id, 'updated-'.$event->id, 'updated', $this->summary($activity) + ['changed_fields' => $changedFields]);
            }

            return $activity->fresh(['application', 'developer', 'events']);
        });
    }

    public function cancel(DeveloperJobActivity $activity, User $actor): DeveloperJobActivity
    {
        return DB::transaction(function () use ($activity, $actor) {
            JobApplication::query()->active()->lockForUpdate()->findOrFail($activity->job_application_id);
            $activity = DeveloperJobActivity::query()->lockForUpdate()->findOrFail($activity->id);
            $this->assertManageApplication($activity->application, $actor);
            abort_if($activity->status === 'completed', 409, 'Completed activities cannot be cancelled.');
            if ($activity->status !== 'cancelled') {
                $activity->status = 'cancelled';
                $activity->save();
                DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)
                    ->where('event_key', 'like', 'reminder-%')->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
                $this->event($activity, $actor, 'cancelled');
                $this->notify($activity, (int) $activity->assigned_developer_id, 'cancelled-'.$activity->assignment_version.'-'.$activity->schedule_version, 'cancelled', $this->summary($activity));
            }

            return $activity;
        });
    }

    public function complete(DeveloperJobActivity $activity, array $data, User $actor): DeveloperJobActivity
    {
        return DB::transaction(function () use ($activity, $data, $actor) {
            JobApplication::query()->active()->lockForUpdate()->findOrFail($activity->job_application_id);
            $activity = DeveloperJobActivity::query()->lockForUpdate()->findOrFail($activity->id);
            abort_unless($this->isDeveloper($actor) && (int) $activity->assigned_developer_id === (int) $actor->id, 404);
            if ($activity->status === 'cancelled') {
                abort(409, 'Cancelled activities cannot be completed.');
            }
            if ($activity->status !== 'completed') {
                $activity->fill($data + ['status' => 'completed', 'completed_at' => now(), 'completed_by' => $actor->id]);
                $activity->save();
                $this->event($activity, $actor, 'completed', ['notes' => $activity->notes, 'review' => $activity->review, 'outcome' => $activity->outcome]);
                $this->notifyResponsibleLge($activity, $actor, 'completed');
            }

            return $activity->fresh(['application', 'developer', 'events']);
        });
    }

    /** Send lifecycle updates to the current responsible LGE Jobs user. */
    protected function notifyResponsibleLge(DeveloperJobActivity $activity, User $actor, string $type): void
    {
        $recipientId = $this->currentResponsibleLgeId($activity->application()->first());
        if ($recipientId === null) {
            Log::warning('Developer activity '.$type.' without a resolvable authorized LGE recipient.', [
                'developer_job_activity_id' => $activity->id,
                'job_application_id' => $activity->job_application_id,
            ]);

            return;
        }

        $payload = array_merge($this->summary($activity), [
            'developer_name' => $actor->name,
            'url' => route('admin.job_applications.show', $activity->job_application_id),
        ]);
        if ($type === 'completed') {
            $payload += ['notes' => $activity->notes, 'review' => $activity->review, 'outcome' => $activity->outcome];
        }

        $this->notify($activity, $recipientId, $type, $type, $payload);
    }

    /** Resolve the current assigned LGE only when the application still belongs to that user. */
    protected function currentResponsibleLgeId(?JobApplication $application): ?int
    {
        if (! $application) {
            return null;
        }

        // Unassigned legacy applications remain owned by their creator. Once an
        // assignment exists, never fall back to that historical creator.
        $responsibleId = $application->assigned_user_id ?: $application->creator_id;
        if (! $responsibleId) {
            return null;
        }

        $user = User::query()->whereKey($responsibleId)->where('status', 1)->first();
        if (! $user) {
            return null;
        }

        // The recipient is already the current assignee (or unassigned creator).
        // Evaluate their assigned Jobs role, never the completing actor's session.
        $canReceive = $this->activeRoleService->assignedRoles($user)->contains(
            fn ($role) => $this->isLgeJobsRole((string) $role->name)
                && ($role->permission_type === 'all' || in_array('job_applications.view', $role->permissions ?? [], true))
        );

        return $canReceive ? (int) $user->id : null;
    }

    /** Notifications for a developer, with stale queued reminders removed at read time. */
    public function notificationsForDeveloper(int $userId, int $limit = 20, ?int $beforeId = null)
    {
        $query = DB::table('developer_job_activity_notifications')->where('recipient_user_id', $userId);
        if ($beforeId) {
            $query->where('id', '<', $beforeId);
        }
        $notifications = $query->orderByDesc('id')->limit($limit)->get();
        $reminders = $notifications->filter(fn ($row) => str_starts_with((string) $row->event_key, 'reminder-'));
        if ($reminders->isEmpty()) {
            return $notifications;
        }

        $activities = DeveloperJobActivity::query()->whereIn('id', $reminders->pluck('developer_job_activity_id')->unique())
            ->get()->keyBy('id');
        return $notifications->filter(function ($row) use ($activities, $userId) {
            if (! str_starts_with((string) $row->event_key, 'reminder-')) {
                return true;
            }

            $activity = $activities->get($row->developer_job_activity_id);
            $payload = json_decode((string) $row->payload, true) ?: [];
            if (! $activity || (int) $activity->assigned_developer_id !== $userId
                || ! in_array($activity->status, ['scheduled', 'in_progress'], true)
                || (int) ($payload['schedule_version'] ?? -1) !== (int) $activity->schedule_version
                || (int) ($payload['assignment_version'] ?? -1) !== (int) $activity->assignment_version) {
                return false;
            }

            $column = $payload['reminder_column'] ?? null;
            $due = $column && in_array($column, ['scheduled_start', 'deadline'], true) ? $activity->{$column} : null;
            if (! $due || empty($payload['window_from']) || empty($payload['window_to'])) {
                return false;
            }

            return $due->betweenIncluded($payload['window_from'], $payload['window_to']);
        });
    }

    protected function assertManageApplication(JobApplication $application, User $actor): void
    {
        abort_unless($this->canManageApplications($actor), 403);
        abort_unless(JobApplication::query()->active()->whereKey($application->id)->where(function ($query) use ($actor) {
            $this->applicationAccess->applyVisibility($query, $actor);
        })->exists(), 404);
    }

    protected function isLgeJobsRole(string $name): bool
    {
        $name = mb_strtolower(trim(str_replace(['–', '—'], '-', $name)));

        return preg_match('/^lge\s*-\s*jobs$/u', $name) === 1;
    }

    protected function assertDeveloper(int $userId): void
    {
        if (! $this->developerUsers()->whereKey($userId)->exists()) {
            throw ValidationException::withMessages(['assigned_developer_id' => 'Select an active user assigned the Developer role.']);
        }
    }

    protected function event(DeveloperJobActivity $activity, User $actor, string $type, array $payload = []): \Webkul\Lead\Models\DeveloperJobActivityEvent
    {
        return $activity->events()->create(['actor_user_id' => $actor->id, 'event_type' => $type, 'payload' => $payload]);
    }

    protected function notify(DeveloperJobActivity $activity, int $recipientId, string $eventKey, string $type, array $payload): void
    {
        $inserted = DB::table('developer_job_activity_notifications')->insertOrIgnore([
            'developer_job_activity_id' => $activity->id,
            'recipient_user_id' => $recipientId,
            'event_key' => $eventKey,
            'payload' => json_encode(['type' => $type] + $payload),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($inserted) app(\App\Services\CrmRealtime::class)->inbox([$recipientId]);
    }

    protected function summary(DeveloperJobActivity $activity): array
    {
        return [
            'activity_id' => $activity->id,
            'activity_type' => $activity->type,
            'title' => $activity->title,
            'company_name' => $activity->application?->company_name,
            'position' => $activity->application?->position,
            'url' => route('admin.developer.activities.show', $activity->id),
            'scheduled_start' => $activity->scheduled_start?->toIso8601String(),
            'deadline' => $activity->deadline?->toIso8601String(),
            'instructions' => mb_substr((string) $activity->instructions, 0, 240),
        ];
    }
}
