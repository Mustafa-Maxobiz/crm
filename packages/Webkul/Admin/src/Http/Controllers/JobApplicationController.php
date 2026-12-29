<?php

namespace Webkul\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Lead\Models\DeveloperJobActivityEvent;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Repositories\JobApplicationRepository;
use Webkul\Lead\Services\JobApplicationService;
use Webkul\Lead\Services\JobApplicationAccessService;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\Lead\Models\JobApplicationFollowUp;
use Webkul\Lead\Services\DeveloperJobActivityService;
use Webkul\User\Models\User;
use Webkul\Admin\DataGrids\JobApplication\JobApplicationDataGrid;

class JobApplicationController extends Controller
{
    public function __construct(
        protected JobApplicationRepository $applications,
        protected JobApplicationService $service,
        protected JobApplicationAccessService $accessService,
        protected DeveloperJobActivityService $developerActivities,
    ) {}

    public function dashboard(): View
    {
        $this->authorizePermission('job_applications_dashboard');

        return view('admin::dashboard.sdr.index', [
            'stateTimezones' => [],
            'dashboardTitle' => 'LGE Jobs Dashboard',
            'showUsFeatures' => false,
            'dashboardVariant' => 'lge_jobs',
            'showMeetings' => true,
            'showDashboardCalendar' => false,
        ]);
    }

    public function calendar(Request $request): View
    {
        $this->authorizePermission('job_applications_calendar');
        $date = $request->date('date') ?? now(config('app.timezone'));

        return view('admin::job-applications.calendar', [
            'calendarTitle' => 'Job Applications Calendar',
            'calendarSubtitle' => 'All interviews and assessment deadlines across your visible applications.',
            'defaultView' => in_array($request->query('view'), ['day', 'week', 'month'], true) ? $request->query('view') : 'week',
            'selectedDate' => $date->toDateString(),
            'backRoute' => 'admin.job_applications.dashboard',
        ]);
    }

    /** Scope activity events to applications visible to the active LGE Jobs role. */
    protected function visibleActivityQuery()
    {
        return \Webkul\Lead\Models\DeveloperJobActivity::query()
            ->whereIn('job_application_id', $this->applications->query()->select('job_applications.id'));
    }

    protected function applyVisibleApplicationsToActivityQuery($query): void
    {
        $query->whereIn('job_application_id', $this->applications->query()->select('job_applications.id'));
    }

    public function index(): View|\Illuminate\Http\JsonResponse
    {
        $this->authorizePermission('job_applications');
        $pipelineData = request()->ajax()
            && request()->boolean('pipeline_data')
            && request('view_type') === 'kanban';
        if (request()->ajax() && ! $pipelineData) {
            return datagrid(JobApplicationDataGrid::class)->process();
        }
        $query = $this->applications->query()->with(['developerActivities.developer']);
        if ($search = trim((string) request('search'))) {
            $query->where(fn ($q) => $q->where('company_name', 'like', "%{$search}%")->orWhere('position', 'like', "%{$search}%"));
        }
        if (request()->filled('bucket') && in_array(request('bucket'), JobApplication::BUCKETS, true)) {
            $query->where('bucket', request('bucket'));
        }
        foreach (['company_name', 'position', 'developer_profile', 'country'] as $field) {
            if ($value = trim((string) request($field))) {
                $query->where($field, 'like', '%'.$value.'%');
            }
        }
        foreach (['creator_id', 'assigned_user_id'] as $field) {
            if (request()->filled($field)) {
                $query->where($field, (int) request($field));
            }
        }
        if (request()->filled('application_date')) {
            $query->whereDate('application_date', request('application_date'));
        }

        $viewType = request('view_type', 'table') === 'kanban' ? 'kanban' : 'table';
        $kanbanApplications = [];
        $kanbanHasMore = [];

        if ($viewType === 'kanban') {
            foreach (JobApplication::BUCKETS as $bucket) {
                $records = (clone $query)
                    ->where('bucket', $bucket)
                    ->orderByRaw(\Webkul\Lead\Services\RecordRecency::jobs().' DESC')
                    ->orderByDesc('job_applications.id')
                    ->limit(251)
                    ->get();
                $kanbanHasMore[$bucket] = $records->count() > 250;
                // A calendar date is not an instant: keep it as ISO date-only for the card.
                $kanbanApplications[$bucket] = $records->take(250)->values()->map(fn (JobApplication $application) => array_replace(
                    $application->toArray(),
                    ['application_date' => $application->application_date?->toDateString()]
                ));
            }
        }

        if ($pipelineData) {
            return response()->json(['buckets' => $kanbanApplications, 'has_more' => $kanbanHasMore]);
        }

        $visibleUserIds = $this->accessService->visibleUserIds();
        $users = $this->accessService->isAdministrator()
            ? User::query()->where('status', 1)->orderBy('name')->get(['id', 'name'])
            : User::query()->whereIn('id', $visibleUserIds)->where('status', 1)->orderBy('name')->get(['id', 'name']);

        return view('admin::job-applications.index', [
            'applications' => $query->orderByRaw(\Webkul\Lead\Services\RecordRecency::jobs().' DESC')->orderByDesc('job_applications.id')->paginate(max(10, min(100, (int) request('per_page', 25))))->withQueryString(),
            'users' => $users,
            'viewType' => $viewType,
            'buckets' => JobApplication::BUCKETS,
            'kanbanApplications' => $kanbanApplications,
            'kanbanHasMore' => $kanbanHasMore,
            'developers' => $this->developerActivities->developerUsers()->orderBy('name')->get(['users.id', 'users.name']),
        ]);
    }

