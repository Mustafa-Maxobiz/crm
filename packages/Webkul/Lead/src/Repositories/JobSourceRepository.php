<?php

namespace Webkul\Lead\Repositories;

use Webkul\Core\Eloquent\Repository;
use Webkul\Lead\Models\JobSource;

class JobSourceRepository extends Repository
{
    public function model(): string
    {
        return JobSource::class;
    }

    public function applySelectable($query, int $userId, ?int $selectedId = null)
    {
        return $query->where(function ($scope) use ($userId, $selectedId) {
            $scope->where('is_show', true)
                ->orWhere(function ($proposal) use ($userId) {
                    $proposal->where('proposed_by', $userId)->whereNull('approved_at');
                });
            if ($selectedId) {
                $scope->orWhere('id', $selectedId);
            }
        });
    }

    public function getDropdownOptions(bool $includeHidden = false): array
    {
        return $this->getModel()
            ->newQuery()
            ->when(! $includeHidden, fn ($query) => $query->where('is_show', true))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'prefix', 'is_show'])
            ->map(fn ($row) => [
                'id'      => (int) $row->id,
                'name'    => $row->name,
                'prefix'  => $row->prefix,
                'is_show' => (bool) $row->is_show,
            ])
            ->values()
            ->all();
    }
}
