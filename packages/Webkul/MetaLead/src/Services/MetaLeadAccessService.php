<?php

namespace Webkul\MetaLead\Services;

use Illuminate\Database\Eloquent\Builder;
use Webkul\MetaLead\Contracts\MetaLead as MetaLeadContract;

class MetaLeadAccessService
{
    public function isAdmin(): bool
    {
        $user = auth()->guard('user')->user();

        return $user && (bool) $user->status && (app(\Webkul\User\Services\ActiveRoleService::class)->getActiveRole($user) ?? $user->role)?->permission_type === 'all';
    }

    public function canView(MetaLeadContract $metaLead): bool
    {
        return $this->can('view');
    }

    public function can(string $action = 'index'): bool
    {
        $user = auth()->guard('user')->user();
        $permission = match ($action) {
            'index' => 'meta_leads',
            'view' => 'meta_leads.view',
            'edit' => 'meta_leads.edit',
            'delete' => 'meta_leads.delete',
            default => null,
        };
        return $permission !== null && $user && (bool) $user->status && $user->hasPermission($permission);
    }

    public function applyVisibilityScope(Builder $query): Builder
    {
        return $this->can('view') ? $query : $query->whereRaw('1 = 0');
    }
}