    public function create(): View
    {
        $this->authorizePermission('job_applications.create');

        return view('admin::job-applications.form', [
            'application' => null,
            'users' => $this->assignableUsers(),
        ]);
    }

    public function store(): RedirectResponse
    {
        $this->authorizePermission('job_applications.create');
        $application = $this->service->create($this->validated(), (int) auth()->id());

        return redirect()->route('admin.job_applications.show', $application->id)->with('success', 'Job application created.');
    }

    public function show(int $id): View
    {
        $this->authorizePermission('job_applications.view');

        $application = $this->applications->findOrFail($id);

        return view('admin::job-applications.show', [
            'application' => $application->load('followUps.creator', 'followUps.completer'),
            'developerActivities' => DeveloperJobActivity::query()->with(['developer', 'creator', 'completer', 'events.actor'])
                ->where('job_application_id', $application->id)->latest()->get(),
            'developers' => $this->developerActivities->developerUsers()->orderBy('name')->get(['users.id', 'users.name']),
            'followUpNotifications' => \Webkul\Lead\Models\JobApplicationNotification::query()
                ->where('job_application_id', $application->id)
                ->where('recipient_user_id', auth()->guard('user')->id())
                ->latest()->limit(20)->get(),
            'developerNotifications' => app(\Webkul\Lead\Services\DeveloperJobActivityService::class)
                ->notificationsForDeveloper((int) auth()->guard('user')->id(), 100)
                ->whereIn('developer_job_activity_id', DeveloperJobActivity::query()
                    ->where('job_application_id', $application->id)->pluck('id')),
        ]);
    }

