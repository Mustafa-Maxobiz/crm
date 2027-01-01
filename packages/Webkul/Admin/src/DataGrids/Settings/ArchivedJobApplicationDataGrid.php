<?php

namespace Webkul\Admin\DataGrids\Settings;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;
use Webkul\Lead\Repositories\JobApplicationRepository;

class ArchivedJobApplicationDataGrid extends DataGrid
{
    public function __construct(protected JobApplicationRepository $applications) {}

    public function prepareQueryBuilder(): Builder
    {
        $user = auth()->guard('user')->user();
        $base = $user && $user->role?->permission_type === 'all'
            ? DB::table('job_applications')->whereNotNull('job_applications.archived_at')
            : $this->applications->archivedQuery()->toBase();

        $query = $base
            ->leftJoin('users as creators', 'job_applications.creator_id', '=', 'creators.id')
            ->leftJoin('users as assignees', 'job_applications.assigned_user_id', '=', 'assignees.id')
            ->select([
                'job_applications.id',
                'job_applications.job_id',
                'job_applications.company_name',
                'job_applications.position',
                'job_applications.developer_profile',
                'job_applications.archived_at',
                'creators.name as creator_name',
                'assignees.name as assignee_name',
            ]);

        $this->addFilter('job_id', 'job_applications.job_id');
        $this->addFilter('id', 'job_applications.id');
        $this->addFilter('company_name', 'job_applications.company_name');
        $this->addFilter('position', 'job_applications.position');
        $this->addFilter('developer_profile', 'job_applications.developer_profile');
        $this->addFilter('creator_name', 'creators.name');
        $this->addFilter('assignee_name', 'assignees.name');
        $this->addFilter('archived_at', 'job_applications.archived_at');

        return $query;
    }

    public function prepareColumns(): void
    {
        $this->addColumn(['index' => 'job_id', 'label' => 'Job ID', 'type' => 'string', 'searchable' => true, 'filterable' => true, 'sortable' => true]);
        $this->addColumn(['index' => 'id', 'label' => 'ID', 'type' => 'integer', 'filterable' => true, 'sortable' => true]);
        $this->addColumn(['index' => 'company_name', 'label' => 'Company Name', 'type' => 'string', 'filterable' => true, 'searchable' => true, 'sortable' => true]);
        $this->addColumn(['index' => 'position', 'label' => 'Position', 'type' => 'string', 'filterable' => true, 'searchable' => true, 'sortable' => true]);
        $this->addColumn(['index' => 'developer_profile', 'label' => 'Developer Profile', 'type' => 'string', 'filterable' => true, 'searchable' => true, 'sortable' => true, 'closure' => fn ($row) => $row->developer_profile ?: '--']);
        $this->addColumn(['index' => 'creator_name', 'label' => 'Created By', 'type' => 'string', 'filterable' => true, 'searchable' => true, 'sortable' => true, 'closure' => fn ($row) => $row->creator_name ?: '--']);
        $this->addColumn(['index' => 'assignee_name', 'label' => 'Assigned To', 'type' => 'string', 'filterable' => true, 'searchable' => true, 'sortable' => true, 'closure' => fn ($row) => $row->assignee_name ?: '--']);
        $this->addColumn(['index' => 'archived_at', 'label' => 'Archived At', 'type' => 'date', 'filterable' => true, 'filterable_type' => 'date_range', 'sortable' => true, 'closure' => fn ($row) => core()->formatDate($row->archived_at)]);
    }

    public function prepareActions(): void
    {
        if (bouncer()->hasPermission('settings.lead.archived_leads.restore')) {
            $this->addAction([
                'index' => 'restore',
                'icon' => 'icon-enter',
                'title' => 'Restore',
                'method' => 'POST',
                'url' => fn ($row) => route('admin.settings.archived_leads.job_applications.restore', $row->id),
            ]);
        }
    }
}
