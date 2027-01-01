<?php

namespace Webkul\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Repositories\JobApplicationRepository;
use Webkul\Lead\Services\DeveloperJobActivityService;

class DeveloperJobActivityController extends Controller
{
    public function __construct(
        protected DeveloperJobActivityService $activities,
        protected JobApplicationRepository $applications,
    ) {}

    public function store(int $applicationId): RedirectResponse
    {
        $application = $this->applications->findOrFail($applicationId);
        abort_unless($this->activities->canManageApplications(), 403);
        $type = request()->validate(['type' => ['required', 'in:interview,assessment']])['type'];
        $data = request()->validate($this->activityRules($type)) + ['type' => $type];
        $this->activities->create($application, $data, auth()->guard('user')->user());

        return back()->with('success', 'Developer activity assigned.');
    }

    public function update(int $applicationId, int $activityId): RedirectResponse
    {
        $application = $this->applications->findOrFail($applicationId);
        $activity = DeveloperJobActivity::query()->where('job_application_id', $application->id)->findOrFail($activityId);
        abort_unless($this->activities->canManageApplications(), 403);
        $data = request()->validate($this->activityRules($activity->type));
        $this->activities->update($activity, $data, auth()->guard('user')->user());

        return back()->with('success', 'Developer activity updated.');
    }

    private function activityRules(string $type): array
    {
        $common = [
            'title' => ['required', 'string', 'max:255'],
            'assigned_developer_id' => ['required', 'integer', 'exists:users,id'],
            'instructions' => ['nullable', 'string'],
        ];

        return $common + match ($type) {
            'interview' => [
                'scheduled_start' => ['required', 'date'],
                'scheduled_end' => ['required', 'date', 'after:scheduled_start'],
                'meeting_location' => ['required_without:meeting_url', 'nullable', 'string', 'max:255'],
                'meeting_url' => ['required_without:meeting_location', 'nullable', 'url', 'max:2048'],
            ],
            'assessment' => [
                'assessment_url' => ['required', 'url', 'max:2048'],
                'deadline' => ['required', 'date'],
            ],
        };
    }

    public function cancel(int $applicationId, int $activityId): RedirectResponse
    {
        $application = $this->applications->findOrFail($applicationId);
        $activity = DeveloperJobActivity::query()->where('job_application_id', $application->id)->findOrFail($activityId);
        $this->activities->cancel($activity, auth()->guard('user')->user());

        return back()->with('success', 'Developer activity cancelled.');
    }