    public function edit(int $id): View
    {
        $this->authorizePermission('job_applications.edit');

        return view('admin::job-applications.form', [
            'application' => $this->applications->findOrFail($id),
            'users' => $this->assignableUsers(),
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $this->authorizePermission('job_applications.edit');
        $application = $this->applications->findOrFail($id);
        $this->service->update($application, $this->validated(true));

        return redirect()->route('admin.job_applications.show', $id)->with('success', 'Job application updated.');
    }

    public function transition(int $id): RedirectResponse|JsonResponse
    {
        $this->authorizePermission('job_applications.edit');
        $application = $this->applications->findOrFail($id);
        $bucket = request()->validate(['bucket' => ['required', 'in:follow_up,interview,assessment,won,lost']])['bucket'];

        $rules = match ($bucket) {
            'follow_up' => [
                'follow_up_mode' => ['required', 'in:auto,manual'],
                'next_follow_up_at' => ['required_if:follow_up_mode,manual', 'nullable', 'date', 'after:now'],
            ],
            'interview' => [
                'activity_title' => ['required', 'string', 'max:255'],
                'assigned_developer_id' => ['required', 'integer', 'exists:users,id'],
                'scheduled_start' => ['required', 'date', 'after:now'],
                'scheduled_end' => ['required', 'date', 'after:scheduled_start'],
                'meeting_location' => ['required_without:meeting_url', 'nullable', 'string', 'max:255'],
                'meeting_url' => ['required_without:meeting_location', 'nullable', 'url', 'max:2048'],
                'instructions' => ['nullable', 'string', 'max:10000'],
            ],
            'assessment' => [
                'activity_title' => ['required', 'string', 'max:255'],
                'assigned_developer_id' => ['required', 'integer', 'exists:users,id'],
                'assessment_url' => ['required', 'url', 'max:2048'],
                'deadline' => ['required', 'date', 'after:now'],
                'instructions' => ['nullable', 'string', 'max:10000'],
            ],
            'won' => [
                'offer_salary' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
                'offer_currency' => ['nullable', 'string', 'max:3'],
                'offer_date' => ['nullable', 'date'],
                'expected_joining_date' => ['nullable', 'date', 'after_or_equal:offer_date'],
            ],
            'lost' => [
                'loss_reason' => ['required', 'in:company_rejected,candidate_rejected,position_filled,budget_cancelled,better_offer,no_response,other'],
                'loss_notes' => ['nullable', 'string', 'max:10000'],
            ],
        };

        $data = request()->validate($rules);
        if (isset($data['assigned_developer_id'])) {
            abort_unless(
                $this->developerActivities->developerUsers()->whereKey((int) $data['assigned_developer_id'])->exists(),
                422,
                'Select an active Developer account.'
            );
        }

        $updated = $this->service->transition($application, $bucket, $data, auth()->guard('user')->user());

        if (request()->expectsJson()) {
            return response()->json([
                'message' => 'Application moved to '.$bucket.'.',
                'application' => [
                    'id' => $updated->id,
                    'bucket' => $updated->bucket,
                    'follow_up_attempt' => $updated->follow_up_attempt,
                    'next_follow_up_at' => $updated->next_follow_up_at?->toIso8601String(),
                ],
            ]);
        }

        return redirect()->route('admin.job_applications.show', $updated->id)->with('success', 'Application moved successfully.');
    }

    public function completeFollowUp(int $id, int $followUpId): RedirectResponse
    {
        $this->authorizePermission('job_applications.edit');
        $application = $this->applications->findOrFail($id);
        $followUp = JobApplicationFollowUp::query()
            ->where('job_application_id', $application->id)
            ->findOrFail($followUpId);
        $data = request()->validate(['notes' => ['nullable', 'string', 'max:10000']]);

        $this->service->completeFollowUp($followUp, $data, auth()->guard('user')->user());

        return back()->with('success', 'Follow-up completed and next follow-up scheduled when applicable.');
    }

    protected function validated(bool $editing = false): array
    {
        $rules = [
            'company_name' => ['required', 'string', 'max:255'],
            'position' => ['required', 'string', 'max:255'],
            'developer_profile' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'application_date' => ['required', 'date'],
            'budget_min' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'budget_max' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'budget_currency' => ['nullable', 'string', 'max:3'],
            'job_description' => ['nullable', 'string'],
            'job_description_url' => ['nullable', 'url', 'max:2048'],
            'application_url' => ['nullable', 'url', 'max:2048'],
            'recruiter_name' => ['nullable', 'string', 'max:255'],
            'recruiter_email' => ['nullable', 'email', 'max:255'],
            'recruiter_phone' => ['nullable', 'string', 'max:64'],
            'remarks' => ['nullable', 'string'],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ];

        if (! $editing) {
            $rules['follow_up_mode'] = ['required', 'in:auto,manual'];
            $rules['next_follow_up_at'] = ['required_if:follow_up_mode,manual', 'nullable', 'date', 'after:now'];
        }

        $data = request()->validate($rules);

        if (
            isset($data['budget_min'], $data['budget_max'])
            && (float) $data['budget_max'] < (float) $data['budget_min']
        ) {
            throw ValidationException::withMessages([
                'budget_max' => 'Maximum budget must be greater than or equal to minimum budget.',
            ]);
        }

        if (array_key_exists('budget_currency', $data)) {
            $currency = strtoupper(trim((string) ($data['budget_currency'] ?? '')));
            $data['budget_currency'] = $currency !== '' ? $currency : null;
        }

        if (isset($data['assigned_user_id'])) {
            abort_unless($this->accessService->canAssignTo((int) $data['assigned_user_id']), 403);
        }

        return $data;
    }

    protected function authorizePermission(string $permission): void
    {
        abort_unless(bouncer()->hasPermission($permission), 403);
    }

    protected function assignableUsers()
    {
        $visibleUserIds = $this->accessService->visibleUserIds();

        return $this->accessService->isAdministrator()
            ? User::query()->where('status', 1)->orderBy('name')->get(['id', 'name'])
            : User::query()->whereIn('id', $visibleUserIds)->where('status', 1)->orderBy('name')->get(['id', 'name']);
    }
}
