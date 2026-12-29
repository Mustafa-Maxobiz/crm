<?php

namespace Webkul\Lead\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Contracts\Lead as LeadContract;
use Webkul\User\Contracts\User as UserContract;
use Webkul\User\Services\ActiveRoleService;

class SourceAccessService
{
    protected array $effectiveSourceIdsCache = [];

    protected array $effectiveRootSourceIdsCache = [];

    protected array $effectiveOrganizationIdsCache = [];

    protected array $expandedSourceIdsCache = [];

    protected ?array $newStageIdsCache = null;

    protected array $accessibleStageIdsCache = [];

    protected array $sharedStageIdsCache = [];

    protected array $handedOffStageIdsCache = [];

    protected array $teamUserIdsCache = [];

    protected array $isTeamLeadCache = [];

    /**
     * Source IDs assigned directly to the user/role. Null means all sources.
     *
     * @return array<int>|null
     */
    public function getEffectiveSourceIds(?UserContract $user = null): ?array
    {
        $user = $this->resolveUser($user);
        $cacheKey = $this->userCacheKey($user);

        if (array_key_exists($cacheKey, $this->effectiveSourceIdsCache)) {
            return $this->effectiveSourceIdsCache[$cacheKey];
        }

        if ($this->isAdmin($user)) {
            return $this->effectiveSourceIdsCache[$cacheKey] = null;
        }

        if (! $user) {
            return $this->effectiveSourceIdsCache[$cacheKey] = [];
        }

        $user->loadMissing(['sources']);

        $activeRole = $this->activeRole($user);
        $this->ensureRelationLoaded($activeRole, 'sources');

        $userSourceIds = $user->sources->pluck('id')->map(fn ($id) => (int) $id)->all();
        $roleSourceIds = $activeRole?->sources->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [];

        if (! empty($userSourceIds)) {
            if (! empty($roleSourceIds)) {
                return $this->effectiveSourceIdsCache[$cacheKey] = array_values(array_intersect($userSourceIds, $roleSourceIds));
            }

            return $this->effectiveSourceIdsCache[$cacheKey] = array_values(array_unique($userSourceIds));
        }

        if (! empty($roleSourceIds)) {
            return $this->effectiveSourceIdsCache[$cacheKey] = $roleSourceIds;
        }

        return $this->effectiveSourceIdsCache[$cacheKey] = null;
    }

