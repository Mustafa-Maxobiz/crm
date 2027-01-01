<?php

namespace Webkul\Admin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Webkul\Lead\Services\JobApplicationAccessService;
use Webkul\Lead\Services\JobTeamPerformanceService;

class JobTeamPerformanceController extends Controller
{
    public function __construct(
        protected JobApplicationAccessService $access,
        protected JobTeamPerformanceService $performance,
    ) {}

    public function index(Request $request)
    {
        return $this->render($request);
    }

    public function show(Request $request, int $memberId)
    {
        return $this->render($request, $memberId);
    }

    private function render(Request $request, ?int $memberId = null)
    {
        $actor = auth()->guard('user')->user();
        abort_unless($this->access->canViewTeamPerformance($actor), 403);
        if ($memberId !== null) {
            abort_unless(in_array($memberId, $this->access->teamPerformanceMemberIds($actor), true), 404);
        }

        $dates = $request->validate([
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = filled($dates['from'] ?? null) ? Carbon::parse($dates['from'], config('app.timezone'))->startOfDay() : now()->startOfMonth();
        $to = filled($dates['to'] ?? null) ? Carbon::parse($dates['to'], config('app.timezone'))->endOfDay() : now()->endOfMonth();
        $summary = $this->performance->summary($actor, $from, $to);
        $member = $memberId === null ? null : $summary['members']->firstWhere('id', $memberId);
        abort_if($memberId !== null && ! $member, 404);
        $data = compact('summary', 'member', 'from', 'to');
        if ($member !== null) {
            $data += $this->performance->details($actor, $memberId);
        }

        if ($request->boolean('fragment')) {
            return response()->view('admin::job-applications.team-performance.content', $data)
                ->header('Cache-Control', 'private, no-store')->header('X-Job-Team-Performance', '1');
        }

        return response()->view('admin::job-applications.team-performance.index', $data)->header('Cache-Control', 'private, no-store');
    }
}
