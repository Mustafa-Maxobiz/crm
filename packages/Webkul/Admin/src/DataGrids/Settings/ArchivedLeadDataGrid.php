<?php

namespace Webkul\Admin\DataGrids\Settings;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;
use Webkul\Lead\Services\SourceAccessService;

class ArchivedLeadDataGrid extends DataGrid
{
    public function __construct(protected SourceAccessService $sourceAccessService) {}

    public function prepareQueryBuilder(): Builder
    {
        $query = DB::table('leads')
            ->leftJoin('users', 'leads.user_id', '=', 'users.id')
            ->leftJoin('persons', 'leads.person_id', '=', 'persons.id')
            ->leftJoin('lead_pipeline_stages', 'leads.lead_pipeline_stage_id', '=', 'lead_pipeline_stages.id')
            ->whereNull('leads.deleted_at')
            ->whereNotNull('leads.archived_at')
            ->select([
                'leads.id',
                'leads.title',
                'leads.followup_count',
                'leads.archived_at',
                'users.name as sales_person',
                'persons.name as person_name',
                'lead_pipeline_stages.name as stage',
            ]);

        $userIds = bouncer()->getAuthorizedUserIds();
        if ($userIds !== null) {
            $query->whereIn('leads.user_id', $userIds);
        }

        $this->sourceAccessService->applyArchivedLeadTableScope($query);

        $this->addFilter('id', 'leads.id');
        $this->addFilter('title', 'leads.title');
        $this->addFilter('sales_person', 'users.name');
        $this->addFilter('person_name', 'persons.name');
        $this->addFilter('archived_at', 'leads.archived_at');

        return $query;
    }

    public function prepareColumns(): void
    {
        $this->addColumn(['index' => 'id', 'label' => 'ID', 'type' => 'integer', 'filterable' => true, 'sortable' => true]);
        $this->addColumn(['index' => 'title', 'label' => 'Lead', 'type' => 'string', 'filterable' => true, 'searchable' => true, 'sortable' => true]);
        $this->addColumn(['index' => 'sales_person', 'label' => 'Sales Owner', 'type' => 'string', 'filterable' => true, 'searchable' => true, 'sortable' => true, 'closure' => fn ($row) => $row->sales_person ?: '--']);
        $this->addColumn(['index' => 'person_name', 'label' => 'Contact', 'type' => 'string', 'filterable' => true, 'searchable' => true, 'sortable' => true, 'closure' => fn ($row) => $row->person_name ?: '--']);
        $this->addColumn(['index' => 'stage', 'label' => 'Stage', 'type' => 'string', 'sortable' => true, 'closure' => fn ($row) => $row->stage ?: '--']);
        $this->addColumn(['index' => 'followup_count', 'label' => 'Attempts', 'type' => 'integer', 'sortable' => true]);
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
                'url' => fn ($row) => route('admin.settings.archived_leads.restore', $row->id),
            ]);
        }
    }
}
