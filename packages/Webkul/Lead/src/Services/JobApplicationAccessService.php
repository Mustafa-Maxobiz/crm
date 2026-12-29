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
