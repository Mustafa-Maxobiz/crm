<?php

namespace Webkul\Admin\DataGrids\Settings;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;
use Webkul\Lead\Services\JobApplicationAccessService;

class JobSourceDataGrid extends DataGrid
{
    public function __construct(protected JobApplicationAccessService $accessService) {}

    public function prepareQueryBuilder(): Builder
    {
        abort_unless($this->accessService->canManageJobSources(), 403);
        $queryBuilder = DB::table('job_sources')
            ->addSelect(
                'job_sources.id',
                'job_sources.name',
                'job_sources.prefix',
                'job_sources.sort_order',
                'job_sources.is_show',
            )
            ->orderBy('job_sources.sort_order')
            ->orderBy('job_sources.id');

        $this->addFilter('id', 'job_sources.id');
        $this->addFilter('prefix', 'job_sources.prefix');
        $this->addFilter('name', 'job_sources.name');

        return $queryBuilder;
    }

    public function prepareColumns(): void
    {
        $this->addColumn(['index' => 'prefix', 'label' => 'Source Prefix', 'type' => 'string', 'searchable' => true, 'filterable' => true, 'sortable' => true]);
        $this->addColumn([
            'index'      => 'id',
            'label'      => 'ID',
            'type'       => 'string',
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'name',
            'label'      => 'Name',
            'type'       => 'string',
            'filterable' => true,
            'sortable'   => true,
            'searchable' => true,
        ]);

        $this->addColumn([
            'index'      => 'sort_order',
            'label'      => 'Sort Order',
            'type'       => 'string',
            'filterable' => false,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'is_show',
            'label'      => 'Visible in Dropdown',
            'type'       => 'string',
            'filterable' => false,
            'sortable'   => true,
        ]);
    }

    public function prepareActions(): void
    {
        if ($this->accessService->canUseJobSourceAction('edit')) {
            $this->addAction([
                'index'  => 'edit',
                'icon'   => 'icon-edit',
                'title'  => 'Edit',
                'method' => 'GET',
                'url'    => fn ($row) => route('admin.settings.job_sources.edit', $row->id),
            ]);
        }

        if ($this->accessService->canUseJobSourceAction('delete')) {
            $this->addAction([
                'index'  => 'delete',
                'icon'   => 'icon-delete',
                'title'  => 'Delete',
                'method' => 'DELETE',
                'url'    => fn ($row) => route('admin.settings.job_sources.delete', $row->id),
            ]);
        }
    }
}
