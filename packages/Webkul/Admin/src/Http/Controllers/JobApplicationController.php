<?php

namespace Webkul\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Webkul\Lead\Models\DeveloperJobActivityEvent;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Repositories\JobApplicationRepository;
use Webkul\Lead\Services\JobApplicationService;
use Webkul\Lead\Services\JobApplicationAccessService;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\Lead\Models\JobApplicationFollowUp;
use Webkul\Lead\Repositories\JobSourceRepository;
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
        protected JobSourceRepository $jobSources,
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
            'showJobTeamPerformance' => $this->accessService->canViewTeamPerformance(),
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
        $query = $this->accessService->applyTeamWorkloadFilter($this->applications->query())->with(['developerActivities.developer']);
        if ($search = trim((string) request('search'))) {
            $query->where(fn ($q) => $q->where('company_name', 'like', "%{$search}%")->orWhere('position', 'like', "%{$search}%")->orWhere('job_id', 'like', "%{$search}%"));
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
        $developers = $this->developerAccounts();

        if ($viewType === 'kanban') {
            foreach (JobApplication::BUCKETS as $bucket) {
                $records = (clone $query)
                    ->withPendingFollowUpId()
                    ->where('bucket', $bucket)
                    ->orderByRaw(\Webkul\Lead\Services\RecordRecency::jobs().' DESC')
                    ->orderByDesc('job_applications.id')
                    ->limit(251)
                    ->get();
                $kanbanHasMore[$bucket] = $records->count() > 250;
                // A calendar date is not an instant: keep it as ISO date-only for the card.
                $kanbanApplications[$bucket] = $records->take(250)->values()->map(fn (JobApplication $application) => array_replace(
                    $application->toArray(),
                    [
                        'application_date' => $application->application_date?->toDateString(),
                        'preferred_developer_id' => $this->preferredDeveloperId($application, $developers),
                    ]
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
            'defaultDeveloperId' => auth()->guard('user')->user()->default_job_developer_id,
            'developers' => $developers,
            'canManageJobSources' => $this->accessService->canManageJobSources(),
            'canViewTeamPerformance' => $this->accessService->canViewTeamPerformance(),
            'teamPerformanceMembers' => $this->accessService->canViewTeamPerformance()
                ? User::query()->whereIn('id', $this->accessService->teamPerformanceMemberIds())->orderBy('name')->get(['id','name','status'])
                : collect(),
        ]);
    }

    public function create(): View
    {
        $this->authorizePermission('job_applications.create');

        $developers = $this->developerAccounts();
        $default = $this->defaultDeveloperAccount($developers);

        return view('admin::job-applications.form', [
            'application' => null,
            'users' => $this->assignableUsers(),
            'developers' => $developers,
            'defaultDeveloperId' => $default?->id,
            'defaultDeveloperProfile' => $default?->name,
            'jobSources' => $this->jobSourceOptions(),
        ]);
    }

    public function storeJobSource(): JsonResponse
    {
        abort_unless(
            bouncer()->hasPermission('job_applications.create') || bouncer()->hasPermission('job_applications.edit'),
            403
        );

        request()->merge(['name' => is_string(request('name')) ? trim(request('name')) : request('name')]);
        request()->merge(['prefix' => \Webkul\Lead\Services\JobIdentifierService::normalize(request('prefix'))]);
        $data = request()->validate([
            'prefix' => \Webkul\Lead\Services\JobIdentifierService::sourceRules(),
            'name' => ['required', 'string', 'max:255', Rule::unique('job_sources', 'name')],
        ]);

        $sortOrder = ((int) DB::table('job_sources')->max('sort_order')) + 1;

        try {
            $jobSource = $this->jobSources->create([
                'name'       => trim($data['name']),
                'prefix' => $data['prefix'],
                'sort_order' => $sortOrder,
                'is_show'    => false,
                'proposed_by' => auth()->guard('user')->id(),
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
            $field = str_contains($exception->getMessage(), 'job_sources_prefix_unique') ? 'prefix' : 'name';
            throw \Illuminate\Validation\ValidationException::withMessages([$field => 'This job source '.$field.' is already in use.']);
        }

        return response()->json([
            'data'    => $jobSource,
            'message' => 'Job source registered. It will appear in the dropdown once approved by your Team Lead.',
        ]);
    }

    public function updateDefaultDeveloper(): RedirectResponse
    {
        $this->authorizePermission('job_applications.create');
        $data = $this->validateNullableInputs([
            'default_developer_id' => ['present', 'nullable', 'integer', 'min:1'],
        ]);

        $developerId = $data['default_developer_id'];
        if ($developerId !== null && ! $this->developerActivities->developerUsers()->whereKey($developerId)->exists()) {
            throw ValidationException::withMessages(['default_developer_id' => 'Select an active Developer account.']);
        }

        $user = auth()->guard('user')->user();
        $user->default_job_developer_id = $developerId;
        $user->save();

        return redirect()->route('admin.job_applications.index', [
            'view_type' => request('view_type') === 'kanban' ? 'kanban' : 'table',
        ])->with('success', $developerId === null ? 'Default developer cleared.' : 'Default developer saved.');
    }

    public function store(): RedirectResponse
    {
        $this->authorizePermission('job_applications.create');
        $data = $this->validated();

        // An explicit blank or different selection overrides the personal default.
        if (! array_key_exists('developer_profile', $data) && ! array_key_exists('developer_profile_user_id', $data)) {
            $default = $this->defaultDeveloperAccount($this->developerAccounts());
            $data['developer_profile'] = $default?->name;
            $data['developer_profile_user_id'] = $default?->id;
        }

        $application = $this->service->create($data, (int) auth()->id());

        return redirect()->route('admin.job_applications.show', $application->id)->with('success', 'Job application created.');
    }

    public function show(int $id): View
    {
        $this->authorizePermission('job_applications.view');

        $application = $this->applications->findOrFail($id);
        $developers = $this->developerAccounts();

        return view('admin::job-applications.show', [
            'application' => $application->load('followUps.creator', 'followUps.completer'),
            'developerActivities' => DeveloperJobActivity::query()->with(['developer', 'creator', 'completer', 'events.actor'])
                ->where('job_application_id', $application->id)->latest()->get(),
            'developers' => $developers,
            'preferredDeveloperId' => $this->preferredDeveloperId($application, $developers),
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

        $application = $this->applications->findOrFail($id);
        $developers = $this->developerAccounts();

        return view('admin::job-applications.form', [
            'application' => $application,
            'users' => $this->assignableUsers(),
            'developers' => $developers,
            'preferredDeveloperId' => $this->preferredDeveloperId($application, $developers),
            'jobSources' => $this->jobSourceOptions($application),
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $this->authorizePermission('job_applications.edit');
        $application = $this->applications->findOrFail($id);
        $this->service->update($application, $this->validated($application), auth()->guard('user')->user());

        return redirect()->route('admin.job_applications.show', $id)->with('success', 'Job application updated.');
    }

    public function transition(int $id): RedirectResponse|JsonResponse
    {
        $this->authorizePermission('job_applications.edit');
        $application = $this->applications->findOrFail($id);
        $bucket = request()->validate(['bucket' => ['required', 'in:'.implode(',', JobApplication::BUCKETS)]])['bucket'];

        $rules = match ($bucket) {
            'new_application' => [],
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
                'offer_salary' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
                'offer_currency' => ['nullable', 'string', 'max:3'],
                'offer_date' => ['nullable', 'date'],
                'expected_joining_date' => ['nullable', 'date', 'after_or_equal:offer_date'],
            ],
            'lost' => [
                'loss_reason' => ['required', 'in:company_rejected,candidate_rejected,position_filled,budget_cancelled,better_offer,no_response,other'],
                'loss_notes' => ['nullable', 'string', 'max:10000'],
            ],
        };

        $data = $this->validateNullableInputs($rules);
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
                    'follow_up_mode' => $updated->follow_up_mode,
                    'follow_up_attempt' => (int) $updated->follow_up_attempt,
                    'next_follow_up_at' => $updated->next_follow_up_at?->toIso8601String(),
                    'pending_follow_up_id' => $updated->followUps->firstWhere('status', 'pending')?->id,
                ],
            ]);
        }

        return redirect()->route('admin.job_applications.show', $updated->id)->with('success', 'Application moved successfully.');
    }

    public function completeFollowUp(int $id, int $followUpId): RedirectResponse|JsonResponse
    {
        $this->authorizePermission('job_applications.edit');
        $application = $this->applications->findOrFail($id);
        $followUp = JobApplicationFollowUp::query()
            ->where('job_application_id', $application->id)
            ->findOrFail($followUpId);
        $data = request()->validate([
            'notes' => ['nullable', 'string', 'max:10000'],
            'next_follow_up_at' => ['nullable', 'date', 'after:now'],
        ]);

        $completed = $this->service->completeFollowUp($followUp, $data, auth()->guard('user')->user());

        $updated = $completed->application;
        $message = $updated->next_follow_up_at
            ? 'Follow-up completed. Next follow-up scheduled.'
            : 'Follow-up completed. No further follow-up scheduled.';

        if (request()->expectsJson()) {
            return response()->json([
                'message' => $message,
                'application' => [
                    'id' => $updated->id,
                    'follow_up_attempt' => (int) $updated->follow_up_attempt,
                    'next_follow_up_at' => $updated->next_follow_up_at?->toIso8601String(),
                    'pending_follow_up_id' => $updated->pending_follow_up_id,
                ],
            ]);
        }

        return back()->with('success', $message);
    }

    protected function validated(?JobApplication $application = null): array
    {
        $developers = $this->developerAccounts();
        $profiles = $developers->pluck('name');
        $profileIds = $developers->pluck('id');
        // The special zero option preserves a historical or unavailable profile on edit.
        if (filled($application?->developer_profile)) {
            $profiles->push($application->developer_profile);
            $profileIds->push(0);
        }

        $rules = [
            'company_name' => ['required', 'string', 'max:255'],
            'position' => ['required', 'string', 'max:255'],
            'developer_profile' => ['nullable', 'string', 'max:255', Rule::in($profiles->unique()->all())],
            'developer_profile_user_id' => ['nullable', 'integer', Rule::in($profileIds->all())],
            'country' => ['nullable', 'string', 'max:255'],
            'application_date' => ['required', 'date'],
            'budget_min' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'budget_max' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'budget_currency' => ['nullable', 'string', 'max:3'],
            'job_description' => ['required_without:job_description_url', 'nullable', 'string'],
            'job_description_url' => ['required_without:job_description', 'nullable', 'url', 'max:2048'],
            'application_url' => ['nullable', 'url', 'max:2048'],
            'job_source_id' => [$application ? 'nullable' : 'required', 'integer', Rule::exists('job_sources', 'id')->where(fn ($query) => $this->jobSources->applySelectable($query, (int) auth()->guard('user')->id(), $application?->job_source_id))],
            'recruiter_name' => ['nullable', 'string', 'max:255'],
            'recruiter_email' => ['nullable', 'email', 'max:255'],
            'recruiter_phone' => ['nullable', 'string', 'max:64'],
            'remarks' => ['nullable', 'string'],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ];

        if (! $application) {
            request()->merge(['external_job_id' => \Webkul\Lead\Services\JobIdentifierService::normalize(request('external_job_id'))]);
            $rules['external_job_id'] = ['required', 'string', 'max:80', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D'];
        }

        $data = $this->validateNullableInputs($rules, [
            'developer_profile.in' => 'Select an active Developer account.',
            'developer_profile_user_id.in' => 'Select an active Developer account.',
            'job_description.required_without' => 'Enter a job description link or job description details.',
            'job_description_url.required_without' => 'Enter a job description link or job description details.',
        ]);

        $data = $this->normalizeDeveloperProfile($data, $application, $developers);

        $budgetMin = array_key_exists('budget_min', $data) ? $data['budget_min'] : $application?->budget_min;
        $budgetMax = array_key_exists('budget_max', $data) ? $data['budget_max'] : $application?->budget_max;

        if ($budgetMin !== null && $budgetMax !== null && (float) $budgetMax < (float) $budgetMin) {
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

    protected function jobSourceOptions(?JobApplication $application = null): array
    {
        $options = collect($this->jobSources->getDropdownOptions(false));
        $selectedId = old('job_source_id') ?: $application?->job_source_id;

        if ($selectedId && ! $options->contains('id', (int) $selectedId)) {
            $selected = $this->jobSources->applySelectable(\Webkul\Lead\Models\JobSource::query(), (int) auth()->guard('user')->id(), $application?->job_source_id)->find((int) $selectedId);
            if ($selected) {
                $options->push([
                    'id'      => (int) $selected->id,
                    'name'    => $selected->name,
                    'prefix'  => $selected->prefix,
                    'is_show' => (bool) $selected->is_show,
                ]);
            }
        }

        return $options->values()->all();
    }

    /**
     * HTML forms submit blank strings; this CRM intentionally has no global
     * ConvertEmptyStringsToNull middleware. Normalize declared nullable inputs
     * only, preserving omitted fields and actual zero values.
     */
    protected function validateNullableInputs(array $rules, array $messages = []): array
    {
        $request = request();
        $emptyFields = [];

        foreach ($rules as $field => $fieldRules) {
            if (in_array('nullable', $fieldRules, true)) {
                $value = $request->input($field);

                if (is_string($value) && trim($value) === '') {
                    $emptyFields[$field] = null;
                }
            }
        }

        $request->merge($emptyFields);

        return $request->validate($rules, $messages);
    }

    protected function authorizePermission(string $permission): void
    {
        abort_unless(bouncer()->hasPermission($permission), 403);
    }

    protected function defaultDeveloperAccount(Collection $developers): ?User
    {
        $id = auth()->guard('user')->user()->default_job_developer_id;

        return $id ? $developers->firstWhere('id', $id) : null;
    }

    protected function developerAccounts(): Collection
    {
        return $this->developerActivities->developerUsers()
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->get(['users.id', 'users.name', 'users.job_developer_prefix']);
    }

    /** Respect the linked account, otherwise use a unique exact legacy name match. */
    protected function preferredDeveloperId(JobApplication $application, Collection $developers): ?int
    {
        if ($application->developer_profile_user_id !== null) {
            return $developers->firstWhere('id', $application->developer_profile_user_id)?->id;
        }

        if (! filled($application->developer_profile)) {
            return null;
        }

        $matches = $developers->filter(fn (User $developer) => $developer->name === $application->developer_profile);

        return $matches->count() === 1 ? $matches->first()->id : null;
    }

    protected function normalizeDeveloperProfile(array $data, ?JobApplication $application, Collection $developers): array
    {
        if (array_key_exists('developer_profile_user_id', $data)) {
            $id = $data['developer_profile_user_id'];
            if ($id !== null && (int) $id === 0) {
                // Preserve the saved name and any existing account link.
                unset($data['developer_profile_user_id'], $data['developer_profile']);

                return $data;
            }

            $developer = $id === null ? null : $developers->firstWhere('id', $id);
            $data['developer_profile_user_id'] = $developer?->id;
            $data['developer_profile'] = $developer?->name;

            return $data;
        }

        // Older clients submit the name. Preserve existing legacy values; link new unique matches.
        if (array_key_exists('developer_profile', $data)) {
            $name = $data['developer_profile'];
            if ($name === null) {
                $data['developer_profile_user_id'] = null;
            } elseif ($application && $name === $application->developer_profile) {
                return $data;
            } else {
                $matches = $developers->filter(fn (User $developer) => $developer->name === $name);
                if ($matches->count() !== 1) {
                    throw ValidationException::withMessages(['developer_profile' => 'Select a specific active Developer account.']);
                }
                $data['developer_profile_user_id'] = $matches->first()->id;
            }
        }

        return $data;
    }

    protected function assignableUsers()
    {
        $visibleUserIds = $this->accessService->visibleUserIds();

        return $this->accessService->isAdministrator()
            ? User::query()->where('status', 1)->orderBy('name')->get(['id', 'name'])
            : User::query()->whereIn('id', $visibleUserIds)->where('status', 1)->orderBy('name')->get(['id', 'name']);
    }
}