    /**
     * Root source IDs that should be visible in forms. If a user is assigned a
     * sub-source directly, its parent source must still be visible so the
     * sub-source dropdown can be reached.
     *
     * @return array<int>|null
     */
    public function getEffectiveRootSourceIds(?UserContract $user = null): ?array
    {
        $user = $this->resolveUser($user);
        $cacheKey = $this->userCacheKey($user);

        if (array_key_exists($cacheKey, $this->effectiveRootSourceIdsCache)) {
            return $this->effectiveRootSourceIdsCache[$cacheKey];
        }

        $sourceIds = $this->getEffectiveSourceIds($user);

        if ($sourceIds === null) {
            return $this->effectiveRootSourceIdsCache[$cacheKey] = null;
        }

        if (empty($sourceIds)) {
            return $this->effectiveRootSourceIdsCache[$cacheKey] = [];
        }

        $childIds = DB::table('lead_source_parents')
            ->whereIn('source_id', $sourceIds)
            ->pluck('source_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $legacyChildIds = DB::table('lead_sources')
            ->whereIn('id', $sourceIds)
            ->whereNotNull('parent_id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $parentIds = DB::table('lead_source_parents')
            ->whereIn('source_id', $sourceIds)
            ->pluck('parent_source_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $legacyParentIds = DB::table('lead_sources')
            ->whereIn('id', $sourceIds)
            ->whereNotNull('parent_id')
            ->pluck('parent_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $rootIds = array_diff($sourceIds, array_merge($childIds, $legacyChildIds));

        return $this->effectiveRootSourceIdsCache[$cacheKey] = array_values(array_unique(array_merge($rootIds, $parentIds, $legacyParentIds)));
    }

    /**
     * Organization IDs the user may use. Null means all companies.
     *
     * @return array<int>|null
     */
    public function getEffectiveOrganizationIds(?UserContract $user = null): ?array
    {
        $user = $this->resolveUser($user);
        $cacheKey = $this->userCacheKey($user);

        if (array_key_exists($cacheKey, $this->effectiveOrganizationIdsCache)) {
            return $this->effectiveOrganizationIdsCache[$cacheKey];
        }

        if ($this->isAdmin($user)) {
            return $this->effectiveOrganizationIdsCache[$cacheKey] = null;
        }

        if (! $user) {
            return $this->effectiveOrganizationIdsCache[$cacheKey] = [];
        }

        $user->loadMissing(['organizations']);

        $activeRole = $this->activeRole($user);
        $this->ensureRelationLoaded($activeRole, 'organizations');

        $userOrganizationIds = $user->organizations->pluck('id')->all();
        $roleOrganizationIds = $activeRole?->organizations->pluck('id')->all() ?? [];

        if (! empty($userOrganizationIds)) {
            if (! empty($roleOrganizationIds)) {
                return $this->effectiveOrganizationIdsCache[$cacheKey] = array_values(array_intersect($userOrganizationIds, $roleOrganizationIds));
            }

            return $this->effectiveOrganizationIdsCache[$cacheKey] = array_values(array_unique($userOrganizationIds));
        }

        if (! empty($roleOrganizationIds)) {
            return $this->effectiveOrganizationIdsCache[$cacheKey] = $roleOrganizationIds;
        }

        return $this->effectiveOrganizationIdsCache[$cacheKey] = null;
    }

    /**
     * Root + sub-source IDs for filtering leads and validating assignments.
     *
     * @return array<int>|null
     */
    public function getExpandedSourceIds(?UserContract $user = null): ?array
    {
        $user = $this->resolveUser($user);
        $cacheKey = $this->userCacheKey($user);

        if (array_key_exists($cacheKey, $this->expandedSourceIdsCache)) {
            return $this->expandedSourceIdsCache[$cacheKey];
        }

        $sourceIds = $this->getEffectiveSourceIds($user);

        if ($sourceIds === null) {
            return $this->expandedSourceIdsCache[$cacheKey] = null;
        }

        if (empty($sourceIds)) {
            return $this->expandedSourceIdsCache[$cacheKey] = [];
        }

        $childIds = DB::table('lead_source_parents')
            ->whereIn('parent_source_id', $sourceIds)
            ->pluck('source_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $legacyChildIds = DB::table('lead_sources')
            ->whereIn('parent_id', $sourceIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->expandedSourceIdsCache[$cacheKey] = array_values(array_unique(array_merge($sourceIds, $childIds, $legacyChildIds)));
    }

    public function isAdmin(?UserContract $user = null): bool
    {
        $user = $this->resolveUser($user);
        $role = $this->activeRole($user);

        return $role && $role->permission_type === 'all';
    }

    public function isSdrUser(?UserContract $user = null): bool
    {
        $user = $this->resolveUser($user);

        return strtolower(trim((string) $this->activeRole($user)?->name)) === 'sdr';
    }

    public function isBdeUser(?UserContract $user = null): bool
    {
        $user = $this->resolveUser($user);
        $roleName = strtolower(trim((string) $this->activeRole($user)?->name));

        return in_array($roleName, [
            'bd',
            'bde',
            'bd executive',
            'bd exective',
            'bde executive',
            'bde exective',
            'business development executive',
            'bde demo',
        ], true);
    }

    public function isBdeDemoUser(?UserContract $user = null): bool
    {
        $user = $this->resolveUser($user);

        return strtolower(trim((string) $this->activeRole($user)?->name)) === 'bde demo';
    }

    public function isLgeUser(?UserContract $user = null): bool
    {
        $user = $this->resolveUser($user);

        return strtolower(trim((string) $this->activeRole($user)?->name)) === 'lge';
    }

    public function isDeDataScraperUser(?UserContract $user = null): bool
    {
        $user = $this->resolveUser($user);
        $roleName = strtolower(trim((string) $this->activeRole($user)?->name));

        return in_array($roleName, [
            'de data scraper',
            'data scraper',
            'de_data_scraper',
            'de-data-scraper',
        ], true);
    }

    public function isLeadCloserUser(?UserContract $user = null): bool
    {
        $user = $this->resolveUser($user);

        return $this->isLeadCloserRoleName($this->activeRole($user)?->name);
    }

    public function isLeadCloserRoleName(?string $roleName): bool
    {
        return in_array(strtolower(trim((string) $roleName)), [
            'lead',
            'lead clouser',
            'lead closer',
            'lead closure',
        ], true);
    }

    /**
     * Calling dashboard role names.
     */
    public function isSdrStyleRoleName(?string $roleName): bool
    {
        $roleName = strtolower(trim((string) $roleName));

        return in_array($roleName, ['sdr', 'lge', 'de data scraper', 'data scraper', 'de_data_scraper', 'de-data-scraper'], true)
            || $this->isLeadCloserRoleName($roleName);
    }

    /**
     * Pipeline stage IDs with code `new` (legacy shared SDR pool fallback).
     *
     * @return array<int>
     */
    public function getNewStageIds(): array
    {
        if ($this->newStageIdsCache !== null) {
            return $this->newStageIdsCache;
        }

        return $this->newStageIdsCache = DB::table('lead_pipeline_stages')
            ->where('code', 'new')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Stage IDs this role may use. Null means all stages (no pivot rows).
     *
     * @return array<int>|null
     */
    public function getAccessibleStageIds(?UserContract $user = null): ?array
    {
        $user = $this->resolveUser($user);
        $cacheKey = $this->userCacheKey($user);

        if (array_key_exists($cacheKey, $this->accessibleStageIdsCache)) {
            return $this->accessibleStageIdsCache[$cacheKey];
        }

        if ($this->isAdmin($user)) {
            return $this->accessibleStageIdsCache[$cacheKey] = null;
        }

        if (! $user) {
            return $this->accessibleStageIdsCache[$cacheKey] = [];
        }

        $stageIds = $this->activeRolePipelineStages($user)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (empty($stageIds)) {
            return $this->accessibleStageIdsCache[$cacheKey] = null;
        }

        return $this->accessibleStageIdsCache[$cacheKey] = $stageIds;
    }

    /**
     * Shared-pool stage IDs for the user/role.
     * Empty pivot shared flags fall back to New stages for SDR only.
     *
     * @return array<int>
     */
    public function getSharedStageIds(?UserContract $user = null): array
    {
        $user = $this->resolveUser($user);
        $cacheKey = $this->userCacheKey($user);

        if (array_key_exists($cacheKey, $this->sharedStageIdsCache)) {
            return $this->sharedStageIdsCache[$cacheKey];
        }

        if ($this->isAdmin($user) || ! $user) {
            return $this->sharedStageIdsCache[$cacheKey] = [];
        }

        $sharedIds = $this->activeRolePipelineStages($user)
            ->filter(fn ($stage) => (bool) ($stage->pivot->is_shared ?? false))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (! empty($sharedIds)) {
            return $this->sharedStageIdsCache[$cacheKey] = $sharedIds;
        }

        if ($this->isSdrUser($user)) {
            return $this->sharedStageIdsCache[$cacheKey] = $this->getNewStageIds();
        }

        return $this->sharedStageIdsCache[$cacheKey] = [];
    }

    public function canAccessStageId(?int $stageId, ?UserContract $user = null): bool
    {
        $accessible = $this->getAccessibleStageIds($user);

        if ($accessible === null) {
            return true;
        }

        if (! $stageId) {
            return false;
        }

        return in_array((int) $stageId, $accessible, true);
    }

    /** Check stage access across all assigned roles without consulting session active-role state. */
    public function ownerCanAccessStage(int $ownerId, int $stageId): bool
    {
        $user = \Webkul\User\Models\User::query()->find($ownerId);
        if (! $user || ! (bool) $user->status) {
            return false;
        }

        $roles = app(ActiveRoleService::class)->assignedRoles($user);

        return $this->assignedRolesCanAccessStage($roles, $stageId);
    }

    /** Check role stage access safely for both Support and Eloquent collections. */
    public function assignedRolesCanAccessStage(iterable $roles, int $stageId): bool
    {
        foreach ($roles as $role) {
            if (! $role) {
                continue;
            }

            if (method_exists($role, 'loadMissing')) {
                $role->loadMissing('pipelineStages');
            }

            if ($role->permission_type === 'all') {
                return true;
            }

            $stages = collect($role->pipelineStages ?? []);
            if ($stages->isEmpty() || $stages->contains(fn ($stage) => (int) $stage->id === $stageId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Filter a pipeline stage collection to stages the current user may use.
     *
     * @param  iterable<\Webkul\Lead\Contracts\Stage>  $stages
     * @return \Illuminate\Support\Collection
     */
    public function filterAccessibleStages(iterable $stages, ?UserContract $user = null)
    {
        $accessible = $this->getAccessibleStageIds($user);

        $collection = collect($stages);

        if ($accessible === null) {
            return $collection->values();
        }

        return $collection
            ->filter(fn ($stage) => in_array((int) $stage->id, $accessible, true))
            ->values();
    }

    /**
     * Pipeline stages to show in lead listings (table/kanban columns).
     * Includes editable role stages plus current stages of handed-off originated leads.
     *
     * @param  iterable<\Webkul\Lead\Contracts\Stage>  $stages
     * @return \Illuminate\Support\Collection
     */
    public function getVisibleStagesForLeadListing(iterable $stages, ?int $pipelineId = null, ?UserContract $user = null)
    {
        $collection = $this->filterAccessibleStages($stages, $user);

        if (! $this->isCallingRoleUser($user)) {
            return $collection;
        }

        $handedOffStageIds = $this->getHandedOffLeadStageIds($pipelineId, $user);

        if (empty($handedOffStageIds)) {
            return $collection;
        }

        $existingIds = $collection
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $missingIds = array_diff($handedOffStageIds, $existingIds);

        if (empty($missingIds)) {
            return $collection;
        }

        $extra = collect($stages)
            ->filter(fn ($stage) => in_array((int) $stage->id, $missingIds, true));

        return $collection
            ->concat($extra)
            ->sortBy('sort_order')
            ->values();
    }

    /**
     * Distinct current pipeline stage IDs for leads handed off away from the caller.
     *
     * @return array<int>
     */
    public function getHandedOffLeadStageIds(?int $pipelineId = null, ?UserContract $user = null): array
    {
        $user = $this->resolveUser($user);
        $cacheKey = $this->userCacheKey($user).':pipeline:'.($pipelineId ?? 'all');

        if (array_key_exists($cacheKey, $this->handedOffStageIdsCache)) {
            return $this->handedOffStageIdsCache[$cacheKey];
        }

        if (! $user || ! $this->isCallingRoleUser($user)) {
            return $this->handedOffStageIdsCache[$cacheKey] = [];
        }

        $userId = (int) $user->id;

        $query = DB::table('leads')
            ->whereNull('leads.deleted_at')
            ->where(function ($visibilityQuery) use ($userId) {
                $visibilityQuery
                    ->where(function ($handoffQuery) use ($userId) {
                        $handoffQuery
                            ->where('leads.lead_owner_id', $userId)
                            ->where('leads.user_id', '!=', $userId)
                            ->whereNotNull('leads.user_id');
                    })
                    ->orWhereExists(function ($forwardQuery) use ($userId) {
                        $forwardQuery
                            ->selectRaw('1')
                            ->from('lead_forwards')
                            ->whereColumn('lead_forwards.lead_id', 'leads.id')
                            ->where('lead_forwards.from_user_id', $userId);
                    });
            });

        if ($pipelineId) {
            $query->where('leads.lead_pipeline_id', $pipelineId);
        }

        return $this->handedOffStageIdsCache[$cacheKey] = $query
            ->distinct()
            ->pluck('leads.lead_pipeline_stage_id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();
    }

    public function leadIsInNewStage(LeadContract $lead): bool
    {
        if ($lead->relationLoaded('stage') && $lead->stage) {
            return $lead->stage->code === 'new';
        }

        if (! $lead->lead_pipeline_stage_id) {
            return false;
        }

        return in_array((int) $lead->lead_pipeline_stage_id, $this->getNewStageIds(), true);
    }

    public function leadIsInSharedStage(LeadContract $lead, ?UserContract $user = null): bool
    {
        if (! $lead->lead_pipeline_stage_id) {
            return false;
        }

        return in_array(
            (int) $lead->lead_pipeline_stage_id,
            $this->getSharedStageIds($user),
            true
        );
    }

    /**
     * Non-admin users only see leads that belong to them directly.
     * Admin users remain unrestricted.
     */
    public function canAccessLeadByOwner(LeadContract $lead, ?UserContract $user = null): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        $user = $this->resolveUser($user);

        if (! $user) {
            return false;
        }

        $leadAttributes = $lead->getAttributes();
        $visibleUserIds = $this->getActiveRoleTeamUserIds($user);

        return in_array((int) ($leadAttributes['user_id'] ?? 0), $visibleUserIds, true)
            || in_array((int) ($leadAttributes['lead_owner_id'] ?? 0), $visibleUserIds, true)
            || $this->leadWasForwardedFromAnyUser($lead, $visibleUserIds);
    }

    /**
     * Apply owner visibility for lead listings.
     * Each non-admin user sees only direct assignee/originator leads.
     * Admins are unrestricted.
     */
    public function applyLeadOwnerVisibilityScope(Builder $query, string $table = 'leads'): Builder
    {
        if ($this->isAdmin()) {
            return $query;
        }

        $visibleUserIds = $this->getActiveRoleTeamUserIds();

        return $query->where(function ($ownerQuery) use ($table, $visibleUserIds) {
            $ownerQuery
                ->whereIn("{$table}.user_id", $visibleUserIds)
                ->orWhereIn("{$table}.lead_owner_id", $visibleUserIds)
                ->orWhereExists(fn ($forwardQuery) => $this->applyPreviousOwnerForwardExistsForUsers($forwardQuery, $table, $visibleUserIds));
        });
    }

    /**
     * Query-builder variant for datagrids / raw joins on `leads`.
     */
    public function applyLeadOwnerVisibilityTableScope(QueryBuilder $query): QueryBuilder
    {
        if ($this->isAdmin()) {
            return $query;
        }

        $visibleUserIds = $this->getActiveRoleTeamUserIds();

        return $query->where(function ($ownerQuery) use ($visibleUserIds) {
            $ownerQuery
                ->whereIn('leads.user_id', $visibleUserIds)
                ->orWhereIn('leads.lead_owner_id', $visibleUserIds)
                ->orWhereExists(fn ($forwardQuery) => $this->applyPreviousOwnerForwardExistsForUsers($forwardQuery, 'leads', $visibleUserIds));
        });
    }

    /**
     * Restrict listings to stages assigned to the role (when pivot is configured).
     */
    public function applyAccessibleStageScope(Builder $query, string $table = 'leads'): Builder
    {
        $accessible = $this->getAccessibleStageIds();

        if ($accessible === null) {
            return $query;
        }

        if (empty($accessible)) {
            return $query->whereRaw('1 = 0');
        }

        return $this->applyEditableStageScopeWithHandoffVisibility($query, $accessible, $table);
    }

    public function applyAccessibleStageTableScope(QueryBuilder $query): QueryBuilder
    {
        $accessible = $this->getAccessibleStageIds();

        if ($accessible === null) {
            return $query;
        }

        if (empty($accessible)) {
            return $query->whereRaw('1 = 0');
        }

        return $this->applyEditableStageScopeWithHandoffVisibility($query, $accessible, 'leads');
    }

    /**
     * Restrict to editable working stages, but keep handed-off originated leads visible in later stages.
     */
    protected function applyEditableStageScopeWithHandoffVisibility(
        Builder|QueryBuilder $query,
        array $accessible,
        string $table = 'leads',
    ): Builder|QueryBuilder {
        $userId = auth()->guard('user')->id();

        if (! $userId) {
            return $query->whereIn("{$table}.lead_pipeline_stage_id", $accessible);
        }

        $visibleUserIds = $this->getActiveRoleTeamUserIds();

        return $query->where(function ($stageQuery) use ($accessible, $visibleUserIds, $table) {
            $stageQuery
                ->whereIn("{$table}.lead_pipeline_stage_id", $accessible)
                ->orWhere(function ($handoffQuery) use ($visibleUserIds, $table) {
                    $handoffQuery
                        ->whereIn("{$table}.lead_owner_id", $visibleUserIds)
                        ->whereNotIn("{$table}.user_id", $visibleUserIds)
                        ->whereNotNull("{$table}.user_id");
                })
                ->orWhereExists(fn ($forwardQuery) => $this->applyPreviousOwnerForwardExistsForUsers($forwardQuery, $table, $visibleUserIds));
        });
    }

    /**
     * Leads originated by a role user (BDE/SDR/LGE), including legacy rows and handoff history.
     */
    public function applyOriginatingCallingOwnerTableScope(QueryBuilder $query, int $userId): QueryBuilder
    {
        $visibleUserIds = $this->visibleUserIdsForExplicitUserId($userId);

        return $query->where(function ($ownerQuery) use ($visibleUserIds) {
            $ownerQuery
                ->whereIn('leads.lead_owner_id', $visibleUserIds)
                ->orWhere(function ($legacyQuery) use ($visibleUserIds) {
                    $legacyQuery
                        ->whereNull('leads.lead_owner_id')
                        ->whereIn('leads.user_id', $visibleUserIds);
                })
                ->orWhereExists(fn ($forwardQuery) => $this->applyPreviousOwnerForwardExistsForUsers($forwardQuery, 'leads', $visibleUserIds));
        });
    }

    public function applyCurrentAssigneeTableScope(QueryBuilder $query, int $userId): QueryBuilder
    {
        return $query->whereIn('leads.user_id', $this->visibleUserIdsForExplicitUserId($userId));
    }

    /**
     * Table-only: SDR/LGE see leads they still own as originator and sales owner.
     * Handed-off leads (sales owner changed) stay visible on pipeline/kanban.
     */
    public function applyNonTransferredOwnerTableScope(QueryBuilder $query): QueryBuilder
    {
        if ($this->isAdmin() || ! in_array(lead_variant(), ['sdr', 'lge', 'de_data_scraper'], true)) {
            return $query;
        }

        $userId = auth()->guard('user')->id();

        if (! $userId || ! $this->isCallingRoleUser()) {
            return $query;
        }

        $visibleUserIds = $this->getActiveRoleTeamUserIds();

        return $query->where(function ($ownerQuery) use ($visibleUserIds) {
            $ownerQuery
                ->whereIn('leads.user_id', $visibleUserIds)
                ->orWhereIn('leads.lead_owner_id', $visibleUserIds)
                ->orWhereExists(fn ($forwardQuery) => $this->applyPreviousOwnerForwardExistsForUsers($forwardQuery, 'leads', $visibleUserIds));
        });
    }

    public function isTeamLeadForActiveRole(?UserContract $user = null): bool
    {
        $user = $this->resolveUser($user);

        if (! $user?->id) {
            return false;
        }

        $roleId = app(ActiveRoleService::class)->getActiveRoleId($user);

        if (! $roleId) {
            return false;
        }

        $cacheKey = $user->id.':'.$roleId;

        if (array_key_exists($cacheKey, $this->isTeamLeadCache)) {
            return $this->isTeamLeadCache[$cacheKey];
        }

        return $this->isTeamLeadCache[$cacheKey] = DB::table('user_roles')
            ->where('user_id', $user->id)
            ->where('role_id', $roleId)
            ->where('is_tl', 1)
            ->exists();
    }

    /**
     * User IDs visible under the active role. Normal users only get themselves;
     * TL users get every user assigned to the same active role.
     *
     * @return array<int>
     */
    public function getActiveRoleTeamUserIds(?UserContract $user = null): array
    {
        $user = $this->resolveUser($user);

        if (! $user?->id) {
            return [];
        }

        $roleId = app(ActiveRoleService::class)->getActiveRoleId($user);

        if (! $roleId || ! $this->isTeamLeadForActiveRole($user)) {
            return [(int) $user->id];
        }

        $cacheKey = $user->id.':'.$roleId;

        if (array_key_exists($cacheKey, $this->teamUserIdsCache)) {
            return $this->teamUserIdsCache[$cacheKey];
        }

        $pivotIds = DB::table('user_roles')
            ->where('role_id', $roleId)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $legacyIds = DB::table('users')
            ->where('role_id', $roleId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->teamUserIdsCache[$cacheKey] = array_values(array_unique(array_merge(
            [(int) $user->id],
            $pivotIds,
            $legacyIds,
        )));
    }

    public function isCallingRoleUser(?UserContract $user = null): bool
    {
        return $this->isBdeUser($user) || $this->isSdrUser($user) || $this->isLgeUser($user) || $this->isDeDataScraperUser($user);
    }

    public function canAccessSourceId(int $sourceId, ?UserContract $user = null): bool
    {
        $allowed = $this->getExpandedSourceIds($user);

        if ($allowed === null) {
            return true;
        }

        return in_array($sourceId, $allowed, true);
    }

    public function canUseLeadSourceSelection(int $sourceId, ?int $subSourceId = null, ?UserContract $user = null): bool
    {
        if ($this->canAccessSourceId($sourceId, $user)) {
            return true;
        }

        if (! $subSourceId || ! $this->canAccessSourceId($subSourceId, $user)) {
            return false;
        }

        return DB::table('lead_source_parents')
            ->where('parent_source_id', $sourceId)
            ->where('source_id', $subSourceId)
            ->exists()
            || DB::table('lead_sources')
                ->where('id', $subSourceId)
                ->where('parent_id', $sourceId)
                ->exists();
    }

    /**
     * IDs of sub-sources visible under the selected parent source.
     *
     * @return array<int>|null
     */
    public function getAccessibleSubSourceIdsForParent(int $sourceId, ?UserContract $user = null): ?array
    {
        $childIds = $this->getSubSourceIdsForParent($sourceId);

        $allowed = $this->getExpandedSourceIds($user);

        if ($allowed === null) {
            return $childIds;
        }

        return array_values(array_intersect($childIds, $allowed));
    }

    public function canViewSubSourcesForParent(int $sourceId, ?UserContract $user = null): bool
    {
        if ($this->canAccessSourceId($sourceId, $user)) {
            return true;
        }

        return ! empty($this->getAccessibleSubSourceIdsForParent($sourceId, $user));
    }

    public function canAccessOrganizationId(int $organizationId, ?UserContract $user = null): bool
    {
        $allowed = $this->getEffectiveOrganizationIds($user);

        if ($allowed === null) {
            return true;
        }

        return in_array($organizationId, $allowed, true);
    }

    /**
     * Whether the user may open/read a lead detail page.
     * Current sales owner can view/edit. Lead owners and previous sales owners
     * from lead_forwards can view the lead, but canEditLead keeps them read-only.
     */
    public function canViewLead(LeadContract $lead, ?UserContract $user = null): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        if ($lead->getAttributes()['lead_disqualification_reason'] ?? null) {
            return false;
        }

        if (! $this->leadMatchesSourceScope($lead, $user)) {
            return false;
        }

        if (! $this->leadMatchesOrganizationScope($lead, $user)) {
            return false;
        }

        $user = $this->resolveUser($user);

        if (! $user) {
            return false;
        }

        $leadAttributes = $lead->getAttributes();
        $visibleUserIds = $this->getActiveRoleTeamUserIds($user);
        $isCurrentSalesOwner = in_array((int) ($leadAttributes['user_id'] ?? 0), $visibleUserIds, true);
        $isLeadOwner = in_array((int) ($leadAttributes['lead_owner_id'] ?? 0), $visibleUserIds, true);
        $isPreviousSalesOwner = (
            (bool) ($leadAttributes['forwarded_from_current_user'] ?? false)
            && (int) auth()->guard('user')->id() === (int) $user->id
        ) || $this->leadWasForwardedFromAnyUser($lead, $visibleUserIds);

        if (! $isCurrentSalesOwner && ! $isLeadOwner && ! $isPreviousSalesOwner) {
            return false;
        }

        if ((int) ($leadAttributes['user_id'] ?? 0) !== (int) $user->id) {
            return true;
        }

        return $this->canAccessStageId(
            ($leadAttributes['lead_pipeline_stage_id'] ?? null) ? (int) $leadAttributes['lead_pipeline_stage_id'] : null,
            $user
        );
    }

    /**
     * Whether the user may mutate lead data (edit, stage change, delete, mass actions).
     */
    public function canEditLead(LeadContract $lead, ?UserContract $user = null): bool
    {
        if (! $this->canViewLead($lead, $user)) {
            return false;
        }

        $user = $this->resolveUser($user);

        if (! $user || $this->isAdmin($user)) {
            return true;
        }

        if (MeetingHandoffService::isHandoffLeadForUser($lead, $user)) {
            return false;
        }

        return (int) ($lead->getAttributes()['user_id'] ?? 0) === (int) $user->id;
    }

    /**
     * @deprecated Use canViewLead() for read access and canEditLead() for writes.
     */
    public function canAccessLead(LeadContract $lead, ?UserContract $user = null): bool
    {
        return $this->canViewLead($lead, $user);
    }

    protected function leadWasForwardedFromUser(LeadContract $lead, UserContract $user): bool
    {
        $leadAttributes = $lead->getAttributes();

        if ((bool) ($leadAttributes['forwarded_from_current_user'] ?? false)) {
            return true;
        }

        if (! $lead instanceof \Illuminate\Database\Eloquent\Model || ! $lead->exists) {
            return false;
        }

        return DB::table('lead_forwards')
            ->where('lead_id', $lead->getKey())
            ->where('from_user_id', $user->id)
            ->exists();
    }

    protected function applyPreviousOwnerForwardExists(QueryBuilder $query, string $table, int $userId): QueryBuilder
    {
        return $this->applyPreviousOwnerForwardExistsForUsers($query, $table, [$userId]);
    }

    /**
     * @param  array<int>  $userIds
     */
    protected function applyPreviousOwnerForwardExistsForUsers(QueryBuilder $query, string $table, array $userIds): QueryBuilder
    {
        return $query
            ->selectRaw('1')
            ->from('lead_forwards')
            ->whereColumn('lead_forwards.lead_id', "{$table}.id")
            ->whereIn('lead_forwards.from_user_id', $userIds);
    }

    /**
     * @param  array<int>  $userIds
     */
    protected function leadWasForwardedFromAnyUser(LeadContract $lead, array $userIds): bool
    {
        if (empty($userIds)) {
            return false;
        }

        if (! $lead instanceof \Illuminate\Database\Eloquent\Model || ! $lead->exists) {
            return false;
        }

        return DB::table('lead_forwards')
            ->where('lead_id', $lead->getKey())
            ->whereIn('from_user_id', $userIds)
            ->exists();
    }

    /**
     * Preserve explicit-user helpers for non-current users while expanding the
     * authenticated TL to the full team for its active role.
     *
     * @return array<int>
     */
    protected function visibleUserIdsForExplicitUserId(int $userId): array
    {
        $currentUserId = (int) (auth()->guard('user')->id() ?? 0);

        if ($currentUserId === $userId) {
            return $this->getActiveRoleTeamUserIds();
        }

        return [$userId];
    }

    public function applyLeadQueryScope(Builder $query): Builder
    {
        $query->whereNull($query->getModel()->qualifyColumn('archived_at'));

        $query = $this->applyDisqualificationQueryScope($query);

        $query = $this->applyAccessibleStageScope($query);

        return $this->applyOrganizationQueryScope($query);
    }

    public function applyLeadTableScope(QueryBuilder $query): QueryBuilder
    {
        $query->whereNull('leads.archived_at');

        $query = $this->applyDisqualificationTableScope($query);

        $query = $this->applyAccessibleStageTableScope($query);

        return $this->applyOrganizationTableScope($query);
    }

    /** Apply role, owner, organization, source and stage restrictions to archived lead rows. */
    public function applyArchivedLeadTableScope(QueryBuilder $query): QueryBuilder
    {
        $query = $this->applyLeadOwnerVisibilityTableScope($query);
        $query = $this->applyDisqualificationTableScope($query);
        $query = $this->applyAccessibleStageTableScope($query);
        $query = $this->applyOrganizationTableScope($query);

        return $this->applySourceTableScope($query);
    }

    /**
     * @param  array<int|string>  $sourceIds
     * @return array<int>
     */
    public function filterUserSourceIdsForRole(int $roleId, array $sourceIds): array
    {
        return $this->filterUserIdsForRole($roleId, $sourceIds, 'role_source', 'lead_source_id');
    }

    /**
     * @param  array<int|string>  $organizationIds
     * @return array<int>
     */
    public function filterUserOrganizationIdsForRole(int $roleId, array $organizationIds): array
    {
        return $this->filterUserIdsForRole($roleId, $organizationIds, 'role_organization', 'organization_id');
    }

    /**
     * @param  array<int|string>  $sourceIds
     */
    public function userSourcesValidForRole(int $roleId, array $sourceIds): bool
    {
        return $this->userIdsValidForRole($roleId, $sourceIds, 'role_source', 'lead_source_id');
    }

    /**
     * @param  array<int|string>  $organizationIds
     */
    public function userOrganizationsValidForRole(int $roleId, array $organizationIds): bool
    {
        return $this->userIdsValidForRole($roleId, $organizationIds, 'role_organization', 'organization_id');
    }

    protected function leadMatchesSourceScope(LeadContract $lead, ?UserContract $user = null): bool
    {
        $allowed = $this->getExpandedSourceIds($user);

        if ($allowed === null) {
            return true;
        }

        if (empty($allowed)) {
            return false;
        }

        $leadAttributes = $lead->getAttributes();

        $leadSourceId = $leadAttributes['lead_source_id'] ?? null;
        $leadSubSourceId = $leadAttributes['lead_sub_source_id'] ?? null;

        if ($leadSourceId && in_array((int) $leadSourceId, $allowed, true)) {
            return true;
        }

        if ($leadSubSourceId && in_array((int) $leadSubSourceId, $allowed, true)) {
            return true;
        }

        return ! $leadSourceId && ! $leadSubSourceId;
    }

    protected function leadMatchesOrganizationScope(LeadContract $lead, ?UserContract $user = null): bool
    {
        $allowed = $this->getEffectiveOrganizationIds($user);

        if ($allowed === null) {
            return true;
        }

        if (empty($allowed)) {
            return false;
        }

        if (! ($lead->getAttributes()['person_id'] ?? null)) {
            return false;
        }

        $lead->loadMissing('person');

        $organizationId = $lead->getAttributes()['organization_id']
            ?? $lead->person?->getAttributes()['organization_id']
            ?? null;

        if (! $organizationId) {
            return false;
        }

        return in_array((int) $organizationId, $allowed, true);
    }

    protected function applySourceQueryScope(Builder $query): Builder
    {
        $allowed = $this->getExpandedSourceIds();

        if ($allowed === null) {
            return $query;
        }

        if (empty($allowed)) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function ($scopeQuery) use ($allowed) {
            $scopeQuery->whereIn('lead_source_id', $allowed)
                ->orWhereIn('lead_sub_source_id', $allowed);
        });
    }

    protected function applyDisqualificationQueryScope(Builder $query): Builder
    {
        if ($this->isAdmin()) {
            return $query;
        }

        return $query->whereNull('leads.lead_disqualification_reason');
    }

    protected function applyOrganizationQueryScope(Builder $query): Builder
    {
        $allowed = $this->getEffectiveOrganizationIds();

        if ($allowed === null) {
            return $query;
        }

        if (empty($allowed)) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function ($scopeQuery) use ($allowed) {
            $scopeQuery
                ->whereIn('organization_id', $allowed)
                ->orWhereHas('person', fn ($personQuery) => $personQuery->whereIn('organization_id', $allowed));
        });
    }

    protected function applySourceTableScope(QueryBuilder $query): QueryBuilder
    {
        $allowed = $this->getExpandedSourceIds();

        if ($allowed === null) {
            return $query;
        }

        if (empty($allowed)) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function ($scopeQuery) use ($allowed) {
            $scopeQuery->whereIn('leads.lead_source_id', $allowed)
                ->orWhereIn('leads.lead_sub_source_id', $allowed);
        });
    }

    protected function applyDisqualificationTableScope(QueryBuilder $query): QueryBuilder
    {
        if ($this->isAdmin()) {
            return $query;
        }

        return $query->whereNull('leads.lead_disqualification_reason');
    }

    protected function applyOrganizationTableScope(QueryBuilder $query): QueryBuilder
    {
        $allowed = $this->getEffectiveOrganizationIds();

        if ($allowed === null) {
            return $query;
        }

        if (empty($allowed)) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function ($scopeQuery) use ($allowed) {
            $scopeQuery
                ->whereIn('leads.organization_id', $allowed)
                ->orWhereIn('persons.organization_id', $allowed);
        });
    }

    /**
     * @return array<int>
     */
    protected function getSubSourceIdsForParent(int $sourceId): array
    {
        $pivotChildIds = DB::table('lead_source_parents')
            ->where('parent_source_id', $sourceId)
            ->pluck('source_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $legacyChildIds = DB::table('lead_sources')
            ->where('parent_id', $sourceId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($pivotChildIds, $legacyChildIds)));
    }

  /**
   * @param  array<int|string>  $ids
   * @return array<int>
   */
    protected function filterUserIdsForRole(int $roleId, array $ids, string $table, string $column): array
    {
        $ids = collect($ids)
            ->filter(fn ($id) => filled($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return [];
        }

        $roleIds = DB::table($table)
            ->where('role_id', $roleId)
            ->pluck($column)
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($roleIds)) {
            return $ids;
        }

        return array_values(array_intersect($ids, $roleIds));
    }

    /**
     * @param  array<int|string>  $ids
     */
    protected function userIdsValidForRole(int $roleId, array $ids, string $table, string $column): bool
    {
        $ids = collect($ids)
            ->filter(fn ($id) => filled($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return true;
        }

        $roleIds = DB::table($table)
            ->where('role_id', $roleId)
            ->pluck($column)
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($roleIds)) {
            return true;
        }

        return empty(array_diff($ids, $roleIds));
    }

    protected function resolveUser(?UserContract $user = null): ?UserContract
    {
        return $user ?? auth()->guard('user')->user();
    }

    protected function activeRole(?UserContract $user = null): ?\Webkul\User\Models\Role
    {
        return app(ActiveRoleService::class)->getActiveRole($user);
    }

    /**
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    protected function activeRolePipelineStages(?UserContract $user = null)
    {
        $role = $this->activeRole($user);

        if (! $role) {
            return collect();
        }

        $this->ensureRelationLoaded($role, 'pipelineStages');

        return $role->pipelineStages ?? collect();
    }

    protected function ensureRelationLoaded(?object $model, string $relation): void
    {
        if (! $model || $model->relationLoaded($relation)) {
            return;
        }

        try {
            $model->load($relation);
        } catch (\Throwable) {
            $model->setRelation($relation, collect());
        }
    }

    protected function userCacheKey(?UserContract $user = null): string
    {
        if (! $user?->id) {
            return 'guest';
        }

        $activeRoleId = app(ActiveRoleService::class)->getActiveRoleId($user) ?? 0;

        return 'user:'.$user->id.':role:'.$activeRoleId;
    }
}
