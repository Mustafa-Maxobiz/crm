<?php

namespace Webkul\Admin\Http\Controllers\Settings;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Settings\ArchivedJobApplicationDataGrid;
use Webkul\Admin\DataGrids\Settings\ArchivedLeadDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\JobApplicationRepository;
use Webkul\Lead\Services\SourceAccessService;

class ArchivedLeadController extends Controller
{
    public function __construct(
        protected SourceAccessService $sourceAccessService,
        protected JobApplicationRepository $jobApplications,
    ) {}

    public function index(): View|JsonResponse
    {
        abort_unless(bouncer()->hasPermission('settings.lead.archived_leads'), 403);
        if (request()->ajax()) {
            return datagrid(ArchivedLeadDataGrid::class)->process();
        }

        return view('admin::settings.archived-leads.index', [
            'activeTab' => request('tab') === 'job_applications' ? 'job_applications' : 'leads',
        ]);
    }

    public function jobApplications(): View|JsonResponse
    {
        abort_unless(bouncer()->hasPermission('settings.lead.archived_leads'), 403);
        if (request()->ajax()) {
            return datagrid(ArchivedJobApplicationDataGrid::class)->process();
        }

        return view('admin::settings.archived-leads.index', [
            'activeTab' => 'job_applications',
        ]);
    }

    public function restoreJobApplication(int $id): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('settings.lead.archived_leads.restore'), 403);

        $user = auth()->guard('user')->user();
        $restored = app(\Webkul\Lead\Services\JobApplicationService::class)->restoreArchivedApplication($id, $user);

        abort_unless($restored, 404);

        return response()->json(['message' => 'Job application restored from archive successfully.']);
    }

    public function restore(int $id): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('settings.lead.archived_leads.restore'), 403);

        $userIds = bouncer()->getAuthorizedUserIds();
        $restored = DB::transaction(function () use ($id, $userIds) {
            $lead = Lead::query()->withoutGlobalScope('active')->whereKey($id)->lockForUpdate()->first();
            if (! $lead || ! $lead->archived_at || $lead->deleted_at || $lead->closed_at || $lead->lead_disqualification_reason) {
                return false;
            }
            if (! $this->sourceAccessService->canEditLead($lead)) {
                return false;
            }

            $scope = DB::table('leads')->leftJoin('persons', 'leads.person_id', '=', 'persons.id')
                ->where('leads.id', $id)->whereNull('leads.deleted_at')->whereNotNull('leads.archived_at');
            if ($userIds !== null) {
                $scope->whereIn('leads.user_id', $userIds);
            }
            $this->sourceAccessService->applyArchivedLeadTableScope($scope);
            if (! $scope->exists()) {
                return false;
            }
            $lead->forceFill([
                'archived_at' => null,
                'archive_attempt_baseline' => (int) $lead->followup_count,
                'archive_days_baseline_at' => now(),
                'next_followup_date' => null,
            ])->save();

            return true;
        }, 3);

        abort_unless($restored, 404);

        return response()->json(['message' => 'Lead restored from archive successfully.']);
    }
}
