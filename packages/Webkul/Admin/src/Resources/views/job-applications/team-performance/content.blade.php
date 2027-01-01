@php
    $labels = ['new_application' => 'New Application', 'follow_up' => 'Follow-up', 'interview' => 'Interview', 'assessment' => 'Assessment', 'won' => 'Won', 'lost' => 'Lost'];
    $period = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
    $cardClass = 'min-w-0 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900';
    $tableClass = 'w-full text-left text-sm text-gray-700 dark:text-gray-200';
    $headerClass = 'border-b border-gray-200 bg-gray-50 text-xs font-semibold text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200';
    $rowClass = 'border-b border-gray-100 dark:border-gray-800';
@endphp
<div class="flex min-w-0 flex-col gap-4">
    @if(!$member)
        <section class="grid grid-cols-4 gap-3 max-lg:grid-cols-2 max-sm:grid-cols-1">
            @foreach(['total' => 'Team applications', 'mine' => 'My applications', 'team' => 'Other team members', 'overdue' => 'Overdue activities'] as $key => $label)
                <div class="{{ $cardClass }}">
                    <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ $label }}</p>
                    <p data-team-metric="{{ $key }}" class="mt-2 text-3xl font-bold {{ $key === 'overdue' ? 'text-red-600 dark:text-red-300' : 'text-gray-900 dark:text-white' }}">{{ number_format($summary[$key]) }}</p>
                </div>
            @endforeach
        </section>
        @if($summary['other_visible'])
            <p class="rounded-md border border-gray-200 bg-white p-3 text-sm text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">{{ $summary['other_visible'] }} additional visible application(s) are currently assigned outside this team or have no responsible user. They are not included in team workload totals.</p>
        @endif

        <section class="{{ $cardClass }}">
            <h2 class="text-base font-semibold dark:text-white">Current pipeline</h2>
            <div class="mt-3 grid grid-cols-3 gap-3 max-md:grid-cols-2">
                @foreach($labels as $bucket => $label)
                    <div class="rounded-md border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">
                        <p class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ $label }}</p>
                        <p class="mt-1 text-xl font-bold dark:text-white">{{ number_format($summary['buckets'][$bucket]) }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="{{ $cardClass }}">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Performance by team member</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Open a member to review their individual workload, job applications and activities. Recorded work is credited to the person who performed it.</p>
            <div class="mt-4 overflow-x-auto">
                <table class="{{ $tableClass }}">
                    <thead class="{{ $headerClass }}">
                        <tr>
                            <th class="whitespace-nowrap p-3">Team member</th>
                            <th class="whitespace-nowrap p-3 text-right">Applications</th>
                            <th class="whitespace-nowrap p-3 text-right">Pending follow-ups</th>
                            <th class="whitespace-nowrap p-3 text-right">Overdue</th>
                            <th class="whitespace-nowrap p-3 text-right">Created in period</th>
                            <th class="whitespace-nowrap p-3 text-right">Follow-ups done</th>
                            <th class="whitespace-nowrap p-3 text-right">Interviews added</th>
                            <th class="whitespace-nowrap p-3 text-right">Assessments added</th>
                            <th class="whitespace-nowrap p-3 text-right">Won / Lost</th>
                            <th class="whitespace-nowrap p-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($summary['members'] as $row)
                            <tr class="{{ $rowClass }} hover:bg-gray-50 dark:hover:bg-gray-800" data-team-member="{{ $row['id'] }}">
                                <td class="min-w-40 p-3">
                                    <a class="font-semibold text-gray-900 hover:text-brandColor hover:underline dark:text-white" href="{{ route('admin.job_applications.team_performance.show', ['memberId' => $row['id']] + $period) }}">{{ $row['name'] }}</a>
                                    @if($row['is_self'])<span class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-xs font-semibold text-blue-800 dark:bg-blue-900 dark:text-blue-200">You</span>@endif
                                    @if(!$row['active'])<span class="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-200">Inactive</span>@endif
                                </td>
                                <td data-metric="total" class="p-3 text-right font-semibold">{{ $row['total'] }}</td>
                                <td data-metric="followups_pending" class="p-3 text-right">{{ $row['followups_pending'] }}</td>
                                <td data-metric="overdue" class="p-3 text-right {{ $row['overdue'] ? 'font-semibold text-red-600 dark:text-red-300' : '' }}">{{ $row['overdue'] }}</td>
                                @foreach(['created','followups_completed','interviews_created','assessments_created'] as $metric)
                                    <td data-metric="{{ $metric }}" class="p-3 text-right">{{ $row[$metric] }}</td>
                                @endforeach
                                <td class="whitespace-nowrap p-3 text-right"><span class="font-semibold text-green-700 dark:text-green-300">{{ $row['won_in_period'] }}</span> / <span class="text-gray-600 dark:text-gray-300">{{ $row['lost_in_period'] }}</span></td>
                                <td class="whitespace-nowrap p-3"><a class="secondary-button" href="{{ route('admin.job_applications.team_performance.show', ['memberId' => $row['id']] + $period) }}">View Performance</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="p-6 text-center text-gray-600 dark:text-gray-300">No team members found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-gray-600 dark:text-gray-300">Won / Lost reflects current responsibility for applications closed within the selected period.</p>
        </section>
    @else
        <section class="grid grid-cols-4 gap-3 max-lg:grid-cols-2 max-sm:grid-cols-1">
            @foreach(['total' => 'Current applications', 'archived' => 'Archived applications', 'followups_pending' => 'Pending follow-ups', 'overdue' => 'Overdue activities'] as $key => $label)
                <div class="{{ $cardClass }}">
                    <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ $label }}</p>
                    <p data-member-metric="{{ $key }}" class="mt-2 text-3xl font-bold {{ $key === 'overdue' ? 'text-red-600 dark:text-red-300' : 'text-gray-900 dark:text-white' }}">{{ number_format($member[$key]) }}</p>
                </div>
            @endforeach
        </section>
        <section class="{{ $cardClass }}">
            <h2 class="text-base font-semibold dark:text-white">Current pipeline</h2>
            <div class="mt-3 grid grid-cols-3 gap-3 max-md:grid-cols-2">
                @foreach($labels as $bucket => $label)
                    <div class="rounded-md border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">
                        <p class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ $label }}</p>
                        <a href="{{ route('admin.job_applications.index', ['view_type' => 'kanban', 'team_member_id' => $member['id'], 'bucket' => $bucket]) }}" data-member-bucket="{{ $bucket }}" class="mt-1 block text-xl font-bold text-gray-900 hover:text-brandColor dark:text-white">{{ number_format($member['buckets'][$bucket]) }}</a>
                    </div>
                @endforeach
            </div>
        </section>
        <section class="{{ $cardClass }}">
            <h2 class="text-base font-semibold dark:text-white">Recorded work · {{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}</h2>
            <div class="mt-3 grid grid-cols-3 gap-3 max-md:grid-cols-2">
                @foreach(['created' => 'Applications created', 'followups_completed' => 'Follow-ups completed', 'interviews_created' => 'Interviews created', 'assessments_created' => 'Assessments created', 'won_in_period' => 'Won (currently responsible)', 'lost_in_period' => 'Lost (currently responsible)'] as $key => $label)
                    <div class="rounded-md border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">
                        <p class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ $label }}</p>
                        <p data-member-metric="{{ $key }}" class="mt-1 text-xl font-bold dark:text-white">{{ number_format($member[$key]) }}</p>
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-sm text-gray-700 dark:text-gray-200">Win rate for currently responsible applications closed in this period: <strong>{{ $member['win_rate'] === null ? '—' : $member['win_rate'].'%' }}</strong></p>
        </section>

        <section class="{{ $cardClass }}">
            <h2 class="text-base font-semibold dark:text-white">Activities on current applications</h2>
            <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">Interview and assessment status tracks the developer activity linked to each application, not the LGE's own completion.</p>
            <div class="mt-3 overflow-x-auto">
                <table class="{{ $tableClass }}">
                    <thead class="{{ $headerClass }}"><tr>@foreach(['Activity', 'Pending / Scheduled', 'Overdue', 'In Progress', 'Completed', 'Cancelled'] as $label)<th class="whitespace-nowrap p-3">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        <tr class="{{ $rowClass }}"><td class="p-3 font-semibold">Follow-up</td><td class="p-3">{{ $member['followups_pending'] - $member['followups_overdue'] }}</td><td class="p-3 text-red-600 dark:text-red-300">{{ $member['followups_overdue'] }}</td><td class="p-3">—</td><td class="p-3">—</td><td class="p-3">—</td></tr>
                        @foreach($member['activities'] as $type => $counts)
                            <tr class="{{ $rowClass }}">
                                <td class="p-3 font-semibold">{{ ucfirst($type) }}</td>
                                <td class="p-3">{{ $counts['scheduled'] - $counts['overdue'] }}</td>
                                <td class="p-3 text-red-600 dark:text-red-300">{{ $counts['overdue'] }}</td>
                                <td class="p-3 text-blue-700 dark:text-blue-300">{{ $counts['in_progress'] }}</td>
                                <td class="p-3 text-green-700 dark:text-green-300">{{ $counts['completed'] }}</td>
                                <td class="p-3">{{ $counts['cancelled'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="{{ $cardClass }}" id="member-applications">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-semibold dark:text-white">Applications ({{ $applications->total() }})</h2>
                <a href="{{ route('admin.job_applications.index', ['view_type' => 'kanban', 'team_member_id' => $member['id']]) }}" class="secondary-button">Open Pipeline</a>
            </div>
            <div class="mt-3 overflow-x-auto">
                <table class="{{ $tableClass }}">
                    <thead class="{{ $headerClass }}"><tr>@foreach(['Job ID', 'Company / Position', 'Developer', 'Source', 'Bucket', 'Application Date', 'Created By', 'Actions'] as $label)<th class="whitespace-nowrap p-3">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse($applications as $application)
                            <tr data-member-application="{{ $application->id }}" class="{{ $rowClass }}">
                                <td class="p-3 font-mono text-xs font-semibold break-all">{{ $application->job_id }}</td>
                                <td class="min-w-40 p-3"><p class="font-semibold dark:text-white">{{ $application->company_name }}</p><p class="text-xs text-gray-600 dark:text-gray-300">{{ $application->position }}</p></td>
                                <td class="p-3">{{ $application->developer_profile ?: '—' }}</td>
                                <td class="p-3">{{ $application->jobSource?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap p-3">{{ $labels[$application->bucket] ?? $application->bucket }} @if($application->archived_at)<span class="rounded bg-gray-100 px-2 py-1 text-xs dark:bg-gray-700 dark:text-gray-200">Archived</span>@endif</td>
                                <td class="whitespace-nowrap p-3">{{ $application->application_date?->format('d/m/Y') ?? '—' }}</td>
                                <td class="p-3">{{ $application->creator?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap p-3">
                                    @if(!$application->archived_at)
                                        <a href="{{ route('admin.job_applications.show', $application->id) }}" class="font-semibold text-brandColor hover:underline">View</a>
                                        @if(bouncer()->hasPermission('job_applications.edit'))<a href="{{ route('admin.job_applications.edit', $application->id) }}" class="ml-2 font-semibold text-brandColor hover:underline">Edit</a>@endif
                                    @else
                                        <span class="text-xs text-gray-600 dark:text-gray-300">Archived</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="p-6 text-center text-gray-600 dark:text-gray-300">No applications assigned to this member.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('admin::job-applications.team-performance.pagination', ['pager' => $applications])
        </section>

        <section class="{{ $cardClass }}" id="member-followups">
            <h2 class="text-lg font-semibold dark:text-white">Follow-up history ({{ $followups->total() }})</h2>
            <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">Includes current applications and visible applications on which this member recorded follow-ups, even after reassignment.</p>
            <div class="mt-3 overflow-x-auto">
                <table class="{{ $tableClass }}">
                    <thead class="{{ $headerClass }}"><tr>@foreach(['Job ID / Company', 'Attempt', 'Scheduled', 'Status', 'Created By', 'Completed By', 'Completed At'] as $label)<th class="whitespace-nowrap p-3">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse($followups as $activity)
                            @php($overdue = $activity->status === 'pending' && $activity->scheduled_at?->isPast())
                            <tr class="{{ $rowClass }}" data-member-followup="{{ $activity->id }}">
                                <td class="min-w-40 p-3">
                                    @if($activity->application && !$activity->application->archived_at)
                                        <a class="font-semibold text-brandColor hover:underline" href="{{ route('admin.job_applications.show', $activity->job_application_id) }}#job-follow-up-{{ $activity->id }}">{{ $activity->application->job_id }}</a>
                                    @else
                                        {{ $activity->application?->job_id ?? '—' }}
                                    @endif
                                    <p class="text-xs text-gray-600 dark:text-gray-300">{{ $activity->application?->company_name }}</p>
                                </td>
                                <td class="p-3">{{ $activity->attempt_number }}</td>
                                <td class="whitespace-nowrap p-3">{{ $activity->scheduled_at?->format('d/m/Y h:i A') ?? '—' }}</td>
                                <td class="whitespace-nowrap p-3 {{ $overdue ? 'font-semibold text-red-600 dark:text-red-300' : ($activity->status === 'completed' ? 'text-green-700 dark:text-green-300' : '') }}">{{ $overdue ? 'Overdue' : ucfirst($activity->status) }}</td>
                                <td class="p-3">{{ $activity->creator?->name ?? '—' }}</td>
                                <td class="p-3">{{ $activity->completer?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap p-3">{{ $activity->completed_at?->format('d/m/Y h:i A') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-6 text-center text-gray-600 dark:text-gray-300">No follow-up history.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('admin::job-applications.team-performance.pagination', ['pager' => $followups])
        </section>

        <section class="{{ $cardClass }}" id="member-developer-activities">
            <h2 class="text-lg font-semibold dark:text-white">Interview &amp; assessment history ({{ $activities->total() }})</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="{{ $tableClass }}">
                    <thead class="{{ $headerClass }}"><tr>@foreach(['Job ID / Company', 'Activity', 'Developer', 'Schedule / Deadline', 'Status', 'Created By', 'Completed At'] as $label)<th class="whitespace-nowrap p-3">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse($activities as $activity)
                            @php($scheduled = $activity->type === 'interview' ? $activity->scheduled_start : $activity->deadline)
                            @php($overdue = $activity->status === 'scheduled' && $scheduled?->isPast())
                            <tr class="{{ $rowClass }}" data-member-activity="{{ $activity->id }}">
                                <td class="min-w-40 p-3">
                                    @if($activity->application && !$activity->application->archived_at)
                                        <a class="font-semibold text-brandColor hover:underline" href="{{ route('admin.job_applications.show', $activity->job_application_id) }}#job-activity-{{ $activity->id }}">{{ $activity->application->job_id }}</a>
                                    @else
                                        {{ $activity->application?->job_id ?? '—' }}
                                    @endif
                                    <p class="text-xs text-gray-600 dark:text-gray-300">{{ $activity->application?->company_name }}</p>
                                </td>
                                <td class="min-w-40 p-3"><p class="text-xs text-gray-600 dark:text-gray-300">{{ ucfirst($activity->type) }}</p><p class="font-semibold dark:text-white">{{ $activity->title }}</p></td>
                                <td class="p-3">{{ $activity->developer?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap p-3">{{ $scheduled?->format('d/m/Y h:i A') ?? '—' }}</td>
                                <td class="whitespace-nowrap p-3 {{ $overdue ? 'font-semibold text-red-600 dark:text-red-300' : ($activity->status === 'completed' ? 'text-green-700 dark:text-green-300' : ($activity->status === 'in_progress' ? 'text-blue-700 dark:text-blue-300' : '')) }}">{{ $overdue ? 'Overdue' : str($activity->status)->replace('_',' ')->title() }}</td>
                                <td class="p-3">{{ $activity->creator?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap p-3">{{ $activity->completed_at?->format('d/m/Y h:i A') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-6 text-center text-gray-600 dark:text-gray-300">No interviews or assessments.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('admin::job-applications.team-performance.pagination', ['pager' => $activities])
        </section>
    @endif
</div>