    public function dashboard(): View
    {
        $this->requireDeveloper();
        $userId = auth()->guard('user')->id();
        $todayStart = now(config('app.timezone'))->startOfDay();
        $todayEnd = $todayStart->copy()->endOfDay();
        $filters = request()->validate([
            'period' => ['nullable', 'in:today,week,month,custom'],
            'date_from' => ['nullable', 'required_if:period,custom', 'date'],
            'date_to' => ['nullable', 'required_if:period,custom', 'date', 'after_or_equal:date_from'],
        ]);
        $period = $filters['period'] ?? 'today';
        $rangeStart = match ($period) {
            'week' => now(config('app.timezone'))->startOfWeek(),
            'month' => now(config('app.timezone'))->startOfMonth(),
            'custom' => Carbon::parse($filters['date_from'], config('app.timezone'))->startOfDay(),
            default => $todayStart->copy(),
        };
        $rangeEnd = match ($period) {
            'week' => now(config('app.timezone'))->endOfWeek(),
            'month' => now(config('app.timezone'))->endOfMonth(),
            'custom' => Carbon::parse($filters['date_to'], config('app.timezone'))->endOfDay(),
            default => $todayEnd->copy(),
        };
        $base = DeveloperJobActivity::query()->where('assigned_developer_id', $userId);
        $rangeBase = (clone $base)->where(function ($query) use ($rangeStart, $rangeEnd) {
            $query->whereBetween('scheduled_start', [$rangeStart, $rangeEnd])
                ->orWhereBetween('deadline', [$rangeStart, $rangeEnd])
                ->orWhereBetween('completed_at', [$rangeStart, $rangeEnd]);
        });
        $metrics = [
            'interviews_today' => (clone $base)->where('type', 'interview')->whereBetween('scheduled_start', [$todayStart, $todayEnd])->count(),
            'interviews_completed_today' => (clone $base)->where('type', 'interview')->where('status', 'completed')->whereBetween('completed_at', [$todayStart, $todayEnd])->count(),
            'pending_interviews_today' => (clone $base)->where('type', 'interview')->where('status', 'scheduled')->whereBetween('scheduled_start', [$todayStart, $todayEnd])->count(),
            'assessments_due_today' => (clone $base)->where('type', 'assessment')->whereIn('status', ['scheduled', 'in_progress'])->whereDate('deadline', $todayStart->toDateString())->count(),
            'assessments_completed_today' => (clone $base)->where('type', 'assessment')->where('status', 'completed')->whereBetween('completed_at', [$todayStart, $todayEnd])->count(),
            'overdue_assessments' => (clone $rangeBase)->where('type', 'assessment')->whereIn('status', ['scheduled', 'in_progress'])->where('deadline', '<', now(config('app.timezone')))->count(),
            'interviews_assigned' => (clone $rangeBase)->where('type', 'interview')->count(),
            'interviews_completed' => (clone $rangeBase)->where('type', 'interview')->where('status', 'completed')->count(),
            'assessments_assigned' => (clone $rangeBase)->where('type', 'assessment')->count(),
            'assessments_completed' => (clone $rangeBase)->where('type', 'assessment')->where('status', 'completed')->count(),
            'applications_worked' => (clone $rangeBase)->where('status', 'completed')->distinct('job_application_id')->count('job_application_id'),
        ];
        $outcomes = JobApplication::query()->whereIn('bucket', ['won', 'lost'])->whereIn('id', (clone $rangeBase)->where('status', 'completed')->select('job_application_id'))
            ->selectRaw("COUNT(DISTINCT CASE WHEN bucket = 'won' THEN id END) AS won, COUNT(DISTINCT CASE WHEN bucket = 'lost' THEN id END) AS lost")->first();
        $metrics['won_applications'] = (int) ($outcomes->won ?? 0);
        $metrics['lost_applications'] = (int) ($outcomes->lost ?? 0);
        $decisions = $metrics['won_applications'] + $metrics['lost_applications'];
        $metrics['win_ratio'] = $decisions ? round($metrics['won_applications'] * 100 / $decisions, 1) : 0;
        $work = (clone $base)->with('application')->whereIn('status', ['scheduled', 'in_progress'])
            ->orderByRaw("CASE WHEN type = 'assessment' AND deadline < ? THEN 0 ELSE 1 END", [now(config('app.timezone'))])
            ->orderByRaw('COALESCE(scheduled_start, deadline) ASC')->limit(100)->get();
        $todaySchedule = (clone $base)->with('application')
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->where(function ($query) use ($todayStart, $todayEnd) {
                $query->where(function ($overdue) {
                    $overdue->where(function ($interview) {
                        $interview->where('type', 'interview')
                            ->where(function ($due) {
                                $due->where('scheduled_end', '<', now(config('app.timezone')))
                                    ->orWhere(function ($missingEnd) {
                                        $missingEnd->whereNull('scheduled_end')
                                            ->where('scheduled_start', '<', now(config('app.timezone')));
                                    });
                            });
                    })->orWhere(function ($assessment) {
                        $assessment->where('type', 'assessment')
                            ->whereNotNull('deadline')
                            ->where('deadline', '<', now(config('app.timezone')));
                    });
                })->orWhere(function ($today) use ($todayStart, $todayEnd) {
                    $today->where(function ($interview) use ($todayStart, $todayEnd) {
                        $interview->where('type', 'interview')
                            ->whereBetween('scheduled_start', [$todayStart, $todayEnd]);
                    })->orWhere(function ($assessment) use ($todayStart, $todayEnd) {
                        $assessment->where('type', 'assessment')
                            ->whereBetween('deadline', [$todayStart, $todayEnd]);
                    });
                });
            })
            ->orderByRaw("CASE
                WHEN type = 'interview' AND COALESCE(scheduled_end, scheduled_start) < ? THEN 0
                WHEN type = 'assessment' AND deadline < ? THEN 0
                ELSE 1
            END ASC", [now(config('app.timezone')), now(config('app.timezone'))])
            ->orderByRaw("CASE WHEN type = 'interview' THEN COALESCE(scheduled_start, scheduled_end) ELSE deadline END ASC")
            ->limit(100)->get();
        $notifications = $this->activities->notificationsForDeveloper($userId, 10);

        return view('admin::developer.dashboard', ['metrics' => $metrics, 'work' => $work, 'todaySchedule' => $todaySchedule, 'notifications' => $notifications, 'period' => $period, 'dateFrom' => $period === 'custom' ? $rangeStart->toDateString() : null, 'dateTo' => $period === 'custom' ? $rangeEnd->toDateString() : null]);
    }

    public function calendar(Request $request): View
    {
        $this->requireDeveloper();
        $mode = in_array($request->query('mode'), ['day', 'week', 'month'], true) ? $request->query('mode') : 'week';
        $date = $request->date('date') ?? now(config('app.timezone'));
        $start = match ($mode) { 'day' => $date->copy()->startOfDay(), 'month' => $date->copy()->startOfMonth(), default => $date->copy()->startOfWeek() };
        $end = match ($mode) { 'day' => $date->copy()->endOfDay(), 'month' => $date->copy()->endOfMonth(), default => $date->copy()->endOfWeek() };
        $items = $this->activities->visibleQuery()->where(function ($query) use ($start, $end) {
            $query->whereBetween('scheduled_start', [$start, $end])->orWhereBetween('deadline', [$start, $end])->orWhereBetween('completed_at', [$start, $end]);
        })->orderByRaw('COALESCE(scheduled_start, deadline)')->limit(500)->get();

        return view('admin::developer.calendar', compact('items', 'mode', 'date'));
    }

    public function work(): View
    {
        $this->requireDeveloper();
        $todayEnd = now(config('app.timezone'))->endOfDay();
        $items = $this->activities->visibleQuery()->whereIn('status', ['scheduled', 'in_progress'])
            ->where(function ($query) use ($todayEnd) {
                $query->where('scheduled_start', '<=', $todayEnd)->orWhere('deadline', '<=', $todayEnd);
            })
            ->orderByRaw("CASE WHEN type = 'assessment' AND deadline < ? THEN 0 ELSE 1 END", [now(config('app.timezone'))])
            ->orderByRaw('COALESCE(scheduled_start, deadline)')->paginate(50);

        return view('admin::developer.work', compact('items'));
    }

    public function activities(Request $request): View
    {
        $this->requireDeveloper();
        $user = auth()->guard('user')->user();
        $query = $this->activities->assignedActivitiesQuery($user);
        $filter = (string) $request->query('filter', 'all');
        $now = now(config('app.timezone'));
        $search = trim((string) $request->query('search'));
        $perPage = (int) $request->query('per_page', 20);
        $perPage = in_array($perPage, [10, 20, 50, 100], true) ? $perPage : 20;

        if ($filter === 'interviews' || $filter === 'assessments') {
            $query->where('type', $filter === 'interviews' ? 'interview' : 'assessment');
        } elseif ($filter === 'in_progress' || $filter === 'completed' || $filter === 'cancelled') {
            $query->where('status', $filter);
        } elseif ($filter === 'upcoming') {
            $query->where('status', 'scheduled')->where(fn ($q) => $q->where(function ($part) use ($now) {
                $part->where('type', 'interview')->where('scheduled_start', '>=', $now);
            })->orWhere(function ($part) use ($now) {
                $part->where('type', 'assessment')->where('deadline', '>=', $now);
            }));
        } elseif ($filter === 'overdue') {
            $query->whereIn('status', ['scheduled', 'in_progress'])->where(fn ($q) => $q->where(function ($part) use ($now) {
                $part->where('type', 'interview')->where('scheduled_start', '<', $now);
            })->orWhere(function ($part) use ($now) {
                $part->where('type', 'assessment')->where('deadline', '<', $now);
            }));
        } else {
            $filter = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%'.$search.'%')->orWhereHas('application', fn ($app) => $app
                    ->where('company_name', 'like', '%'.$search.'%')->orWhere('position', 'like', '%'.$search.'%'));
            });
        }

        $items = $query->orderByRaw("CASE WHEN status IN ('scheduled','in_progress') AND ((type = 'assessment' AND deadline < ?) OR (type = 'interview' AND scheduled_start < ?)) THEN 0 WHEN status = 'in_progress' THEN 1 ELSE 2 END", [$now, $now])
            ->orderByRaw('COALESCE(scheduled_start, deadline) ASC')->orderByDesc('id')->paginate($perPage)->withQueryString();

        return view('admin::developer.activities', compact('items', 'filter', 'search'));
    }

    public function application(int $id): View
    {
        $this->requireDeveloper();
        $user = auth()->guard('user')->user();
        $application = JobApplication::query()->active()->with(['creator', 'assignedUser', 'activities.user'])->findOrFail($id);
        abort_unless($this->activities->developerCanViewApplication($application, $user), 404);

        $developerActivities = DeveloperJobActivity::query()->with(['developer', 'creator', 'completer', 'events' => fn ($events) => $events->with('actor')->orderBy('created_at')->orderBy('id')])
            ->where('job_application_id', $application->id)->orderBy('created_at')->orderBy('id')->get();
        $developers = collect();
        $developerNotifications = collect();
        $isDeveloperReadOnly = true;

        // Reuse the exact Job Application detail screen, while hiding management
        // controls and confidential LGE-only information for Developers.
        return view('admin::job-applications.show', compact(
            'application', 'developerActivities', 'developers', 'developerNotifications', 'isDeveloperReadOnly'
        ));
    }

    public function markNotificationRead(int $id): RedirectResponse
    {
        $this->activities->markNotificationRead($id, auth()->guard('user')->user());

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllNotificationsRead(): RedirectResponse
    {
        $this->activities->markAllNotificationsRead(auth()->guard('user')->user());

        return back()->with('success', 'Notifications marked as read.');
    }

    public function show(int $id): View
    {
        $user = auth()->guard('user')->user();
        abort_unless($this->activities->isDeveloper($user) || $this->activities->canManageApplications($user), 403);
        $activity = $this->activities->visibleQuery()->whereKey($id)->firstOrFail();

        $recentHistory = DeveloperJobActivity::query()->with(['developer', 'completer'])
            ->where('job_application_id', $activity->job_application_id)->where('id', '<>', $activity->id)
            ->where(fn ($query) => $query->whereNotNull('notes')->orWhereNotNull('review')->orWhereNotNull('submission_notes'))
            ->latest('created_at')->limit(5)->get();

        $canComplete = $this->activities->isDeveloper($user)
            && (int) $activity->assigned_developer_id === (int) $user->id
            && ! in_array($activity->status, ['completed', 'cancelled'], true);

        $canStart = $this->activities->isDeveloper($user) && (int) $activity->assigned_developer_id === (int) $user->id && $activity->status === 'scheduled';
        $canViewApplication = $this->activities->isDeveloper($user)
            && $this->activities->developerCanViewApplication($activity->application, $user);

        return view('admin::developer.show', compact('activity', 'canComplete', 'canStart', 'canViewApplication', 'recentHistory'));
    }

    public function start(int $id): RedirectResponse
    {
        $this->requireDeveloper();
        $activity = $this->activities->visibleQuery()->whereKey($id)->firstOrFail();
        $this->activities->start($activity, auth()->guard('user')->user());

        return redirect()->route('admin.developer.activities.show', $id)->with('success', 'Activity started.');
    }

    public function complete(Request $request, int $id): RedirectResponse
    {
        $this->requireDeveloper();
        $activity = $this->activities->visibleQuery()->whereKey($id)->firstOrFail();
        $rules = $activity->type === 'interview'
            ? ['notes' => ['required', 'string'], 'review' => ['required', 'string'], 'outcome' => ['required', 'in:recommend,hold,reject']]
            : ['submission_url' => ['nullable', 'url', 'max:2048'], 'submission_notes' => ['nullable', 'string'], 'review' => ['required', 'string'], 'outcome' => ['required', 'in:recommend,hold,reject']];
        if ($activity->type === 'assessment') {
            $rules['submission_notes'][] = 'required_without:submission_url';
            $rules['submission_url'][] = 'required_without:submission_notes';
        }
        $data = $request->validate($rules);
        $this->activities->complete($activity, $data, auth()->guard('user')->user());

        return redirect()->route('admin.developer.activities.show', $id)->with('success', 'Activity completed and feedback sent to LGE.');
    }

    protected function requireDeveloper(): void
    {
        abort_unless($this->activities->isDeveloper(), 403);
    }
}
