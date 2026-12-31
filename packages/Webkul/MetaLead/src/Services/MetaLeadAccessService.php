<?php

namespace Webkul\MetaLead\Services;

use Illuminate\Database\Eloquent\Builder;
use Webkul\MetaLead\Contracts\MetaLead as MetaLeadContract;

class MetaLeadAccessService
{
    public function isAdmin(): bool
    {
        $user = auth()->guard('user')->user();

        return $user && $user->role?->permission_type === 'all';
    }

    public function canView(MetaLeadContract $metaLead): bool
    {
        return (bool) auth()->guard('user')->user();
    }

    public function applyVisibilityScope(Builder $query): Builder
    {
        return $query;
    }
}
