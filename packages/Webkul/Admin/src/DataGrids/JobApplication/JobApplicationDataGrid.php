<?php

namespace Webkul\Admin\DataGrids\JobApplication;

use Illuminate\Database\Query\Builder;
use Webkul\DataGrid\DataGrid;
use Webkul\Lead\Repositories\JobApplicationRepository;

class JobApplicationDataGrid extends DataGrid
{
    public function __construct(protected JobApplicationRepository $applications) {}

    public function prepareQueryBuilder(): Builder
    {
        $query = $this->applications->query()->toBase()
            ->leftJoin('users as creators', 'job_applications.creator_id', '=', 'creators.id')
            ->leftJoin('users as assignees', 'job_applications.assigned_user_id', '=', 'assignees.id')
            ->select([
                'job_applications.id',
                'job_applications.company_name',
                'job_applications.position',
                'job_applications.developer_profile',
                'job_applications.country',
                'job_applications.application_date',
                'job_applications.bucket',
                'creators.name as creator_name',
                'assignees.name as assignee_name',
            ]);

        foreach ([
            'id' => 'job_applications.id',
            'company_name' => 'job_applications.company_name',
            'position' => 'job_applications.position',
            'developer_profile' => 'job_applications.developer_profile',
            'country' => 'job_applications.country',
            'application_date' => 'job_applications.application_date',
            'bucket' => 'job_applications.bucket',
            'creator_name' => 'creators.name',
            'assignee_name' => 'assignees.name',
        ] as $index => $column) {
            $this->addFilter($index, $column);
        }

        return $query;
    }

    protected function processRequestedSorting($requestedSort)
    {
        if (empty($requestedSort['column'])) {
            return $this->queryBuilder
                ->orderByRaw(\Webkul\Lead\Services\RecordRecency::jobs().' DESC')
                ->orderByDesc('job_applications.id');
        }

        return parent::processRequestedSorting($requestedSort)->orderByDesc('job_applications.id');
    }

    public function prepareColumns(): void
    {
        $this->addColumn(['index' => 'id', 'label' => 'ID', 'type' => 'integer', 'sortable' => true, 'searchable' => true, 'filterable' => true]);
        $this->addColumn(['index' => 'company_name', 'label' => 'Company Name', 'type' => 'string', 'sortable' => true, 'searchable' => true, 'filterable' => true]);
        $this->addColumn(['index' => 'position', 'label' => 'Position', 'type' => 'string', 'sortable' => true, 'searchable' => true, 'filterable' => true]);
        $this->addColumn(['index' => 'developer_profile', 'label' => 'Developer Profile', 'type' => 'string', 'sortable' => true, 'searchable' => true, 'filterable' => true, 'closure' => fn ($row) => $row->developer_profile ?: '--']);
        $this->addColumn(['index' => 'country', 'label' => 'Country', 'type' => 'string', 'sortable' => true, 'searchable' => true, 'filterable' => true, 'closure' => fn ($row) => $row->country ?: '--']);
        $this->addColumn(['index' => 'application_date', 'label' => 'Application Date', 'type' => 'date', 'sortable' => true, 'filterable' => true,
            'closure' => fn ($row) => $row->application_date ? \Illuminate\Support\Carbon::parse($row->application_date)->format('d/m/Y') : '--']);
        $this->addColumn(['index' => 'creator_name', 'label' => 'Created By', 'type' => 'string', 'sortable' => true, 'searchable' => true, 'filterable' => true]);
        $this->addColumn(['index' => 'assignee_name', 'label' => 'Assigned To', 'type' => 'string', 'sortable' => true, 'searchable' => true, 'filterable' => true, 'closure' => fn ($row) => $row->assignee_name ?: '--']);
        $this->addColumn(['index' => 'bucket', 'label' => 'Bucket', 'type' => 'string', 'sortable' => true, 'searchable' => false, 'filterable' => true, 'closure' => fn ($row) => str($row->bucket)->replace('_', ' ')->title()]);
    }

    public function prepareActions(): void
    {
        if (bouncer()->hasPermission('job_applications.view')) {
            $this->addAction(['index' => 'view', 'icon' => 'icon-eye', 'title' => 'View Application', 'method' => 'GET', 'url' => fn ($row) => route('admin.job_applications.show', $row->id)]);
        }

        if (bouncer()->hasPermission('job_applications.edit')) {
            $this->addAction(['index' => 'edit', 'icon' => 'icon-edit', 'title' => 'Edit Application', 'method' => 'GET', 'url' => fn ($row) => route('admin.job_applications.edit', $row->id)]);
        }
    }
}
