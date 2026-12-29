<?php

namespace Webkul\Admin\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Webkul\Admin\Helpers\Dashboard;
use Webkul\Lead\Services\LeadForwardService;
use Webkul\Lead\Services\SalesOwnerTransferService;
use Webkul\Lead\Services\SourceAccessService;
use Webkul\Lead\Services\UsStateTimezoneService;
use Webkul\User\Services\ActiveRoleService;

class DashboardController extends Controller
{
    /**
     * Request param functions
     *
     * @var array
     */
    protected $typeFunctions = [
        'over-all'             => 'getOverAllStats',
        'revenue-stats'        => 'getRevenueStats',
        'total-leads'          => 'getTotalLeadsStats',
        'revenue-by-sources'   => 'getLeadsStatsBySources',
        'revenue-by-types'     => 'getLeadsStatsByTypes',
        'top-selling-products' => 'getTopSellingProducts',
        'top-persons'          => 'getTopPersons',
        'open-leads-by-states' => 'getOpenLeadsByStates',
    ];

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected Dashboard $dashboardHelper,
        protected UsStateTimezoneService $usStateTimezoneService,
    ) {}

    /**
     * Main / common dashboard.
     */
    public function index()
    {
        $activeRole = app(ActiveRoleService::class)->getActiveRole(auth()->guard('user')->user());
        $activeRoleName = $this->normalizedRoleName((string) ($activeRole?->name ?? ''));

        // Redirect role workspaces before considering the generic dashboard.
        // These roles intentionally do not receive generic dashboard access.
        if ($this->isRoleName($activeRoleName, 'lge - jobs')) {
            return redirect()->route('admin.job_applications.dashboard');
        }

        if ($activeRoleName === 'developer') {
            return redirect()->route('admin.developer.dashboard');
        }

        $sourceAccessService = app(SourceAccessService::class);

        if ($this->isActiveAdminUser() || $sourceAccessService->isAdmin()) {
            return view('admin::dashboard.index')->with([
                'startDate' => $this->dashboardHelper->getStartDate(),
                'endDate'   => $this->dashboardHelper->getEndDate(),
            ]);
        }

        if ($sourceAccessService->isBdeUser()) {
            return redirect()->route('admin.dashboard.bde');
        }

        if ($sourceAccessService->isSdrUser()) {
            return redirect()->route('admin.dashboard.sdr');
        }

        if ($sourceAccessService->isLgeUser()) {
            return redirect()->route('admin.dashboard.lge');
        }

        if ($sourceAccessService->isLeadCloserUser()) {
            return redirect()->route('admin.dashboard.lead_clouser');
        }

        if ($sourceAccessService->isDeDataScraperUser()) {
            return redirect()->route('admin.dashboard.data_scraper');
        }

        return view('admin::dashboard.index')->with([
            'startDate' => $this->dashboardHelper->getStartDate(),
            'endDate'   => $this->dashboardHelper->getEndDate(),
        ]);
    }

    /**
     * SDR calling dashboard.
     */
    public function sdr(): View
    {
        $this->abortUnlessDashboardRole('sdr');

        return view('admin::dashboard.sdr.index')->with([
            'stateTimezones' => $this->usStateTimezoneService->allStates(),
            'dashboardTitle' => 'SDR Dashboard',
            'showUsFeatures' => true,
            'dashboardVariant' => 'sdr',
            'showMeetings' => false,
            'showDashboardCalendar' => $this->canViewDashboardCalendar(),
        ]);
    }

    /**
     * BD Executive dashboard scoped to the current active sales-owner work.
     */
    public function bde(): View
    {
        $this->abortUnlessDashboardRole('bde');

        return view('admin::dashboard.sdr.index')->with([
            'stateTimezones' => [],
            'dashboardTitle' => 'BD Executive Dashboard',
            'showUsFeatures' => false,
            'dashboardVariant' => 'bde',
            'showMeetings' => false,
            'showDashboardCalendar' => $this->canViewDashboardCalendar(),
        ]);
    }

    /**
     * Lead Clouser dashboard uses the SDR calling dashboard layout.
     */
    public function leadClouser(): View
    {
        $this->abortUnlessDashboardRole('lead_clouser');

        return view('admin::dashboard.sdr.index')->with([
            'stateTimezones' => $this->usStateTimezoneService->allStates(),
            'dashboardTitle' => 'Lead Closer Dashboard',
            'showUsFeatures' => true,
            'dashboardVariant' => 'lead_clouser',
            'showMeetings' => true,
            'showDashboardCalendar' => $this->canViewDashboardCalendar(),
        ]);
    }

    /**
     * LGE calling dashboard (no US timezone features).
     */
    public function lge(): View
    {
        $this->abortUnlessDashboardRole('lge');

        return view('admin::dashboard.sdr.index')->with([
            'stateTimezones' => [],
            'dashboardTitle' => 'Lead Gen Executive Dashboard',
            'showUsFeatures' => false,
            'dashboardVariant' => 'lge',
            'showDashboardCalendar' => $this->canViewDashboardCalendar(),
        ]);
    }

    /**
     * Data Scraper dashboard scoped to leads originated by the active Data Scraper user.
     */
    public function dataScraper(): View
    {
        $this->abortUnlessDashboardRole('data_scraper');

        return view('admin::dashboard.sdr.index')->with([
            'stateTimezones' => [],
            'dashboardTitle' => 'Data Scraper Dashboard',
            'showUsFeatures' => false,
            'dashboardVariant' => 'data_scraper',
            'showMeetings' => false,
            'showDashboardCalendar' => $this->canViewDashboardCalendar(),
        ]);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function stats()
    {
        $stats = $this->dashboardHelper->{$this->typeFunctions[request()->query('type')]}();

        return response()->json([
            'statistics' => $stats,
            'date_range' => $this->dashboardHelper->getDateRange(),
        ]);
    }

    /**
     * Returns SDR call, meeting, and lead outcome summary.
     */
    public function callSummary(): JsonResponse
    {
        $this->ensureCallingDashboardAccess();

        $data = request()->validate([
            'variant'    => ['nullable', 'in:bde,sdr,lge,lead_clouser,data_scraper,lge_jobs'],
            'period'     => ['nullable', 'in:day,week,month'],
            'start_date' => ['nullable', 'date'],
            'end_date'   => ['nullable', 'date'],
        ]);

        [$startDate, $endDate] = $this->periodRange(
            $data['period'] ?? 'day',
            $data['start_date'] ?? null,
            $data['end_date'] ?? null,
        );

        if (($data['variant'] ?? null) === 'lge') {
            return response()->json($this->lgeLinkedInSummary($startDate, $endDate));
        }

        if (($data['variant'] ?? null) === 'lge_jobs') {
            $this->abortUnlessDashboardRole('lge_jobs');
            return response()->json($this->lgeJobsSummary($startDate, $endDate));
        }

        $userId = auth()->guard('user')->id();
        $sourceAccessService = app(SourceAccessService::class);
        $variant = $data['variant'] ?? 'sdr';

        $this->abortUnlessDashboardRole($variant);

        if ($variant === 'bde') {
            return response()->json($this->bdeDashboardSummary($startDate, $endDate, $userId));
        }

        if ($variant === 'data_scraper') {
            return response()->json($this->dataScraperDashboardSummary($startDate, $endDate, $userId));
        }

        if ($variant === 'lead_clouser') {
            return response()->json($this->leadCloserCallSummary($startDate, $endDate, $userId, $sourceAccessService));
        }

        return response()->json($this->sdrCallSummary($startDate, $endDate, $userId, $sourceAccessService));
    }

    /**
     * Returns week/month meeting and follow-up events for role dashboards.
     */
    public function calendarEvents(): JsonResponse
    {
        $this->ensureDashboardCalendarAccess();

        $data = request()->validate([
            'variant'   => ['nullable', 'in:bde,sdr,lge,lead_clouser,data_scraper,developer,lge_jobs'],
            'view_type' => ['nullable', 'in:day,week,month'],
            'date'      => ['nullable', 'date'],
        ]);

        $variant = $data['variant'] ?? 'sdr';

        $this->abortUnlessDashboardRole($variant);

        [$startDate, $endDate] = $this->dashboardCalendarRange(
            $data['view_type'] ?? 'week',
            $data['date'] ?? null,
        );

        $userId = (int) auth()->guard('user')->id();

        if ($variant === 'developer') {
            return response()->json([
                'events' => $this->developerDashboardCalendarEvents($userId, $startDate, $endDate),
                'period' => ['start' => $startDate->toDateString(), 'end' => $endDate->toDateString()],
            ]);
        }

        if ($variant === 'lge_jobs') {
            return response()->json([
                'events' => $this->lgeJobsDashboardCalendarEvents($startDate, $endDate),
                'period' => ['start' => $startDate->toDateString(), 'end' => $endDate->toDateString()],
            ]);
        }

        $showUsFeatures = in_array($variant, ['sdr', 'lead_clouser'], true);

        $meetings = $this->dashboardCalendarMeetings($userId, $startDate, $endDate, $showUsFeatures);
        $followups = $this->dashboardCalendarFollowups($userId, $startDate, $endDate, $showUsFeatures);

        $events = $meetings
            ->merge($followups)
            ->sortBy('sort_at')
            ->values();

        return response()->json([
            'events' => $events,
            'period' => [
                'start' => $startDate->toDateString(),
                'end'   => $endDate->toDateString(),
            ],
        ]);
    }

    /** Return LGE Jobs-visible interview and assessment events in the shared dashboard calendar format. */
    protected function lgeJobsDashboardCalendarEvents(Carbon $startDate, Carbon $endDate)
    {
        $visibleApplications = app(\Webkul\Lead\Repositories\JobApplicationRepository::class)->query();

        $activityEvents = \Webkul\Lead\Models\DeveloperJobActivity::query()
            ->with('application:id,company_name,position')
            ->whereIn('job_application_id', (clone $visibleApplications)->select('job_applications.id'))
            ->where('status', '<>', 'cancelled')
            ->where(function ($query) use ($startDate, $endDate) {
                $query->whereBetween('scheduled_start', [$startDate, $endDate])
                    ->orWhereBetween('deadline', [$startDate, $endDate])
                    ->orWhereBetween('completed_at', [$startDate, $endDate]);
            })
            ->orderByRaw('COALESCE(scheduled_start, deadline, completed_at) ASC')
            ->limit(500)->get()->map(function ($activity) {
                $at = $activity->status === 'completed' && $activity->completed_at
                    ? $activity->completed_at
                    : ($activity->type === 'interview' ? ($activity->scheduled_start ?? $activity->completed_at) : ($activity->deadline ?? $activity->completed_at));
                $at = Carbon::parse($at)->timezone(config('app.timezone'));
                return [
                    'id' => 'lge-job-activity-'.$activity->id,
                    'activity_id' => $activity->id,
                    'type' => $activity->type === 'interview' ? 'Interview' : 'Assessment',
                    'activity_type' => $activity->type,
                    'source' => 'Job Application', 'source_group' => 'job_application',
                    'title' => $activity->title,
                    'lead_title' => $activity->application?->company_name.' — '.$activity->application?->position,
                    'person' => $activity->application?->position, 'address' => '',
                    'meta' => $activity->application?->company_name, 'sort_at' => $at->timestamp,
                    'url' => route('admin.job_applications.show', $activity->job_application_id).'#job-activity-'.$activity->id,
                    'lead_url' => null, 'description' => str($activity->instructions ?: $activity->review ?: '')->limit(120)->toString(),
                    'date' => $at->toDateString(), 'time_label' => $at->format('g:i A'),
                    'schedule_from' => $activity->scheduled_start?->timezone(config('app.timezone'))->toIso8601String(),
                    'schedule_to' => $activity->scheduled_end?->timezone(config('app.timezone'))->toIso8601String(),
                    'is_done' => $activity->status === 'completed',
                    'meeting_attended' => $activity->status === 'completed' && $activity->type === 'interview',
                    'status' => $activity->status,
                ];
            })->values();

        $followUpEvents = \Webkul\Lead\Models\JobApplicationFollowUp::query()
            ->with('application:id,company_name,position')
            ->where('status', 'pending')
            ->whereBetween('scheduled_at', [$startDate, $endDate])
            ->whereHas('application', fn ($query) => $query
                ->where('bucket', 'follow_up')
                ->whereIn('id', (clone $visibleApplications)->select('job_applications.id')))
            ->orderBy('scheduled_at')
            ->limit(500)
            ->get()
            ->map(function ($followUp) {
                $at = Carbon::parse($followUp->scheduled_at)->timezone(config('app.timezone'));

                return [
                    'id' => 'lge-job-follow-up-'.$followUp->id,
                    'activity_id' => null,
                    'type' => 'Follow-up',
                    'activity_type' => 'follow_up',
                    'source' => 'Job Application',
                    'source_group' => 'job_application',
                    'title' => 'Follow-up attempt '.$followUp->attempt_number,
                    'lead_title' => $followUp->application?->company_name.' — '.$followUp->application?->position,
                    'person' => $followUp->application?->position,
                    'address' => '',
                    'meta' => $followUp->application?->company_name,
                    'sort_at' => $at->timestamp,
                    'url' => route('admin.job_applications.show', $followUp->job_application_id).'#job-follow-up-'.$followUp->id,
                    'lead_url' => null,
                    'description' => $followUp->notes ?: 'LGE Jobs follow-up is due.',
                    'date' => $at->toDateString(),
                    'time_label' => $at->format('g:i A'),
                    'schedule_from' => $at->toIso8601String(),
                    'schedule_to' => null,
                    'is_done' => false,
                    'meeting_attended' => false,
                    'status' => $followUp->status,
                ];
            })->values();

        return $activityEvents->concat($followUpEvents)->sortBy('sort_at')->values();
    }

    /** Return the current Developer's assigned interview and assessment events in the shared dashboard calendar format. */
    protected function developerDashboardCalendarEvents(int $userId, Carbon $startDate, Carbon $endDate)
    {
        return \Webkul\Lead\Models\DeveloperJobActivity::query()
            ->with('application:id,company_name,position')
            ->where('assigned_developer_id', $userId)
            ->where('status', '<>', 'cancelled')
            ->where(function ($query) use ($startDate, $endDate) {
                $query->whereBetween('scheduled_start', [$startDate, $endDate])
                    ->orWhereBetween('deadline', [$startDate, $endDate])
                    ->orWhereBetween('completed_at', [$startDate, $endDate]);
            })
            ->orderByRaw('COALESCE(scheduled_start, deadline, completed_at) ASC')
            ->limit(500)
            ->get()
            ->map(function ($activity) {
                $at = $activity->status === 'completed' && $activity->completed_at
                    ? $activity->completed_at
                    : ($activity->type === 'interview'
                        ? ($activity->scheduled_start ?? $activity->completed_at)
                        : ($activity->deadline ?? $activity->completed_at));
                $at = Carbon::parse($at)->timezone(config('app.timezone'));
                $isInterview = $activity->type === 'interview';

                return [
                    'id' => 'developer-activity-'.$activity->id,
                    'activity_id' => $activity->id,
                    'type' => $isInterview ? 'Interview' : 'Assessment',
                    'activity_type' => $activity->type,
                    'source' => 'Job Application',
                    'source_group' => 'job_application',
                    'title' => $activity->title,
                    'lead_title' => $activity->application?->company_name.' — '.$activity->application?->position,
                    'person' => $activity->application?->position,
                    'address' => '',
                    'meta' => $activity->application?->company_name,
                    'sort_at' => $at->timestamp,
                    'url' => route('admin.developer.activities.show', $activity->id),
                    'lead_url' => null,
                    'description' => str($activity->instructions ?: $activity->review ?: '')->limit(120)->toString(),
                    'date' => $at->toDateString(),
                    'time_label' => $at->format('g:i A'),
                    'schedule_from' => $activity->scheduled_start?->timezone(config('app.timezone'))->toIso8601String(),
                    'schedule_to' => $activity->scheduled_end?->timezone(config('app.timezone'))->toIso8601String(),
                    'is_done' => $activity->status === 'completed',
                    'meeting_attended' => $activity->status === 'completed' && $activity->type === 'interview',
                    'status' => $activity->status,
                ];
            })->values();
    }

    /**
     * SDR dashboard: calls performed by the SDR, meetings booked from originated leads, outcomes by lead_owner_id.
     */
    protected function sdrCallSummary(
        Carbon $startDate,
        Carbon $endDate,
        int $userId,
        SourceAccessService $sourceAccessService,
    ): array {
        $visibleUserIds = $sourceAccessService->getActiveRoleTeamUserIds();

        $callQuery = DB::table('activities')
            ->leftJoin('activity_participants', 'activities.id', '=', 'activity_participants.activity_id')
            ->leftJoin('lead_activities', 'activities.id', '=', 'lead_activities.activity_id')
            ->leftJoin('leads', 'lead_activities.lead_id', '=', 'leads.id')
            ->leftJoin('persons', 'leads.person_id', '=', 'persons.id')
            ->where('activities.type', 'call')
            ->whereBetween('activities.schedule_from', [$startDate, $endDate])
            ->where(function ($query) use ($userId) {
                $query
                    ->where('activities.user_id', $userId)
                    ->orWhere('activity_participants.user_id', $userId);
            });

        $sourceAccessService->applyLeadTableScope($callQuery);

        $callStats = $callQuery
            ->selectRaw('COUNT(DISTINCT activities.id) as total_calls')
            ->selectRaw("COUNT(DISTINCT CASE WHEN activities.call_status = 'done' OR (activities.call_status IS NULL AND activities.is_done = 1) THEN activities.id END) as answered_calls")
            ->first();

        $totalCalls = (int) ($callStats->total_calls ?? 0);
        $answeredCalls = (int) ($callStats->answered_calls ?? 0);

        $meetingQuery = DB::table('activities')
            ->join('lead_activities', 'activities.id', '=', 'lead_activities.activity_id')
            ->join('leads', 'lead_activities.lead_id', '=', 'leads.id')
            ->where('activities.type', 'meeting')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.archived_at')
            ->whereIn('activities.user_id', $visibleUserIds)
            ->whereBetween('activities.schedule_from', [$startDate, $endDate]);

        $sourceAccessService->applyLeadTableScope($meetingQuery);

        $meetingStats = $meetingQuery
            ->selectRaw('COUNT(DISTINCT activities.id) as booked_meetings')
            ->selectRaw("COUNT(DISTINCT CASE WHEN activities.meeting_attended = 1 THEN activities.id END) as attended_meetings")
            ->first();

        $bookedMeetings = (int) ($meetingStats->booked_meetings ?? 0);
        $attendedMeetings = (int) ($meetingStats->attended_meetings ?? 0);

        $leadQuery = DB::table('leads')
            ->leftJoin('lead_pipeline_stages', 'leads.lead_pipeline_stage_id', '=', 'lead_pipeline_stages.id')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.archived_at')
            ->whereNotNull('leads.closed_at')
            ->whereBetween('leads.closed_at', [$startDate, $endDate])
            ->whereIn('lead_pipeline_stages.code', ['won', 'lost']);

        $sourceAccessService->applyOriginatingCallingOwnerTableScope($leadQuery, $userId);
        $sourceAccessService->applyLeadTableScope($leadQuery);

        $leadStats = $leadQuery
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'won' THEN leads.id END) as won_leads")
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'lost' THEN leads.id END) as lost_leads")
            ->first();

        $wonLeads = (int) ($leadStats->won_leads ?? 0);
        $lostLeads = (int) ($leadStats->lost_leads ?? 0);
        $outcomeLeads = $wonLeads + $lostLeads;
        $days = max(1, (int) $startDate->diffInDays($endDate, true) + 1);

        return [
            'period' => [
                'start' => $startDate->toDateString(),
                'end'   => $endDate->toDateString(),
            ],
            'calls' => [
                'total'                    => $totalCalls,
                'answered'                 => $answeredCalls,
                'answer_rate'              => $totalCalls ? round(($answeredCalls / $totalCalls) * 100, 1) : 0,
                'answered_average_per_day' => round($answeredCalls / $days, 1),
            ],
            'outcomes' => [
                'won'         => $wonLeads,
                'lost'        => $lostLeads,
                'won_percent' => $outcomeLeads ? round(($wonLeads / $outcomeLeads) * 100) : 0,
                'lost_percent'=> $outcomeLeads ? round(($lostLeads / $outcomeLeads) * 100) : 0,
            ],
            'meetings' => [
                'booked'       => $bookedMeetings,
                'assigned'     => $bookedMeetings,
                'attended'     => $attendedMeetings,
                'attend_rate'  => $bookedMeetings ? round(($attendedMeetings / $bookedMeetings) * 100, 1) : 0,
            ],
        ];
    }

    /**
     * Lead Closer dashboard: assigned meetings and current-assignee outcomes.
     */
    protected function leadCloserCallSummary(
        Carbon $startDate,
        Carbon $endDate,
        int $userId,
        SourceAccessService $sourceAccessService,
    ): array {
        $visibleUserIds = $sourceAccessService->getActiveRoleTeamUserIds();

        $meetingQuery = DB::table('activities')
            ->leftJoin('activity_participants', 'activities.id', '=', 'activity_participants.activity_id')
            ->leftJoin('lead_activities', 'activities.id', '=', 'lead_activities.activity_id')
            ->leftJoin('leads', 'lead_activities.lead_id', '=', 'leads.id')
            ->where('activities.type', 'meeting')
            ->whereBetween('activities.schedule_from', [$startDate, $endDate])
            ->where(function ($query) use ($userId) {
                $query
                    ->where('activities.user_id', $userId)
                    ->orWhere('activity_participants.user_id', $userId);
            });

        $sourceAccessService->applyLeadTableScope($meetingQuery);

        $meetingStats = $meetingQuery
            ->selectRaw('COUNT(DISTINCT activities.id) as booked_meetings')
            ->selectRaw("COUNT(DISTINCT CASE WHEN activities.meeting_attended = 1 THEN activities.id END) as attended_meetings")
            ->first();

        $bookedMeetings = (int) ($meetingStats->booked_meetings ?? 0);
        $attendedMeetings = (int) ($meetingStats->attended_meetings ?? 0);

        $leadQuery = DB::table('leads')
            ->leftJoin('lead_pipeline_stages', 'leads.lead_pipeline_stage_id', '=', 'lead_pipeline_stages.id')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.archived_at')
            ->whereNotNull('leads.closed_at')
            ->whereBetween('leads.closed_at', [$startDate, $endDate])
            ->whereIn('lead_pipeline_stages.code', ['won', 'lost']);

        $sourceAccessService->applyCurrentAssigneeTableScope($leadQuery, $userId);
        $sourceAccessService->applyLeadTableScope($leadQuery);

        $leadStats = $leadQuery
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'won' THEN leads.id END) as won_leads")
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'lost' THEN leads.id END) as lost_leads")
            ->first();

        $wonLeads = (int) ($leadStats->won_leads ?? 0);
        $lostLeads = (int) ($leadStats->lost_leads ?? 0);
        $outcomeLeads = $wonLeads + $lostLeads;

        return [
            'period' => [
                'start' => $startDate->toDateString(),
                'end'   => $endDate->toDateString(),
            ],
            'calls' => [
                'total'                    => 0,
                'answered'                 => 0,
                'answer_rate'              => 0,
                'answered_average_per_day' => 0,
            ],
            'outcomes' => [
                'won'         => $wonLeads,
                'lost'        => $lostLeads,
                'won_percent' => $outcomeLeads ? round(($wonLeads / $outcomeLeads) * 100) : 0,
                'lost_percent'=> $outcomeLeads ? round(($lostLeads / $outcomeLeads) * 100) : 0,
            ],
            'meetings' => [
                'booked'       => $bookedMeetings,
                'assigned'     => $bookedMeetings,
                'attended'     => $attendedMeetings,
                'attend_rate'  => $bookedMeetings ? round(($attendedMeetings / $bookedMeetings) * 100, 1) : 0,
            ],
        ];
    }

    /**
     * BDE dashboard: scoped to the current BDE's active, created, and forwarded lead work.
     */
    protected function bdeDashboardSummary(Carbon $startDate, Carbon $endDate, int $userId): array
    {
        $visibleUserIds = app(SourceAccessService::class)->getActiveRoleTeamUserIds();

        $totalCreated = (int) $this->applyBdeCreatedLeadScope(
            DB::table('leads')->whereNull('leads.deleted_at')->whereNull('leads.archived_at'),
            $userId
        )
            ->whereBetween('leads.created_at', [$startDate, $endDate])
            ->distinct('leads.id')
            ->count('leads.id');

        $forwardedLeads = Schema::hasTable('lead_forwards')
            ? (int) DB::table('lead_forwards')
                ->where('from_user_id', $userId)
                ->whereBetween('forwarded_at', [$startDate, $endDate])
                ->distinct('lead_id')
                ->count('lead_id')
            : 0;

        $followups = (int) DB::table('leads')
            ->whereNull('deleted_at')
            ->whereNull('archived_at')
            ->whereIn('user_id', $visibleUserIds)
            ->whereNotNull('next_followup_date')
            ->whereBetween('next_followup_date', [$startDate, $endDate])
            ->distinct('id')
            ->count('id');

        $meetingsBooked = (int) $this->applyBdeWorkLeadScope(
            DB::table('activities')
                ->join('lead_activities', 'activities.id', '=', 'lead_activities.activity_id')
                ->join('leads', 'lead_activities.lead_id', '=', 'leads.id')
                ->where('activities.type', 'meeting')
                ->whereNull('leads.deleted_at')
                ->whereNull('leads.archived_at')
                ->whereBetween('activities.schedule_from', [$startDate, $endDate]),
            $userId
        )
            ->distinct('activities.id')
            ->count('activities.id');

        $outcomeStats = $this->applyBdeWorkLeadScope(
            DB::table('leads')
                ->leftJoin('lead_pipeline_stages', 'leads.lead_pipeline_stage_id', '=', 'lead_pipeline_stages.id')
                ->whereNull('leads.deleted_at')
                ->whereNull('leads.archived_at')
                ->where(function ($query) use ($startDate, $endDate) {
                    $query
                        ->whereBetween('leads.closed_at', [$startDate, $endDate])
                        ->orWhereBetween('leads.lead_disqualified_at', [$startDate, $endDate]);
                }),
            $userId
        )
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'won' THEN leads.id END) as won_leads")
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'lost' OR leads.lead_disqualification_reason IS NOT NULL OR leads.lost_reason IS NOT NULL THEN leads.id END) as lost_leads")
            ->first();

        $wonLeads = (int) ($outcomeStats->won_leads ?? 0);
        $lostLeads = (int) ($outcomeStats->lost_leads ?? 0);
        $outcomeLeads = $wonLeads + $lostLeads;

        return [
            'period' => [
                'start' => $startDate->toDateString(),
                'end'   => $endDate->toDateString(),
            ],
            'bde' => [
                'total_created'   => $totalCreated,
                'forwarded'       => $forwardedLeads,
                'followups'       => $followups,
            ],
            'calls' => [
                'total'                    => 0,
                'answered'                 => 0,
                'answer_rate'              => 0,
                'answered_average_per_day' => 0,
            ],
            'outcomes' => [
                'won'         => $wonLeads,
                'lost'        => $lostLeads,
                'won_percent' => $outcomeLeads ? round(($wonLeads / $outcomeLeads) * 100) : 0,
                'lost_percent'=> $outcomeLeads ? round(($lostLeads / $outcomeLeads) * 100) : 0,
            ],
            'meetings' => [
                'booked'       => $meetingsBooked,
                'assigned'     => $meetingsBooked,
                'attended'     => 0,
                'attend_rate'  => 0,
            ],
        ];
    }

    /**
     * Data Scraper dashboard: created, forwarded, meetings, and outcomes for originated leads.
     */
    protected function dataScraperDashboardSummary(Carbon $startDate, Carbon $endDate, int $userId): array
    {
        $visibleUserIds = app(SourceAccessService::class)->getActiveRoleTeamUserIds();

        $created = (int) DB::table('leads')
            ->whereNull('deleted_at')
            ->whereNull('archived_at')
            ->whereIn('lead_owner_id', $visibleUserIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->distinct('id')
            ->count('id');

        $forwarded = Schema::hasTable('lead_forwards')
            ? (int) DB::table('lead_forwards')
                ->whereIn('from_user_id', $visibleUserIds)
                ->where('forward_type', SalesOwnerTransferService::TYPE_SALES_OWNER_TRANSFER)
                ->whereBetween('forwarded_at', [$startDate, $endDate])
                ->distinct('lead_id')
                ->count('lead_id')
            : 0;

        $meetingsBooked = (int) $this->applyDataScraperWorkLeadScope(
            DB::table('activities')
                ->join('lead_activities', 'activities.id', '=', 'lead_activities.activity_id')
                ->join('leads', 'lead_activities.lead_id', '=', 'leads.id')
                ->where('activities.type', 'meeting')
                ->whereNull('leads.deleted_at')
                ->whereNull('leads.archived_at')
                ->whereBetween('activities.schedule_from', [$startDate, $endDate]),
            $userId
        )
            ->distinct('activities.id')
            ->count('activities.id');

        $outcomeStats = $this->applyDataScraperWorkLeadScope(
            DB::table('leads')
                ->leftJoin('lead_pipeline_stages', 'leads.lead_pipeline_stage_id', '=', 'lead_pipeline_stages.id')
                ->whereNull('leads.deleted_at')
                ->whereNull('leads.archived_at')
                ->where(function ($query) use ($startDate, $endDate) {
                    $query
                        ->whereBetween('leads.closed_at', [$startDate, $endDate])
                        ->orWhereBetween('leads.lead_disqualified_at', [$startDate, $endDate]);
                }),
            $userId
        )
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'won' THEN leads.id END) as won_leads")
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'lost' OR leads.lead_disqualification_reason IS NOT NULL OR leads.lost_reason IS NOT NULL THEN leads.id END) as lost_leads")
            ->first();

        $wonLeads = (int) ($outcomeStats->won_leads ?? 0);
        $lostLeads = (int) ($outcomeStats->lost_leads ?? 0);
        $outcomeLeads = $wonLeads + $lostLeads;

        return [
            'period' => [
                'start' => $startDate->toDateString(),
                'end'   => $endDate->toDateString(),
            ],
            'data_scraper' => [
                'created'        => $created,
                'forwarded'      => $forwarded,
                'meeting_booked' => $meetingsBooked,
            ],
            'calls' => [
                'total'                    => 0,
                'answered'                 => 0,
                'answer_rate'              => 0,
                'answered_average_per_day' => 0,
            ],
            'outcomes' => [
                'won'          => $wonLeads,
                'lost'         => $lostLeads,
                'won_percent'  => $outcomeLeads ? round(($wonLeads / $outcomeLeads) * 100) : 0,
                'lost_percent' => $outcomeLeads ? round(($lostLeads / $outcomeLeads) * 100) : 0,
            ],
            'meetings' => [
                'booked'       => $meetingsBooked,
                'assigned'     => $meetingsBooked,
                'attended'     => 0,
                'attend_rate'  => 0,
            ],
        ];
    }

    /**
     * Returns LGE LinkedIn request funnel and lead outcomes.
     */
    protected function lgeLinkedInSummary(Carbon $startDate, Carbon $endDate): array
    {
        $userId = auth()->guard('user')->id();
        $sourceAccessService = app(SourceAccessService::class);
        $visibleUserIds = $sourceAccessService->getActiveRoleTeamUserIds();

        $requestStats = DB::table('linkedin_entry')
            ->whereIn('user_id', $visibleUserIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('COUNT(*) as total_requests')
            ->selectRaw("SUM(CASE WHEN status IN ('accepted', 'response') THEN 1 ELSE 0 END) as accepted_requests")
            ->first();

        $totalRequests = (int) ($requestStats->total_requests ?? 0);
        $acceptedRequests = (int) ($requestStats->accepted_requests ?? 0);
        $forwardedColdLeads = Schema::hasTable('lead_forwards')
            ? (int) DB::table('lead_forwards')
                ->whereIn('from_user_id', $visibleUserIds)
                ->where('forward_type', LeadForwardService::TYPE_COLD_LEAD)
                ->whereBetween('forwarded_at', [$startDate, $endDate])
                ->count()
            : 0;

        $leadBase = DB::table('leads')
            ->leftJoin('lead_pipeline_stages', 'leads.lead_pipeline_stage_id', '=', 'lead_pipeline_stages.id')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.archived_at');

        $sourceAccessService->applyOriginatingCallingOwnerTableScope($leadBase, $userId);

        $leadBase
            ->whereBetween('leads.created_at', [$startDate, $endDate])
            ->whereExists(function ($query) use ($visibleUserIds) {
                $query
                    ->selectRaw('1')
                    ->from('linkedin_entry')
                    ->whereIn('linkedin_entry.user_id', $visibleUserIds)
                    ->whereRaw(
                        "TRIM(TRAILING '/' FROM REPLACE(REPLACE(REPLACE(REPLACE(LOWER(linkedin_entry.url), 'https://www.', ''), 'http://www.', ''), 'https://', ''), 'http://', '')) = TRIM(TRAILING '/' FROM REPLACE(REPLACE(REPLACE(REPLACE(LOWER(leads.source_link), 'https://www.', ''), 'http://www.', ''), 'https://', ''), 'http://', ''))"
                    );
            });

        $leadStats = (clone $leadBase)
            ->selectRaw('COUNT(DISTINCT leads.id) as responses')
            ->first();

        $responses = (int) ($leadStats->responses ?? 0);

        $outcomeQuery = DB::table('leads')
            ->leftJoin('lead_pipeline_stages', 'leads.lead_pipeline_stage_id', '=', 'lead_pipeline_stages.id')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.archived_at')
            ->whereNotNull('leads.closed_at');

        $sourceAccessService->applyOriginatingCallingOwnerTableScope($outcomeQuery, $userId);

        $outcomeQuery
            ->whereBetween('leads.closed_at', [$startDate, $endDate])
            ->whereIn('lead_pipeline_stages.code', ['won', 'lost']);

        $outcomeStats = $outcomeQuery
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'won' THEN leads.id END) as won_leads")
            ->selectRaw("COUNT(DISTINCT CASE WHEN lead_pipeline_stages.code = 'lost' THEN leads.id END) as lost_leads")
            ->first();

        $wonLeads = (int) ($outcomeStats->won_leads ?? 0);
        $lostLeads = (int) ($outcomeStats->lost_leads ?? 0);
        $outcomeLeads = $wonLeads + $lostLeads;

        $meetingCount = DB::table('activities')
            ->join('lead_activities', 'activities.id', '=', 'lead_activities.activity_id')
            ->join('leads', 'lead_activities.lead_id', '=', 'leads.id')
            ->where('activities.type', 'meeting')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.archived_at');

        $sourceAccessService->applyOriginatingCallingOwnerTableScope($meetingCount, $userId);

        $meetingCount = $meetingCount
            ->whereBetween('activities.schedule_from', [$startDate, $endDate])
            ->distinct('activities.id')
            ->count('activities.id');

        return [
            'type' => 'linkedin',
            'period' => [
                'start' => $startDate->toDateString(),
                'end'   => $endDate->toDateString(),
            ],
            'linkedin' => [
                'requests'        => $totalRequests,
                'accepted'        => $acceptedRequests,
                'responses'       => $responses,
                'forwarded'        => $forwardedColdLeads,
                'acceptance_rate' => $totalRequests ? round(($acceptedRequests / $totalRequests) * 100, 1) : 0,
                'response_rate'   => $totalRequests ? round(($responses / $totalRequests) * 100, 1) : 0,
            ],
            'meetings' => [
                'booked'  => (int) $meetingCount,
                'percent' => $responses ? round(((int) $meetingCount / $responses) * 100, 1) : 0,
            ],
            'outcomes' => [
                'won'          => $wonLeads,
                'lost'         => $lostLeads,
                'won_percent'  => $outcomeLeads ? round(($wonLeads / $outcomeLeads) * 100) : 0,
                'lost_percent' => $outcomeLeads ? round(($lostLeads / $outcomeLeads) * 100) : 0,
            ],
        ];
    }

    /** LGE Jobs hiring metrics for the shared LGE dashboard summary component. */
    protected function lgeJobsSummary(Carbon $startDate, Carbon $endDate): array
    {
        $applications = app(\Webkul\Lead\Repositories\JobApplicationRepository::class)->query()
            ->whereBetween('application_date', [$startDate->toDateString(), $endDate->toDateString()]);
        $counts = (clone $applications)->selectRaw("COUNT(*) as total")
            ->selectRaw("SUM(bucket = 'follow_up') as follow_up")
            ->selectRaw("SUM(bucket = 'interview') as interview")
            ->selectRaw("SUM(bucket = 'assessment') as assessment")
            ->selectRaw("SUM(bucket = 'won') as won")
            ->selectRaw("SUM(bucket = 'lost') as lost")
            ->first();
        $won = (int) ($counts->won ?? 0);
        $lost = (int) ($counts->lost ?? 0);
        $closed = $won + $lost;

        return [
            'type' => 'linkedin',
            'period' => ['start' => $startDate->toDateString(), 'end' => $endDate->toDateString()],
            'linkedin' => [
                'requests' => (int) ($counts->total ?? 0),
                'accepted' => (int) ($counts->follow_up ?? 0),
                'responses' => (int) ($counts->interview ?? 0),
                'forwarded' => (int) ($counts->assessment ?? 0),
                'acceptance_rate' => 0,
                'response_rate' => 0,
            ],
            'meetings' => ['booked' => $won, 'percent' => $closed ? round(($won / $closed) * 100, 1) : 0],
            'outcomes' => [
                'won' => $won,
                'lost' => $lost,
                'won_percent' => $closed ? round(($won / $closed) * 100) : 0,
                'lost_percent' => $closed ? round(($lost / $closed) * 100) : 0,
            ],
        ];
    }

    /**
     * Returns compact SDR lead work queues.
     */
    public function leadSections(): JsonResponse
    {
        $this->ensureCallingDashboardAccess();

        $data = request()->validate([
            'date' => ['nullable', 'date'],
        ]);

        $userId = auth()->guard('user')->id();
        $calendarDate = ! empty($data['date'])
            ? Carbon::parse($data['date'])
            : Carbon::now();
        $todayStart = $calendarDate->copy()->startOfDay();
        $todayEnd = $calendarDate->copy()->endOfDay();
        $sourceAccessService = app(SourceAccessService::class);
        $visibleUserIds = $sourceAccessService->getActiveRoleTeamUserIds();
        $variant = request()->query('variant', 'sdr');

        $this->abortUnlessDashboardRole($variant);

        $showUsFeatures = in_array($variant, ['sdr', 'lead_clouser'], true);
        $showMeetings = request()->has('show_meetings')
            ? request()->boolean('show_meetings')
            : $variant === 'lead_clouser';

        if ($variant === 'lge_jobs') {
            return response()->json($this->lgeJobsLeadSections($todayStart, $todayEnd));
        }

        if ($variant === 'bde') {
            return response()->json($this->bdeLeadSections($userId, $todayStart, $todayEnd));
        }

        if ($variant === 'data_scraper') {
            return response()->json($this->dataScraperLeadSections($userId, $todayStart, $todayEnd));
        }

        $meetingsCount = 0;
        $todayMeetings = collect();

        if ($showMeetings) {
            $meetingsBase = DB::table('activities')
                ->leftJoin('activity_participants', 'activities.id', '=', 'activity_participants.activity_id')
                ->leftJoin('lead_activities', 'activities.id', '=', 'lead_activities.activity_id')
                ->leftJoin('leads', 'lead_activities.lead_id', '=', 'leads.id')
                ->leftJoin('lead_sources', 'leads.lead_source_id', '=', 'lead_sources.id')
                ->leftJoin('persons', 'leads.person_id', '=', 'persons.id')
                ->where('activities.type', 'meeting')
                ->where('activities.is_done', 0)
                ->whereBetween('activities.schedule_from', [$todayStart, $todayEnd])
                ->where(function ($query) use ($visibleUserIds) {
                    $query
                        ->whereIn('activities.user_id', $visibleUserIds)
                        ->orWhereIn('activity_participants.user_id', $visibleUserIds);
                });

            $this->applyVisibleLeadJoinScope($meetingsBase);

            $meetingsCount = (int) (clone $meetingsBase)
                ->selectRaw('COUNT(DISTINCT activities.id) as aggregate')
                ->value('aggregate');

            $todayMeetings = (clone $meetingsBase)
                ->select(
                    'activities.id',
                    'activities.title',
                    'activities.schedule_from',
                    'activities.schedule_to',
                    'activities.location',
                    'leads.id as lead_id',
                    'persons.name as person_name',
                    'persons.city as person_city',
                    'persons.state as person_state',
                    'persons.country as person_country',
                    'persons.timezone as person_timezone',
                    'lead_sources.name as source_name'
                )
                ->orderBy('activities.schedule_from')
                ->get()
                ->unique('id')
                ->values()
                ->map(function ($activity) use ($showUsFeatures) {
                    $leadUrl = $activity->lead_id ? lead_route_for_user('view', $activity->lead_id) : null;

                    return $this->mapDashboardCalendarItem([
                        'id'         => 'meeting-'.$activity->id,
                        'type'       => 'Meeting',
                        'source'     => $activity->source_name,
                        'title'      => $activity->title ?: 'Meeting',
                        'person'     => $activity->person_name,
                        'city'       => $activity->person_city,
                        'state'      => $activity->person_state,
                        'country'    => $activity->person_country,
                        'timezone'   => $activity->person_timezone,
                        'fallback_meta' => $activity->location ?: 'Scheduled meeting',
                        'at'         => $activity->schedule_from,
                        'url'        => route('admin.activities.edit', $activity->id),
                        'lead_url'   => $leadUrl,
                    ], $showUsFeatures);
                });
        }

        $followupsBase = DB::table('leads')
            ->leftJoin('persons', 'leads.person_id', '=', 'persons.id')
            ->leftJoin('organizations', 'persons.organization_id', '=', 'organizations.id')
            ->leftJoin('lead_sources', 'leads.lead_source_id', '=', 'lead_sources.id')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.archived_at')
            ->where('leads.user_id', $userId)
            ->whereNotNull('leads.next_followup_date')
            ->whereBetween('leads.next_followup_date', [$todayStart, $todayEnd]);

        $sourceAccessService->applyLeadTableScope($followupsBase);

        $followupsCount = (clone $followupsBase)->count('leads.id');

        $todayFollowups = (clone $followupsBase)
            ->select(
                'leads.id',
                'leads.title',
                'leads.next_followup_date',
                'persons.name as person_name',
                'persons.city as person_city',
                'persons.state as person_state',
                'persons.country as person_country',
                'persons.timezone as person_timezone',
                'organizations.name as organization_name',
                'lead_sources.name as source_name'
            )
            ->orderBy('leads.next_followup_date')
            ->get()
            ->map(function ($lead) use ($showUsFeatures) {
                $leadUrl = lead_route_for_user('view', $lead->id);

                return $this->mapDashboardCalendarItem([
                    'id'         => 'followup-'.$lead->id,
                    'type'       => 'Follow-up',
                    'source'     => $lead->source_name,
                    'title'      => $lead->title,
                    'person'     => $lead->person_name,
                    'city'       => $lead->person_city,
                    'state'      => $lead->person_state,
                    'country'    => $lead->person_country,
                    'timezone'   => $lead->person_timezone,
                    'fallback_meta' => $lead->organization_name ?: 'Lead follow-up',
                    'at'         => $lead->next_followup_date,
                    'url'        => $leadUrl,
                    'lead_url'   => $leadUrl,
                ], $showUsFeatures);
            });

        $calendar = $todayMeetings->merge($todayFollowups);

        if ($showUsFeatures) {
            $calendar = $calendar->sortBy([
                ['priority_rank', 'asc'],
                ['us_sort_at', 'asc'],
                ['sort_at', 'asc'],
            ]);
        } else {
            $calendar = $calendar->sortBy([
                ['sort_at', 'asc'],
            ]);
        }

        return response()->json([
            'summary' => [
                'meetings'  => (int) $meetingsCount,
                'followups' => (int) $followupsCount,
                'total'     => (int) $meetingsCount + (int) $followupsCount,
            ],
            'today_calendar' => $calendar->values(),
            'calendar_date' => $todayStart->toDateString(),
            'show_us_features' => $showUsFeatures,
            'show_meetings' => $showMeetings,
        ]);
    }

    /** Today's interviews and assessment deadlines, scoped to LGE Jobs-visible applications. */
    protected function lgeJobsLeadSections(Carbon $todayStart, Carbon $todayEnd): array
    {
        $visibleApplications = app(\Webkul\Lead\Repositories\JobApplicationRepository::class)->query();
        $base = \Webkul\Lead\Models\DeveloperJobActivity::query()
            ->with('application:id,company_name,position')
            ->whereIn('job_application_id', (clone $visibleApplications)->select('job_applications.id'))
            ->where('status', '<>', 'cancelled')
            ->where(function ($query) use ($todayStart, $todayEnd) {
                $query->whereBetween('scheduled_start', [$todayStart, $todayEnd])
                    ->orWhereBetween('deadline', [$todayStart, $todayEnd]);
            });
        $interviews = (clone $base)->where('type', 'interview')->count();
        $assessments = (clone $base)->where('type', 'assessment')->count();
        $events = (clone $base)->orderByRaw('COALESCE(scheduled_start, deadline) ASC')->limit(100)->get()
            ->map(function ($activity) {
                $at = $activity->type === 'interview' ? $activity->scheduled_start : $activity->deadline;
                $at = Carbon::parse($at)->timezone(config('app.timezone'));
                return $this->mapDashboardCalendarItem([
                    'id' => 'lge-job-'.$activity->id,
                    'type' => $activity->type === 'interview' ? 'Interview' : 'Assessment',
                    'source' => 'Job Application',
                    'title' => $activity->title,
                    'person' => $activity->application?->position,
                    'fallback_meta' => $activity->application?->company_name,
                    'at' => $at,
                    'url' => route('admin.job_applications.show', $activity->job_application_id).'#job-activity-'.$activity->id,
                    'lead_url' => route('admin.job_applications.show', $activity->job_application_id),
                ], false);
            })->values();

        $followUpEvents = \Webkul\Lead\Models\JobApplicationFollowUp::query()
            ->with('application:id,company_name,position')
            ->where('status', 'pending')
            ->whereBetween('scheduled_at', [$todayStart, $todayEnd])
            ->whereHas('application', fn ($query) => $query
                ->where('bucket', 'follow_up')
                ->whereIn('id', (clone $visibleApplications)->select('job_applications.id')))
            ->orderBy('scheduled_at')
            ->limit(100)
            ->get()
            ->map(fn ($followUp) => $this->mapDashboardCalendarItem([
                'id' => 'lge-job-follow-up-'.$followUp->id,
                'type' => 'Follow-up',
                'source' => 'Job Application',
                'title' => 'Follow-up attempt '.$followUp->attempt_number,
                'person' => $followUp->application?->position,
                'fallback_meta' => $followUp->application?->company_name,
                'at' => Carbon::parse($followUp->scheduled_at)->timezone(config('app.timezone')),
                'url' => route('admin.job_applications.show', $followUp->job_application_id).'#job-follow-up-'.$followUp->id,
                'lead_url' => route('admin.job_applications.show', $followUp->job_application_id),
            ], false));

        $events = $events->concat($followUpEvents)->sortBy('start')->values();

        return [
            'summary' => ['meetings' => $interviews, 'followups' => $assessments, 'total' => $interviews + $assessments + $followUpEvents->count()],
            'today_calendar' => $events,
            'calendar_date' => $todayStart->toDateString(),
            'show_us_features' => false,
            'show_meetings' => true,
        ];
    }

    protected function dataScraperLeadSections(int $userId, Carbon $todayStart, Carbon $todayEnd): array
    {
        $followupsBase = $this->applyDataScraperWorkLeadScope(
            DB::table('leads')
                ->leftJoin('persons', 'leads.person_id', '=', 'persons.id')
                ->leftJoin('organizations', 'persons.organization_id', '=', 'organizations.id')
                ->leftJoin('lead_sources', 'leads.lead_source_id', '=', 'lead_sources.id')
                ->whereNull('leads.deleted_at')
                ->whereNull('leads.archived_at')
                ->whereNull('leads.lead_disqualification_reason')
                ->whereNotNull('leads.next_followup_date')
                ->whereBetween('leads.next_followup_date', [$todayStart, $todayEnd]),
            $userId
        );

        $todayFollowups = (clone $followupsBase)
            ->select(
                'leads.id',
                'leads.title',
                'leads.next_followup_date',
                'persons.name as person_name',
                'persons.city as person_city',
                'persons.state as person_state',
                'persons.country as person_country',
                'persons.timezone as person_timezone',
                'organizations.name as organization_name',
                'lead_sources.name as source_name'
            )
            ->orderBy('leads.next_followup_date')
            ->get()
            ->unique('id')
            ->values()
            ->map(function ($lead) {
                return $this->mapDashboardCalendarItem([
                    'id'            => 'followup-'.$lead->id,
                    'type'          => 'Follow-up',
                    'source'        => $lead->source_name,
                    'title'         => $lead->title,
                    'person'        => $lead->person_name,
                    'city'          => $lead->person_city,
                    'state'         => $lead->person_state,
                    'country'       => $lead->person_country,
                    'timezone'      => $lead->person_timezone,
                    'fallback_meta' => $lead->organization_name ?: 'Lead follow-up',
                    'at'            => $lead->next_followup_date,
                    'url'           => lead_route_for_user('view', $lead->id),
                    'lead_url'      => lead_route_for_user('view', $lead->id),
                ], false);
            });

        $calendar = $todayFollowups
            ->sortBy('sort_at')
            ->values();

        return [
            'summary' => [
                'meetings'  => 0,
                'followups' => $calendar->count(),
                'total'     => $calendar->count(),
            ],
            'today_calendar' => $calendar,
            'calendar_date' => $todayStart->toDateString(),
            'show_us_features' => false,
            'show_meetings' => false,
        ];
    }

    protected function bdeLeadSections(int $userId, Carbon $todayStart, Carbon $todayEnd): array
    {
        $visibleUserIds = app(SourceAccessService::class)->getActiveRoleTeamUserIds();

        $followupsBase = DB::table('leads')
            ->leftJoin('persons', 'leads.person_id', '=', 'persons.id')
            ->leftJoin('organizations', 'persons.organization_id', '=', 'organizations.id')
            ->leftJoin('lead_sources', 'leads.lead_source_id', '=', 'lead_sources.id')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.archived_at')
            ->where('leads.user_id', $userId)
            ->whereNotNull('leads.next_followup_date')
            ->whereBetween('leads.next_followup_date', [$todayStart, $todayEnd]);

        $todayFollowups = (clone $followupsBase)
            ->select(
                'leads.id',
                'leads.title',
                'leads.next_followup_date',
                'persons.name as person_name',
                'persons.city as person_city',
                'persons.state as person_state',
                'persons.country as person_country',
                'persons.timezone as person_timezone',
                'organizations.name as organization_name',
                'lead_sources.name as source_name'
            )
            ->orderBy('leads.next_followup_date')
            ->get()
            ->map(function ($lead) {
                return $this->mapDashboardCalendarItem([
                    'id'            => 'followup-'.$lead->id,
                    'type'          => 'Follow-up',
                    'source'        => $lead->source_name,
                    'title'         => $lead->title,
                    'person'        => $lead->person_name,
                    'city'          => $lead->person_city,
                    'state'         => $lead->person_state,
                    'country'       => $lead->person_country,
                    'timezone'      => $lead->person_timezone,
                    'fallback_meta' => $lead->organization_name ?: 'Lead follow-up',
                    'at'            => $lead->next_followup_date,
                    'url'           => lead_route_for_user('view', $lead->id),
                    'lead_url'      => lead_route_for_user('view', $lead->id),
                ], false);
            });

        $calendar = $todayFollowups
            ->sortBy('sort_at')
            ->values();

        $followupsCount = $todayFollowups->count();

        return [
            'summary' => [
                'meetings'  => 0,
                'followups' => (int) $followupsCount,
                'total'     => $calendar->count(),
            ],
            'today_calendar' => $calendar,
            'calendar_date' => $todayStart->toDateString(),
            'show_us_features' => false,
            'show_meetings' => false,
        ];
    }

    protected function dashboardCalendarRange(string $viewType, ?string $date): array
    {
        $selectedDate = $date
            ? Carbon::parse($date, config('app.timezone'))
            : Carbon::now(config('app.timezone'));

        if ($viewType === 'day') {
            return [
                $selectedDate->copy()->startOfDay(),
                $selectedDate->copy()->endOfDay(),
            ];
        }

        if ($viewType === 'month') {
            return [
                $selectedDate->copy()->startOfMonth()->startOfDay(),
                $selectedDate->copy()->endOfMonth()->endOfDay(),
            ];
        }

        return [
            $selectedDate->copy()->startOfWeek()->startOfDay(),
            $selectedDate->copy()->endOfWeek()->endOfDay(),
        ];
    }

    protected function dashboardCalendarMeetings(
        int $userId,
        Carbon $startDate,
        Carbon $endDate,
        bool $showUsFeatures,
    ) {
        $visibleUserIds = app(SourceAccessService::class)->getActiveRoleTeamUserIds();

        $query = DB::table('activities')
            ->leftJoin('activity_participants', 'activities.id', '=', 'activity_participants.activity_id')
            ->leftJoin('lead_activities', 'activities.id', '=', 'lead_activities.activity_id')
            ->leftJoin('leads', 'lead_activities.lead_id', '=', 'leads.id')
            ->leftJoin('lead_sources', 'leads.lead_source_id', '=', 'lead_sources.id')
            ->leftJoin('persons', 'leads.person_id', '=', 'persons.id')
            ->where('activities.type', 'meeting')
            ->where(function ($query) {
                $query
                    ->where('activities.is_done', 0)
                    ->orWhere(function ($attendedQuery) {
                        $attendedQuery
                            ->where('activities.is_done', 1)
                            ->where('activities.meeting_attended', 1);
                    });
            })
            ->where(function ($query) use ($startDate, $endDate) {
                $query
                    ->whereBetween('activities.schedule_from', [$startDate, $endDate])
                    ->orWhereBetween('activities.schedule_to', [$startDate, $endDate])
                    ->orWhere(function ($query) use ($startDate, $endDate) {
                        $query
                            ->where('activities.schedule_from', '<=', $startDate)
                            ->where('activities.schedule_to', '>=', $endDate);
                    });
            })
            ->where(function ($query) use ($userId) {
                $query
                    ->where('activities.user_id', $userId)
                    ->orWhere('activity_participants.user_id', $userId);
            });

        $this->applyVisibleLeadJoinScope($query);

        return $query
            ->select(
                'activities.id',
                'activities.title',
                'activities.comment',
                'activities.schedule_from',
                'activities.schedule_to',
                'activities.location',
                'activities.is_done',
                'activities.meeting_attended',
                'leads.id as lead_id',
                'leads.title as lead_title',
                'persons.name as person_name',
                'persons.city as person_city',
                'persons.state as person_state',
                'persons.country as person_country',
                'persons.timezone as person_timezone',
                'lead_sources.name as source_name'
            )
            ->orderBy('activities.schedule_from')
            ->get()
            ->unique('id')
            ->values()
            ->map(function ($activity) use ($showUsFeatures) {
                $leadUrl = $activity->lead_id ? lead_route_for_user('view', $activity->lead_id) : null;
                $startsAt = Carbon::parse($activity->schedule_from, config('app.timezone'));
                $endsAt = $activity->schedule_to
                    ? Carbon::parse($activity->schedule_to, config('app.timezone'))
                    : $startsAt->copy()->addHour();

                $item = $this->mapDashboardCalendarItem([
                    'id'            => 'meeting-'.$activity->id,
                    'type'          => 'Meeting',
                    'source'        => $activity->source_name,
                    'title'         => $activity->lead_title ?: ($activity->title ?: 'Meeting'),
                    'person'        => $activity->person_name,
                    'city'          => $activity->person_city,
                    'state'         => $activity->person_state,
                    'country'       => $activity->person_country,
                    'timezone'      => $activity->person_timezone,
                    'fallback_meta' => $activity->location ?: 'Scheduled meeting',
                    'at'            => $activity->schedule_from,
                    'url'           => route('admin.activities.edit', $activity->id),
                    'lead_url'      => $leadUrl,
                ], $showUsFeatures);

                return array_merge($item, [
                    'activity_id'       => $activity->id,
                    'lead_id'           => $activity->lead_id,
                    'lead_title'        => $activity->lead_title,
                    'description'       => str($activity->comment ?: $activity->location ?: '')->limit(120)->toString(),
                    'schedule_from'     => $startsAt->timezone(config('app.timezone'))->toIso8601String(),
                    'schedule_to'       => $endsAt->timezone(config('app.timezone'))->toIso8601String(),
                    'date'              => $startsAt->timezone(config('app.timezone'))->toDateString(),
                    'time_label'        => $startsAt->timezone(config('app.timezone'))->format('g:i A'),
                    'is_done'           => (bool) $activity->is_done,
                    'meeting_attended'  => (bool) $activity->meeting_attended,
                ]);
            });
    }

    protected function dashboardCalendarFollowups(
        int $userId,
        Carbon $startDate,
        Carbon $endDate,
        bool $showUsFeatures,
    ) {
        $sourceAccessService = app(SourceAccessService::class);
        $visibleUserIds = $sourceAccessService->getActiveRoleTeamUserIds();

        $query = DB::table('leads')
            ->leftJoin('persons', 'leads.person_id', '=', 'persons.id')
            ->leftJoin('organizations', 'persons.organization_id', '=', 'organizations.id')
            ->leftJoin('lead_sources', 'leads.lead_source_id', '=', 'lead_sources.id')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.archived_at')
            ->where('leads.user_id', $userId)
            ->whereNotNull('leads.next_followup_date')
            ->whereBetween('leads.next_followup_date', [$startDate, $endDate]);

        $sourceAccessService->applyLeadTableScope($query);

        return $query
            ->select(
                'leads.id',
                'leads.title',
                'leads.next_followup_date',
                'leads.followup_notes',
                'persons.name as person_name',
                'persons.city as person_city',
                'persons.state as person_state',
                'persons.country as person_country',
                'persons.timezone as person_timezone',
                'organizations.name as organization_name',
                'lead_sources.name as source_name'
            )
            ->orderBy('leads.next_followup_date')
            ->get()
            ->map(function ($lead) use ($showUsFeatures) {
                $leadUrl = lead_route_for_user('view', $lead->id);
                $startsAt = Carbon::parse($lead->next_followup_date, config('app.timezone'));

                $item = $this->mapDashboardCalendarItem([
                    'id'            => 'followup-'.$lead->id,
                    'type'          => 'Follow-up',
                    'source'        => $lead->source_name,
                    'title'         => $lead->title,
                    'person'        => $lead->person_name,
                    'city'          => $lead->person_city,
                    'state'         => $lead->person_state,
                    'country'       => $lead->person_country,
                    'timezone'      => $lead->person_timezone,
                    'fallback_meta' => $lead->organization_name ?: 'Lead follow-up',
                    'at'            => $lead->next_followup_date,
                    'url'           => $leadUrl,
                    'lead_url'      => $leadUrl,
                ], $showUsFeatures);

                return array_merge($item, [
                    'activity_id'   => null,
                    'lead_id'       => $lead->id,
                    'lead_title'    => $lead->title,
                    'description'   => str($lead->followup_notes ?: $lead->organization_name ?: '')->limit(120)->toString(),
                    'schedule_from' => $startsAt->timezone(config('app.timezone'))->toIso8601String(),
                    'schedule_to'   => null,
                    'date'          => $startsAt->timezone(config('app.timezone'))->toDateString(),
                    'time_label'    => $startsAt->timezone(config('app.timezone'))->format('g:i A'),
                ]);
            });
    }

    /**
     * Show all US state times.
     */
    public function usTimezones(): View
    {
        if (
            ! bouncer()->hasPermission('sdr_dashboard')
            && ! bouncer()->hasPermission('lead_clouser_dashboard')
        ) {
            abort(401);
        }

        return view('admin::dashboard.sdr.timezones')->with([
            'stateTimezones' => $this->usStateTimezoneService->allStates(),
        ]);
    }

    /**
     * Allow SDR/LGE dashboard API access when the user has either calling dashboard permission.
     */
    protected function ensureCallingDashboardAccess(): void
    {
        if (
            bouncer()->hasPermission('sdr_dashboard')
            || bouncer()->hasPermission('bde_dashboard')
            || bouncer()->hasPermission('lead_clouser_dashboard')
            || bouncer()->hasPermission('lge_dashboard')
            || bouncer()->hasPermission('data_scraper_dashboard')
            || bouncer()->hasPermission('job_applications_dashboard')
        ) {
            return;
        }

        abort(401);
    }

    protected function ensureDashboardCalendarAccess(): void
    {
        if ($this->canViewDashboardCalendar()) {
            return;
        }

        abort(403);
    }

    protected function canViewDashboardCalendar(): bool
    {
        return bouncer()->hasPermission('role_dashboard_calendar_view')
            || app(\Webkul\Lead\Services\DeveloperJobActivityService::class)->isDeveloper()
            || bouncer()->hasPermission('job_applications_today_calendar')
            || bouncer()->hasPermission('job_applications_calendar');
    }

    protected function abortUnlessDashboardRole(string $variant): void
    {
        if ($this->isActiveAdminUser()) {
            abort(403);
        }

        $sourceAccessService = app(SourceAccessService::class);

        $allowed = match ($variant) {
            'bde'          => $sourceAccessService->isBdeUser(),
            'sdr'          => $sourceAccessService->isSdrUser(),
            'lge'          => $sourceAccessService->isLgeUser(),
            'data_scraper' => $sourceAccessService->isDeDataScraperUser(),
            'lead_clouser' => $sourceAccessService->isLeadCloserUser(),
            'developer' => app(\Webkul\Lead\Services\DeveloperJobActivityService::class)->isDeveloper(),
            'lge_jobs' => bouncer()->hasPermission('job_applications'),
            default        => false,
        };

        if (! $allowed) {
            abort(403);
        }
    }

    protected function isActiveAdminUser(): bool
    {
        $role = app(ActiveRoleService::class)->getActiveRole(auth()->guard('user')->user());

        if (! $role) {
            return false;
        }

        $roleName = $this->normalizedRoleName((string) $role->name);

        return $role->permission_type === 'all'
            || in_array($roleName, ['admin', 'administrator', 'super admin'], true);
    }

    protected function normalizedRoleName(string $name): string
    {
        return mb_strtolower(trim(str_replace(['–', '—'], '-', $name)));
    }

    protected function isRoleName(string $actual, string $expected): bool
    {
        return preg_match('/^'.preg_quote($expected, '/').'$/u', $actual) === 1;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function mapDashboardCalendarItem(array $item, bool $showUsFeatures): array
    {
        $at = Carbon::parse($item['at']);
        $addressLabel = $this->formatPersonAddressLabel([
            'city'    => $item['city'] ?? null,
            'state'   => $item['state'] ?? null,
            'country' => $item['country'] ?? null,
        ]);

        $payload = [
            'id'                 => $item['id'],
            'type'               => $item['type'],
            'source'             => $item['source'],
            'source_group'       => $this->sourceGroup($item['source'] ?? null),
            'title'              => $item['title'],
            'person'             => $item['person'],
            'address'            => $addressLabel,
            'meta'               => $addressLabel ?: ($item['fallback_meta'] ?? ''),
            'sort_at'            => $at->timestamp,
            'url'                => $item['url'],
            'lead_url'           => $item['lead_url'] ?? null,
            'in_priority_window' => false,
            'priority_rank'      => 1,
            'us_sort_at'         => $at->timestamp,
            'time_us'            => null,
        ];

        if ($showUsFeatures) {
            $usTimezone = ($item['timezone'] ?? null)
                ?: $this->usStateTimezoneService->timezoneForState($item['state'] ?? null);
            $dual = $this->usStateTimezoneService->formatDualTime($item['at'], $usTimezone);
            $priority = $this->usStateTimezoneService->priorityWindowSortMeta($item['at'], $usTimezone);

            $payload['time'] = $dual['label'];
            $payload['time_local'] = $dual['local'];
            $payload['time_us'] = $dual['us'];
            $payload['in_priority_window'] = $priority['in_priority_window'];
            $payload['priority_rank'] = $priority['priority_rank'];
            $payload['us_sort_at'] = $priority['us_sort_at'];
        } else {
            $local = $at->timezone(config('app.timezone'))->format('g:i A');
            $payload['time'] = $local;
            $payload['time_local'] = $local;
        }

        return $payload;
    }

    protected function applyVisibleLeadJoinScope($query): void
    {
        if (app(SourceAccessService::class)->isAdmin()) {
            return;
        }

        $query->where(function ($query) {
            $query
                ->whereNull('leads.id')
                ->orWhereNull('leads.lead_disqualification_reason');
        });
    }

    protected function applyBdeWorkLeadScope($query, int $userId)
    {
        $visibleUserIds = app(SourceAccessService::class)->getActiveRoleTeamUserIds();

        return $query->where(function ($query) use ($visibleUserIds) {
            $query->whereIn('leads.user_id', $visibleUserIds);

            $this->applyBdeCreatedLeadOrScope($query, $visibleUserIds);

            if (Schema::hasTable('lead_forwards')) {
                $query->orWhereExists(function ($query) use ($visibleUserIds) {
                    $query
                        ->selectRaw('1')
                        ->from('lead_forwards')
                        ->whereColumn('lead_forwards.lead_id', 'leads.id')
                        ->whereIn('lead_forwards.from_user_id', $visibleUserIds);
                });
            }
        });
    }

    protected function applyBdeCreatedLeadScope($query, int $userId)
    {
        $visibleUserIds = app(SourceAccessService::class)->getActiveRoleTeamUserIds();

        return $query->where(function ($query) use ($visibleUserIds) {
            if (Schema::hasColumn('leads', 'created_by')) {
                $query->whereIn('leads.created_by', $visibleUserIds);

                return;
            }

            $query->whereIn('leads.user_id', $visibleUserIds);

            $this->applyBdeCreatedLeadOrScope($query, $visibleUserIds);
        });
    }

    /**
     * @param  array<int>  $visibleUserIds
     */
    protected function applyBdeCreatedLeadOrScope($query, array $visibleUserIds): void
    {
        if (Schema::hasColumn('leads', 'created_by')) {
            $query->orWhereIn('leads.created_by', $visibleUserIds);

            return;
        }

        $query->orWhereExists(function ($query) use ($visibleUserIds) {
            $query
                ->selectRaw('1')
                ->from('lead_activities')
                ->join('activities', 'activities.id', '=', 'lead_activities.activity_id')
                ->whereColumn('lead_activities.lead_id', 'leads.id')
                ->where('activities.type', 'system')
                ->where('activities.title', trans('admin::app.activities.created'))
                ->whereIn('activities.user_id', $visibleUserIds);
        });
    }

    protected function applyDataScraperWorkLeadScope($query, int $userId)
    {
        $visibleUserIds = app(SourceAccessService::class)->getActiveRoleTeamUserIds();

        return $query->where(function ($query) use ($visibleUserIds) {
            $query->whereIn('leads.lead_owner_id', $visibleUserIds);

            if (Schema::hasTable('lead_forwards')) {
                $query->orWhereExists(function ($query) use ($visibleUserIds) {
                    $query
                        ->selectRaw('1')
                        ->from('lead_forwards')
                        ->whereColumn('lead_forwards.lead_id', 'leads.id')
                        ->whereIn('lead_forwards.from_user_id', $visibleUserIds);
                });
            }
        });
    }

    protected function sourceGroup(?string $sourceName): string
    {
        // Warm Lead is a tag; "warm" leads are any source other than Cold Call.
        return strcasecmp((string) $sourceName, 'Cold Call') === 0
            ? 'cold'
            : 'warm';
    }

    protected function dashboardActivityTypeLabel(?string $type): string
    {
        return match ($type) {
            'meeting' => 'Meeting',
            'call'    => 'Call',
            'note'    => 'Note',
            'file'    => 'File',
            default   => 'Activity',
        };
    }

    /**
     * Build a compact US address label (city, state) for dashboard rows.
     */
    protected function formatPersonAddressLabel(mixed $address): ?string
    {
        if (is_string($address)) {
            $decoded = json_decode($address, true);
            $address = json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }

        if (! is_array($address)) {
            return null;
        }

        $parts = array_filter([
            trim((string) ($address['city'] ?? '')),
            trim((string) ($address['state'] ?? '')),
        ]);

        if (empty($parts)) {
            return null;
        }

        $label = implode(', ', $parts);

        $country = strtoupper(trim((string) ($address['country'] ?? '')));

        if ($country !== '' && ! in_array($country, ['US', 'USA', 'UNITED STATES'], true)) {
            $label .= ' · '.$country;
        }

        return $label;
    }

    protected function periodRange(string $period, ?string $startDate = null, ?string $endDate = null): array
    {
        if ($startDate || $endDate) {
            $start = $startDate
                ? Carbon::parse($startDate)->startOfDay()
                : Carbon::now()->startOfDay();

            $end = $endDate
                ? Carbon::parse($endDate)->endOfDay()
                : Carbon::parse($start)->endOfDay();

            return [$start, $end];
        }

        return match ($period) {
            'week'  => [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()],
            'month' => [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()],
            default => [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()],
        };
    }

}
