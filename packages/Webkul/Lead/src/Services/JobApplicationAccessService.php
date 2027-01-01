<?php

namespace Webkul\Lead\Services;

use Illuminate\Database\Eloquent\Builder;
use Webkul\User\Contracts\User as UserContract;
use Webkul\User\Models\Role;
use Webkul\User\Services\ActiveRoleService;

class JobApplicationAccessService
{
    protected array $visibleUserIdsCache = [];

    public function __construct(
        protected ActiveRoleService $activeRoleService,
        protected SourceAccessService $sourceAccessService,
    ) {}

    /**
     * Apply the complete Job Applications visibility policy at SQL level.
     */
    public function applyVisibility(Builder $query, ?UserContract $user = null): Builder
    {
        $user ??= auth()->guard('user')->user();
        $role = $user ? $this->activeRoleService->getActiveRole($user) : null;

        if (! $user || ! $role || ! $user->hasPermission('job_applications.view')) {
            return $query->whereRaw('1 = 0');
        }

        if ($role->permission_type === 'all') {
            return $query;
        }

        $visibleUserIds = $this->visibleUserIds($user, $role);

        return $query->where(function (Builder $scope) use ($visibleUserIds) {
            $scope->whereIn('creator_id', $visibleUserIds)
                ->orWhereIn('assigned_user_id', $visibleUserIds);
        });
    }

    /**
     * Return user IDs whose application records are visible under the active role.
     * Team visibility is deliberately limited to the LGE – Jobs role.
     *
     * @return array<int>
     */
    public function visibleUserIds(?UserContract $user = null): array
    {
        $user ??= auth()->guard('user')->user();
        $role = $user ? $this->activeRoleService->getActiveRole($user) : null;

        if (! $user || ! $role || ! $user->hasPermission('job_applications.view')) {
            return [];
        }

        if ($role->permission_type === 'all') {
            return [];
        }

        $cacheKey = (int) $user->id.':'.(int) $role->id;

        if (isset($this->visibleUserIdsCache[$cacheKey])) {
            return $this->visibleUserIdsCache[$cacheKey];
        }

        if ($this->isLgeJobsRole($role) && $this->sourceAccessService->isTeamLeadForActiveRole($user)) {
            return $this->visibleUserIdsCache[$cacheKey] = $this->sourceAccessService->getActiveRoleTeamUserIds($user);
        }

        return $this->visibleUserIdsCache[$cacheKey] = [(int) $user->id];
    }

    public function isAdministrator(?UserContract $user = null): bool
    {
        $user ??= auth()->guard('user')->user();
        $role = $user ? $this->activeRoleService->getActiveRole($user) : null;

        return $role?->permission_type === 'all';
    }

    public function isLgeJobsTeamLead(?UserContract $user = null): bool
    {
        $user ??= auth()->guard('user')->user();
        $role = $user ? $this->activeRoleService->getActiveRole($user) : null;

        return (bool) ($user && $role && $this->isLgeJobsRole($role) && $this->sourceAccessService->isTeamLeadForActiveRole($user));
    }

    /**
     * Team performance is a supervisory view, not a new source of record access.
     * An all-access administrator can review the same LGE Jobs membership.
     */
    public function canViewTeamPerformance(?UserContract $user = null): bool
    {
        $user ??= auth()->guard('user')->user();

        return (bool) ($user && $user->status && $user->hasPermission('job_applications.view')
            && $user->hasPermission('job_applications_dashboard')
            && ($this->isAdministrator($user) || $this->isLgeJobsTeamLead($user)));
    }

    public function teamPerformanceMemberIds(?UserContract $user = null): array
    {
        $user ??= auth()->guard('user')->user();
        if (! $this->canViewTeamPerformance($user)) {
            return [];
        }
        if (! $this->isAdministrator($user)) {
            return $this->visibleUserIds($user);
        }

        $roleIds = Role::query()->get(['id', 'name'])
            ->filter(fn (Role $role) => $this->isLgeJobsRole($role))->pluck('id');
        return \Webkul\User\Models\User::query()
            ->where(function (Builder $query) use ($roleIds) {
                $query->whereIn('role_id', $roleIds)
                    ->orWhereIn('id', \Illuminate\Support\Facades\DB::table('user_roles')->whereIn('role_id', $roleIds)->select('user_id'));
            })->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public const RESPONSIBLE_USER_SQL = 'COALESCE(job_applications.assigned_user_id, job_applications.creator_id)';

    public function applyTeamWorkloadFilter(Builder $query, ?UserContract $user = null): Builder
    {
        $user ??= auth()->guard('user')->user();
        if (! request()->filled('team_scope') && ! request()->filled('team_member_id')) {
            return $query;
        }

        abort_unless($this->canViewTeamPerformance($user), 403);
        $filters = request()->validate([
            'team_scope' => ['nullable', 'in:all,mine,team'],
            'team_member_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $members = $this->teamPerformanceMemberIds($user);
        $scope = $filters['team_scope'] ?? 'all';
        if ($scope === 'mine') {
            $query->whereRaw(self::RESPONSIBLE_USER_SQL.' = ?', [(int) $user->id]);
        } elseif ($scope === 'team') {
            $query->whereIn(\Illuminate\Support\Facades\DB::raw(self::RESPONSIBLE_USER_SQL), array_diff($members, [(int) $user->id]));
        }
        if (filled($filters['team_member_id'] ?? null)) {
            $member = (int) $filters['team_member_id'];
            abort_unless(in_array($member, $members, true), 404);
            $query->whereRaw(self::RESPONSIBLE_USER_SQL.' = ?', [$member]);
        }

        return $query;
    }

    public function canManageJobSources(?UserContract $user = null): bool
    {
        return $this->canUseJobSourceAction('index', $user);
    }

    public function canUseJobSourceAction(string $action, ?UserContract $user = null): bool
    {
        $user ??= auth()->guard('user')->user();
        if (! $user || ! $user->status) {
            return false;
        }

        $permission = match ($action) {
            'index' => 'settings.lead.job_sources',
            'store' => 'settings.lead.job_sources.create',
            'edit', 'update' => 'settings.lead.job_sources.edit',
            'delete' => 'settings.lead.job_sources.delete',
            'toggle_visibility' => 'settings.lead.job_sources.approve',
            default => null,
        };

        return $permission !== null && ($this->isAdministrator($user)
            || (in_array($action, ['index', 'toggle_visibility'], true) && $this->isLgeJobsTeamLead($user))
            || $user->hasPermission($permission));
    }

    /**
     * Check whether the active role may assign an application to this user.
     * Assignment scope follows the same self/team boundary as record visibility;
     * an active all-access role retains the existing unrestricted behavior.
     */
    public function canAssignTo(int $targetUserId, ?UserContract $user = null): bool
    {
        $user ??= auth()->guard('user')->user();
        $role = $user ? $this->activeRoleService->getActiveRole($user) : null;

        if (! $user || ! $role) {
            return false;
        }

        if ($role->permission_type === 'all') {
            return true;
        }

        return in_array($targetUserId, $this->visibleUserIds($user), true);
    }

    protected function isLgeJobsRole(Role $role): bool
    {
        $name = mb_strtolower(trim(str_replace(['–', '—'], '-', (string) $role->name)));

        return preg_match('/^lge\s*-\s*jobs$/u', $name) === 1;
    }
}
