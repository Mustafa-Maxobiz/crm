<x-admin::layouts>
    @php
        $dashboardVariant = $dashboardVariant ?? 'sdr';
        $showUsFeatures = $showUsFeatures ?? true;
        $showMeetings = $showMeetings ?? ($dashboardVariant === 'lead_clouser');
        $showDashboardCalendar = $showDashboardCalendar ?? false;
        $dashboardRoleLabel = match ($dashboardVariant) {
            'bde' => 'BDE',
            'lge' => 'Lead Gen Executive',
            'lge_jobs' => 'LGE Jobs',
            'data_scraper' => 'Data Scraper',
            'lead_clouser' => 'Closer',
            default => 'SDR',
        };
    @endphp

    <x-slot:title>
        {{ $dashboardTitle ?? 'SDR Dashboard' }}
    </x-slot>

    {!! view_render_event('admin.dashboard.sdr.index.header.before') !!}

    <div class="mb-5 flex items-center justify-between gap-4 max-sm:flex-wrap">
        <div class="grid gap-1.5">
            <p class="text-2xl font-semibold dark:text-white">
                {{ $dashboardTitle ?? 'SDR Dashboard' }}
            </p>
        </div>
        @if ($dashboardVariant === 'lge_jobs' && ($showJobTeamPerformance ?? false))
            <a href="{{ route('admin.job_applications.team_performance.index') }}" class="primary-button">Team Performance</a>
        @endif
    </div>

    {!! view_render_event('admin.dashboard.sdr.index.header.after') !!}

    {!! view_render_event('admin.dashboard.sdr.index.content.before') !!}

    <div class="sdr-dashboard-split mt-4 grid grid-cols-2 gap-4 max-xl:grid-cols-1">
        <div class="sdr-dashboard-left-scroll min-w-0">
            <v-sdr-lead-sections
                sections-url="{{ route('admin.dashboard.lead_sections', ['variant' => $dashboardVariant, 'show_meetings' => $showMeetings ? 1 : 0]) }}"
                :show-us-features='@json($showUsFeatures)'
                :show-meetings='@json($showMeetings)'
                dashboard-variant="{{ $dashboardVariant }}"
            >
                <div class="light-shimmer-bg dark:shimmer h-[620px] rounded-lg"></div>
            </v-sdr-lead-sections>
        </div>

        <div class="sdr-dashboard-right-static grid min-w-0 content-start gap-4">
            @if ($showMeetings || $dashboardVariant === 'bde')
                <v-sdr-today-summary
                    sections-url="{{ route('admin.dashboard.lead_sections', ['variant' => $dashboardVariant, 'show_meetings' => $showMeetings ? 1 : 0]) }}"
                    :show-meetings='@json($showMeetings)'
                    dashboard-variant="{{ $dashboardVariant }}"
                >
                    <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                        <div class="mb-3 grid gap-1">
                            <div class="light-shimmer-bg dark:shimmer h-5 w-40 rounded-md"></div>
                            <div class="light-shimmer-bg dark:shimmer h-4 w-56 rounded-md"></div>
                        </div>

                        <div class="grid {{ $showMeetings ? 'grid-cols-3' : 'grid-cols-2' }} gap-2.5 max-sm:grid-cols-1">
                            <div class="light-shimmer-bg dark:shimmer h-[84px] rounded-md"></div>
                            <div class="light-shimmer-bg dark:shimmer h-[84px] rounded-md"></div>
                            @if ($showMeetings)
                                <div class="light-shimmer-bg dark:shimmer h-[84px] rounded-md"></div>
                            @endif
                        </div>
                    </div>
                </v-sdr-today-summary>
            @endif

            <v-sdr-call-summary
                summary-url="{{ route('admin.dashboard.call_summary', ['variant' => $dashboardVariant]) }}"
                :show-meetings='@json($showMeetings)'
                role-label="{{ $dashboardRoleLabel }}"
                dashboard-variant="{{ $dashboardVariant }}"
            >
                <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                    <div class="mb-4 flex items-center justify-between gap-4">
                        <div class="grid gap-1">
                            <p class="text-lg font-semibold text-gray-800 dark:text-white">
                                {{ $dashboardVariant === 'bde' ? 'Lead Work Summary' : (in_array($dashboardVariant, ['lge', 'lge_jobs'], true) ? 'Activity Summary' : ($dashboardVariant === 'data_scraper' ? 'Today Summary' : ($dashboardVariant === 'lead_clouser' ? 'Meeting Summary' : 'Call Summary'))) }}
                            </p>

                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                @if ($dashboardVariant === 'bde')
                                    Daily, weekly, and monthly BD Executive lead work.
                                @elseif (in_array($dashboardVariant, ['lge', 'lge_jobs'], true))
                                    Daily, weekly, and monthly {{ $dashboardVariant === 'lge_jobs' ? 'LGE Jobs' : 'Lead Gen Executive' }} activity.
                                @elseif ($dashboardVariant === 'data_scraper')
                                    Daily, weekly, and monthly Data Scraper lead work.
                                @elseif ($dashboardVariant === 'lead_clouser')
                                    Daily, weekly, and monthly closer meeting performance.
                                @else
                                    Daily, weekly, and monthly {{ $dashboardRoleLabel }} call performance.
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3 max-lg:grid-cols-2 max-sm:grid-cols-1">
                        <div class="light-shimmer-bg dark:shimmer h-[104px] rounded-md"></div>
                        <div class="light-shimmer-bg dark:shimmer h-[104px] rounded-md"></div>
                        <div class="light-shimmer-bg dark:shimmer h-[104px] rounded-md"></div>
                    </div>
                </div>
            </v-sdr-call-summary>

            @if ($showUsFeatures ?? true)
                @include('admin::dashboard.sdr.us-state-times', [
                    'stateTimezones' => $stateTimezones,
                    'isPreview'      => true,
                ])
            @endif
        </div>
    </div>

    @if ($showDashboardCalendar && $dashboardVariant !== 'lge_jobs')
        <div class="mt-4">
            <v-sdr-dashboard-calendar
                calendar-url="{{ route('admin.dashboard.calendar_events', ['variant' => $dashboardVariant]) }}"
                dashboard-variant="{{ $dashboardVariant }}"
            >
                <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                    <div class="mb-4 flex items-center justify-between gap-4">
                        <div class="grid gap-1">
                            <div class="light-shimmer-bg dark:shimmer h-5 w-28 rounded-md"></div>
                            <div class="light-shimmer-bg dark:shimmer h-4 w-52 rounded-md"></div>
                        </div>
                    </div>

                    <div class="light-shimmer-bg dark:shimmer h-[360px] rounded-md"></div>
                </div>
            </v-sdr-dashboard-calendar>
        </div>
    @endif

    {!! view_render_event('admin.dashboard.sdr.index.content.after') !!}

    @pushOnce('scripts')
        <script
            type="text/x-template"
            id="v-sdr-today-summary-template"
        >
            <div class="rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                <div class="border-b border-gray-200 p-3 dark:border-gray-800">
                    <div class="grid gap-1">
                        <p class="text-lg font-semibold text-gray-800 dark:text-white">
                            Today's Schedule
                        </p>

                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            @{{ dashboardVariant === 'lge_jobs' ? 'Interviews and assessments scheduled for today.' : 'Meetings and follow-ups scheduled for today.' }}
                        </p>
                    </div>
                </div>

                <div
                    class="grid gap-2.5 p-3 max-sm:grid-cols-1"
                    :class="showMeetings ? 'grid-cols-3' : 'grid-cols-2'"
                >
                    <div
                        v-if="showMeetings"
                        class="rounded-md border border-gray-200 p-3 dark:border-gray-800"
                    >
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            @{{ dashboardVariant === 'lge_jobs' ? 'Interviews' : 'Meetings' }}
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.meetings }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Scheduled today
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            @{{ dashboardVariant === 'lge_jobs' ? 'Assessments' : 'Follow-ups' }}
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.followups }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Due today
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Total
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.total }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            On today's calendar
                        </p>
                    </div>
                </div>
            </div>
        </script>

        <script
            type="text/x-template"
            id="v-sdr-call-summary-template"
        >
            <div class="rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                <div class="flex items-center justify-between gap-3 border-b border-gray-200 p-3 dark:border-gray-800 max-lg:flex-wrap">
                    <div class="grid gap-1">
                        <p class="text-lg font-semibold text-gray-800 dark:text-white">
                            @{{ isBdeDashboard ? 'Lead Work Summary' : ((isLgeDashboard || isLgeJobsDashboard) ? 'Activity Summary' : (isDataScraperDashboard ? 'Today Summary' : (isCloserDashboard ? 'Meeting Summary' : 'Call Summary'))) }}
                        </p>

                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            @{{ isBdeDashboard
                                ? `${periodLabel} BD Executive lead work.`
                                : (isLgeDashboard || isLgeJobsDashboard
                                ? `${periodLabel} ${isLgeJobsDashboard ? 'LGE Jobs' : 'Lead Gen Executive'} activity.`
                                : (isDataScraperDashboard
                                ? `${periodLabel} Data Scraper lead work.`
                                : (isCloserDashboard
                                    ? `${periodLabel} closer meeting performance.`
                                    : `${periodLabel} ${roleLabel} call performance.`))) }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2 max-lg:flex-wrap">
                        <div class="flex overflow-hidden rounded-md border border-gray-200 dark:border-gray-800">
                            <button
                                v-for="option in periodOptions"
                                :key="option.value"
                                type="button"
                                class="px-3 py-2 text-sm font-semibold transition-all"
                                :class="period === option.value
                                    ? 'bg-brandColor text-white'
                                    : 'bg-white text-gray-600 hover:bg-brandColor hover:text-white dark:bg-gray-900 dark:text-gray-300'"
                                @click="setPeriod(option.value)"
                            >
                                @{{ option.label }}
                            </button>
                        </div>

                        <div class="relative">
                            <input
                                ref="summaryRangeInput"
                                type="text"
                                class="sr-only"
                                :value="rangeLabel"
                                tabindex="-1"
                            />

                            <button
                                type="button"
                                class="secondary-button !min-h-[37px] !px-3"
                                :title="displayRangeLabel"
                                @click="openRangePicker"
                            >
                                <span class="icon-calendar text-xl"></span>
                                <span>@{{ compactRangeLabel }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div
                    v-if="isBdeDashboard"
                    class="grid flex-1 grid-cols-3 gap-2.5 p-3 max-lg:grid-cols-2 max-sm:grid-cols-1"
                >
                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Total Leads Created
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.bde.total_created }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ summary.period.start }} - @{{ summary.period.end }}
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Forwarded Leads
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.bde.forwarded }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Forwarded in selected period
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            @{{ dashboardVariant === 'lge_jobs' ? 'Assessments' : 'Follow-ups' }}
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.bde.followups }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Due in selected period
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Meetings Booked
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.meetings.booked }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Linked to BDE lead work
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Won Leads
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-green-600">
                            @{{ summary.outcomes.won }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Won in selected period
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Lost Leads
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-red-600">
                            @{{ summary.outcomes.lost }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Lost in selected period
                        </p>
                    </div>
                </div>

                <div
                    v-else-if="isLgeDashboard || isLgeJobsDashboard"
                    class="grid flex-1 grid-cols-3 gap-2.5 p-3 max-lg:grid-cols-2 max-sm:grid-cols-1"
                >
                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            @{{ isLgeJobsDashboard ? 'Applications' : 'Requests Sent' }}
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.linkedin.requests }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ summary.period.start }} - @{{ summary.period.end }}
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            @{{ isLgeJobsDashboard ? 'Follow-up Bucket' : 'Accepted' }}
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.linkedin.accepted }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ isLgeJobsDashboard ? 'Applications in this bucket' : 'Accepted in selected period' }}
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            @{{ isLgeJobsDashboard ? 'Interview Bucket' : 'Responses / Leads' }}
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.linkedin.responses }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ isLgeJobsDashboard ? 'Applications in this bucket' : 'Leads in selected period' }}
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            @{{ isLgeJobsDashboard ? 'Assessment Bucket' : 'Lead Forward' }}
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.linkedin.forwarded }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ isLgeJobsDashboard ? 'Applications in this bucket' : 'Cold leads forwarded to SDRs' }}
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            @{{ isLgeJobsDashboard ? 'Won Applications' : 'Booked Meetings' }}
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.meetings.booked }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ isLgeJobsDashboard ? 'Successful applications' : 'Meetings in selected period' }}
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            @{{ 'Won / Lost' }}
                        </p>

                        <div class="mt-2 flex items-end gap-3">
                            <p class="text-2xl font-semibold text-green-600">
                                @{{ summary.outcomes.won }}
                            </p>

                            <p class="pb-1 text-sm font-semibold text-gray-400">
                                /
                            </p>

                            <p class="text-2xl font-semibold text-red-600">
                                @{{ summary.outcomes.lost }}
                            </p>
                        </div>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ summary.outcomes.won_percent }}% won · @{{ summary.outcomes.lost_percent }}% lost
                        </p>
                    </div>

                </div>

                <div
                    v-else-if="isDataScraperDashboard"
                    class="grid flex-1 grid-cols-5 gap-2.5 p-3 max-xl:grid-cols-3 max-lg:grid-cols-2 max-sm:grid-cols-1"
                >
                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Created
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.data_scraper.created }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Leads created in selected period
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Forwarded
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.data_scraper.forwarded }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Forwarded in selected period
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Meeting Booked
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.data_scraper.meeting_booked }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Meetings in selected period
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Won
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-green-600">
                            @{{ summary.outcomes.won }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Won in selected period
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Lost
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-red-600">
                            @{{ summary.outcomes.lost }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Lost in selected period
                        </p>
                    </div>
                </div>


                <div
                    v-else-if="isCloserDashboard"
                    class="grid flex-1 grid-cols-3 gap-2.5 p-3 max-sm:grid-cols-1"
                >
                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Meetings Assigned
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.meetings.assigned }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Assigned in selected period
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Meetings Attended
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.meetings.attended }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Attended in selected period
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Won / Lost
                        </p>

                        <div class="mt-2 flex items-end gap-3">
                            <p class="text-2xl font-semibold text-green-600">
                                @{{ summary.outcomes.won }}
                            </p>

                            <p class="pb-1 text-sm font-semibold text-gray-400">
                                /
                            </p>

                            <p class="text-2xl font-semibold text-red-600">
                                @{{ summary.outcomes.lost }}
                            </p>
                        </div>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ summary.outcomes.won_percent }}% won · @{{ summary.outcomes.lost_percent }}% lost
                        </p>
                    </div>
                </div>

                <div
                    v-else
                    class="grid flex-1 gap-2.5 p-3 max-sm:grid-cols-1"
                    :class="showMeetings ? 'grid-cols-2' : 'grid-cols-3 max-lg:grid-cols-2'"
                >
                    <div
                        v-if="showMeetings"
                        class="rounded-md border border-gray-200 p-3 dark:border-gray-800"
                    >
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Total Calls
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.calls.total }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ summary.period.start }} - @{{ summary.period.end }}
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Avg Answered Calls
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.calls.answered_average_per_day }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ summary.calls.answered }} answered
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Won / Lost
                        </p>

                        <div class="mt-2 flex items-end gap-3">
                            <p class="text-2xl font-semibold text-green-600">
                                @{{ summary.outcomes.won }}
                            </p>

                            <p class="pb-1 text-sm font-semibold text-gray-400">
                                /
                            </p>

                            <p class="text-2xl font-semibold text-red-600">
                                @{{ summary.outcomes.lost }}
                            </p>
                        </div>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @{{ summary.outcomes.won_percent }}% won · @{{ summary.outcomes.lost_percent }}% lost
                        </p>
                    </div>

                    <div class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">
                            Booked Meetings
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">
                            @{{ summary.meetings.booked }}
                        </p>

                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Meetings scheduled in selected period
                        </p>
                    </div>
                </div>
            </div>
        </script>

        <script
            type="text/x-template"
            id="v-sdr-dashboard-calendar-template"
        >
            <div class="rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                <div class="flex items-center justify-between gap-3 border-b border-gray-200 p-3 dark:border-gray-800 max-lg:flex-wrap">
                    <div class="grid gap-1">
                        <p class="text-lg font-semibold text-gray-800 dark:text-white">
                            Calendar
                        </p>

                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            @{{ calendarSubtitle }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2 max-lg:flex-wrap">
                        <div class="flex overflow-hidden rounded-md border border-gray-200 dark:border-gray-800">
                            <button
                                v-for="option in viewOptions"
                                :key="option.value"
                                type="button"
                                class="px-3 py-2 text-sm font-semibold transition-all"
                                :class="viewType === option.value
                                    ? 'bg-brandColor text-white'
                                    : 'bg-white text-gray-600 hover:bg-brandColor hover:text-white dark:bg-gray-900 dark:text-gray-300'"
                                @click="setViewType(option.value)"
                            >
                                @{{ option.label }}
                            </button>
                        </div>

                        <button
                            type="button"
                            class="secondary-button !min-h-[37px] !min-w-[37px] !px-2"
                            title="Previous"
                            @click="movePeriod(-1)"
                        >
                            &lt;
                        </button>

                        <button
                            type="button"
                            class="secondary-button !min-h-[37px] !px-3"
                            :title="periodLabel"
                            @click="resetToday"
                        >
                            <span class="icon-calendar text-xl"></span>
                            <span>@{{ periodLabel }}</span>
                        </button>

                        <button
                            type="button"
                            class="secondary-button !min-h-[37px] !min-w-[37px] !px-2"
                            title="Next"
                            @click="movePeriod(1)"
                        >
                            &gt;
                        </button>
                    </div>
                </div>

                <div class="p-3">
                    <div
                        v-if="events.length || isLoading"
                        class="sdr-dashboard-calendar-scroll"
                    >
                        <div class="sdr-dashboard-calendar-board">
                            <div
                                v-if="viewType === 'month'"
                                class="sdr-dashboard-calendar-weekday-row"
                            >
                                <div
                                    v-for="weekday in weekdays"
                                    :key="weekday"
                                    class="sdr-dashboard-calendar-weekday"
                                >
                                    @{{ weekday }}
                                </div>
                            </div>

                            <div class="sdr-dashboard-calendar-grid" :class="{ 'sdr-dashboard-calendar-grid-day': viewType === 'day' }">
                                <div
                                    v-for="day in calendarDays"
                                    :key="day.key"
                                    class="sdr-dashboard-calendar-day"
                                    :class="{
                                        'sdr-dashboard-calendar-day-week': viewType === 'week',
                                        'sdr-dashboard-calendar-day-month': viewType === 'month',
                                        'sdr-dashboard-calendar-day-muted': ! day.inPeriod,
                                        'bg-white dark:bg-gray-900': day.inPeriod,
                                    }"
                                >
                                    <div class="sdr-dashboard-calendar-day-header">
                                        <div class="flex min-w-0 items-center gap-2">
                                            <span
                                                v-if="viewType === 'week'"
                                                class="truncate text-xs font-semibold uppercase text-gray-500 dark:text-gray-400"
                                            >
                                                @{{ day.weekday }}
                                            </span>

                                            <span
                                                class="flex h-7 w-7 items-center justify-center rounded-full text-sm font-semibold"
                                                :class="day.isToday ? 'bg-brandColor text-white' : 'text-gray-700 dark:text-gray-300'"
                                            >
                                                @{{ day.dayNumber }}
                                            </span>
                                        </div>

                                        <span
                                            v-if="eventsByDate[day.date]?.length"
                                            class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                                            v-tooltip="{
                                                content: tooltipForDay(day),
                                                html: true,
                                                placement: 'top',
                                                trigger: 'hover',
                                                delay: { show: 200, hide: 100 }
                                            }"
                                        >
                                            @{{ eventsByDate[day.date].length }}
                                        </span>
                                    </div>

                                    <div class="sdr-dashboard-calendar-events">
                                        <button
                                            v-for="event in visibleEvents(day)"
                                            :key="event.id"
                                            type="button"
                                            class="sdr-dashboard-calendar-event"
                                            :class="['Meeting', 'Interview'].includes(event.type)
                                                ? (event.is_done && event.meeting_attended ? 'meeting-attended' : 'meeting')
                                                : (event.type === 'Assessment' ? 'assessment' : 'followup')"
                                            v-tooltip="{
                                                content: tooltipForEvent(event),
                                                html: true,
                                                placement: 'top',
                                                trigger: 'hover',
                                                delay: { show: 200, hide: 100 }
                                            }"
                                            @click="openEvent(event)"
                                        >
                                            <span class="event-time-type">
                                                @{{ event.time_label }} @{{ event.type }}
                                            </span>

                                            <span
                                                class="event-title cursor-pointer hover:underline"
                                                :title="event.lead_title || event.title"
                                                @click.stop="openLeadEvent(event)"
                                            >
                                                @{{ event.lead_title || event.title }}
                                            </span>
                                        </button>

                                        <button
                                            v-if="hiddenEventCount(day) > 0"
                                            type="button"
                                            class="rounded-md bg-gray-100 px-2 py-1 text-left text-xs font-semibold text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                                            v-tooltip="{
                                                content: tooltipForDay(day),
                                                html: true,
                                                placement: 'top',
                                                trigger: 'hover',
                                                delay: { show: 200, hide: 100 }
                                            }"
                                        >
                                            +@{{ hiddenEventCount(day) }} more
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="! events.length && ! isLoading"
                        class="rounded-md border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400"
                    >
                        No meetings or follow-ups found for this period.
                    </div>
                </div>
            </div>
        </script>

        <script
            type="text/x-template"
            id="v-sdr-lead-sections-template"
        >
            <div class="grid grid-cols-1 gap-4">
                <div
                    v-for="column in layoutColumns"
                    :key="column.key"
                    class="grid min-w-0 content-start gap-4"
                >
                    <div
                        v-for="section in column.sections"
                        :key="section.key"
                        class="min-w-0 flex flex-col overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900"
                        :class="section.tall ? 'min-h-[620px]' : 'min-h-[300px]'"
                    >
                        <div class="border-b border-gray-200 p-3 dark:border-gray-800">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="text-lg font-semibold text-gray-800 dark:text-white">
                                        @{{ section.title }}
                                    </p>

                                    <p
                                        class="text-sm text-gray-500 dark:text-gray-400"
                                        v-html="section.description"
                                    ></p>

                                    <p
                                        v-if="section.key === 'today-calendar' && showUsFeatures"
                                        class="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs text-gray-600 dark:text-gray-300"
                                    >
                                        <span class="sdr-priority-legend-swatch"></span>
                                        <span>
                                            Green border = high priority (prospect US time 11:00 AM – 4:00 PM)
                                        </span>
                                    </p>
                                </div>

                                <div
                                    v-if="section.key === 'today-calendar'"
                                    class="flex shrink-0 flex-wrap items-center justify-end gap-2"
                                >
                                    <div class="flex items-center gap-1">
                                        <button
                                            type="button"
                                            class="secondary-button !min-h-[31px] !min-w-[31px] !px-2"
                                            title="Previous day"
                                            @click="moveCalendarDate(-1)"
                                        >
                                            &lt;
                                        </button>

                                        <div class="relative">
                                            <input
                                                ref="calendarDateInput"
                                                type="text"
                                                class="sr-only"
                                                :value="calendarDate"
                                                tabindex="-1"
                                            />

                                            <button
                                                type="button"
                                                class="secondary-button !min-h-[31px] !px-2.5"
                                                :title="calendarDate"
                                                @click="openCalendarDatePicker"
                                            >
                                                <span class="icon-calendar text-lg"></span>
                                                <span>@{{ calendarDateLabel }}</span>
                                            </button>
                                        </div>

                                        <button
                                            type="button"
                                            class="secondary-button !min-h-[31px] !min-w-[31px] !px-2"
                                            title="Next day"
                                            @click="moveCalendarDate(1)"
                                        >
                                            &gt;
                                        </button>
                                    </div>

                                    <div class="flex flex-nowrap items-center gap-1.5">
                                        <button
                                            v-if="showMeetings"
                                            type="button"
                                            class="sdr-summary-badge meeting"
                                            :class="{'active': isCalendarFilterActive('meeting')}"
                                            @click="setCalendarFilter('meeting')"
                                        >
                                            @{{ dashboardVariant === 'lge_jobs' ? 'Interviews' : 'Meetings' }} @{{ summary.meetings }}
                                        </button>

                                        <button
                                            type="button"
                                            class="sdr-summary-badge followup"
                                            :class="{'active': ! showMeetings || isCalendarFilterActive('followup')}"
                                            @click="setCalendarFilter('followup')"
                                        >
                                            @{{ dashboardVariant === 'lge_jobs' ? 'Assessments' : 'Follow-ups' }} @{{ summary.followups }}
                                        </button>

                                        <button
                                            v-if="showMeetings"
                                            type="button"
                                            class="sdr-summary-badge total"
                                            :class="{'active': isCalendarFilterActive('all')}"
                                            @click="setCalendarFilter('all')"
                                        >
                                            Total @{{ summary.total }}
                                        </button>
                                    </div>
                                </div>

                                <span
                                    v-else
                                    class="sdr-section-count shrink-0"
                                >
                                    @{{ section.items.length }}
                                </span>
                            </div>
                        </div>

                        <div class="grid flex-1 content-start gap-2 p-3">
                            <div
                                v-for="item in paginatedItems(section)"
                                :key="item.id"
                                role="link"
                                tabindex="0"
                                class="min-w-0 cursor-pointer rounded-md border border-gray-200 p-3 transition-all hover:border-brandColor hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-950"
                                :class="{
                                    'sdr-row-card-warm': isWarm(item) && (! showUsFeatures || ! item.in_priority_window),
                                    'sdr-row-card-priority': showUsFeatures && item.in_priority_window,
                                }"
                                @click="openItem(item)"
                                @keydown.enter="openItem(item)"
                            >
                                <div class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] gap-3">
                                    <div class="min-w-0 overflow-hidden">
                                        <div class="mb-2 flex min-w-0 flex-wrap items-center gap-1.5">
                                            <span
                                                v-if="item.type"
                                                class="sdr-row-type-badge"
                                                :class="itemTypeClass(item)"
                                            >
                                                @{{ item.type }}
                                            </span>

                                            <span
                                                v-if="item.source"
                                                class="sdr-row-source-badge"
                                                :class="{'warm': isWarm(item)}"
                                            >
                                                @{{ item.source }}
                                            </span>
                                        </div>

                                        <a
                                            :href="item.lead_url || item.url"
                                            class="sdr-row-lead-title block text-sm font-semibold text-gray-800 dark:text-white"
                                            @click.stop.prevent="openLead(item)"
                                        >
                                            @{{ item.title }}
                                        </a>

                                        <p
                                            class="mt-1 truncate text-xs text-gray-500 dark:text-gray-400"
                                            v-if="item.person"
                                        >
                                            @{{ item.person }}
                                        </p>

                                        <p class="mt-1 truncate text-xs text-gray-500 dark:text-gray-400">
                                            @{{ item.meta }}
                                        </p>
                                    </div>

                                    <div class="flex flex-col items-end gap-1">
                                        <span
                                            class="sdr-row-time-badge"
                                            v-if="item.time_local || item.time"
                                        >
                                            @{{ item.time_local || item.time }}
                                        </span>

                                        <span
                                            class="sdr-row-time-badge sdr-row-time-badge-us"
                                            v-if="showUsFeatures && item.time_us"
                                            title="Prospect US timezone"
                                        >
                                            @{{ item.time_us }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="! paginatedItems(section).length"
                                class="flex min-h-[120px] items-center justify-center rounded-md border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400"
                            >
                                No records found.
                            </div>
                        </div>

                        <div
                            v-if="section.items.length > pageSizeFor(section)"
                            class="flex items-center justify-between gap-3 border-t border-gray-200 p-3 dark:border-gray-800 max-sm:flex-wrap"
                        >
                            <p class="text-xs font-semibold text-gray-500 dark:text-gray-400">
                                @{{ paginationLabel(section) }}
                            </p>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    class="secondary-button !min-h-[31px] !px-2 disabled:cursor-not-allowed disabled:opacity-50"
                                    :disabled="pageFor(section.key) === 1"
                                    @click="previousPage(section.key)"
                                >
                                    Prev
                                </button>

                                <button
                                    v-for="page in visiblePages(section)"
                                    :key="`${section.key}-${page}`"
                                    type="button"
                                    class="min-h-[31px] min-w-[31px] rounded-md border px-2 text-sm font-semibold transition-all"
                                    :class="pageFor(section.key) === page
                                        ? 'border-brandColor bg-brandColor text-white'
                                        : 'border-gray-200 bg-white text-gray-600 hover:border-brandColor hover:bg-brandColor hover:text-white dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300'"
                                    @click="goToPage(section.key, page)"
                                >
                                    @{{ page }}
                                </button>

                                <button
                                    type="button"
                                    class="secondary-button !min-h-[31px] !px-2 disabled:cursor-not-allowed disabled:opacity-50"
                                    :disabled="pageFor(section.key) === totalPages(section)"
                                    @click="nextPage(section.key, section)"
                                >
                                    Next
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </script>

        <script type="module">
            app.component('v-sdr-dashboard-calendar', {
                template: '#v-sdr-dashboard-calendar-template',

                props: {
                    calendarUrl: {
                        type: String,
                        required: true,
                    },
                    dashboardVariant: {
                        type: String,
                        default: 'sdr',
                    },
                    defaultView: {
                        type: String,
                        default: 'week',
                    },
                },

                data() {
                    return {
                        viewType: this.defaultView,
                        currentDate: this.formatDateForInput(new Date()),
                        events: [],
                        period: {
                            start: '',
                            end: '',
                        },
                        isLoading: false,
                        viewOptions: [
                            { label: 'Day', value: 'day' },
                            { label: 'Week', value: 'week' },
                            { label: 'Month', value: 'month' },
                        ],
                        weekdays: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                    };
                },

                computed: {
                    eventsByDate() {
                        return this.events.reduce((grouped, event) => {
                            if (! grouped[event.date]) {
                                grouped[event.date] = [];
                            }

                            grouped[event.date].push(event);

                            return grouped;
                        }, {});
                    },

                    calendarDays() {
                        if (! this.period.start || ! this.period.end) {
                            return [];
                        }

                        const start = new Date(`${this.period.start}T00:00:00`);
                        const end = new Date(`${this.period.end}T00:00:00`);
                        const cursor = new Date(start);
                        const days = [];

                        if (this.viewType === 'month') {
                            const startDay = start.getDay() || 7;
                            cursor.setDate(start.getDate() - startDay + 1);
                        }

                        const today = this.formatDateForInput(new Date());
                        const finalDate = new Date(end);

                        if (this.viewType === 'month') {
                            const endDay = finalDate.getDay() || 7;
                            finalDate.setDate(end.getDate() + (7 - endDay));
                        }

                        while (cursor <= finalDate) {
                            const date = this.formatDateForInput(cursor);

                            days.push({
                                key: date,
                                date,
                                weekday: this.weekdays[(cursor.getDay() + 6) % 7],
                                dayNumber: cursor.getDate(),
                                inPeriod: cursor >= start && cursor <= end,
                                isToday: date === today,
                            });

                            cursor.setDate(cursor.getDate() + 1);
                        }

                        return days;
                    },

                    periodLabel() {
                        if (! this.period.start || ! this.period.end) {
                            return 'Calendar';
                        }

                        if (this.viewType === 'day') {
                            if (['lge', 'lge_jobs', 'developer'].includes(this.dashboardVariant)) {
                                return this.$admin.formatDate(this.period.start, 'DD/MM/yyyy');
                            }

                            return new Intl.DateTimeFormat('en-US', {
                                weekday: 'long', month: 'short', day: 'numeric', year: 'numeric',
                            }).format(new Date(`${this.period.start}T00:00:00`));
                        }

                        if (this.viewType === 'month') {
                            return new Intl.DateTimeFormat('en-US', {
                                month: 'long',
                                year: 'numeric',
                            }).format(new Date(`${this.period.start}T00:00:00`));
                        }

                        return `${this.shortDate(this.period.start)} - ${this.shortDate(this.period.end)}`;
                    },

                    calendarSubtitle() {
                        return ['developer', 'lge_jobs'].includes(this.dashboardVariant)
                            ? 'Interviews and assessments'
                            : 'Meetings and follow-ups';
                    },
                },

                mounted() {
                    this.getEvents();
                    this.unsubscribeRealtime = window.crmRealtime?.subscribe(() => this.getEvents());
                },
                beforeUnmount() { this.unsubscribeRealtime?.(); },

                methods: {
                    setViewType(viewType) {
                        if (this.viewType === viewType) {
                            return;
                        }

                        this.viewType = viewType;
                        this.getEvents();
                    },

                    movePeriod(direction) {
                        const date = new Date(`${this.currentDate}T00:00:00`);

                        if (this.viewType === 'month') {
                            date.setMonth(date.getMonth() + direction);
                        } else if (this.viewType === 'day') {
                            date.setDate(date.getDate() + direction);
                        } else {
                            date.setDate(date.getDate() + (direction * 7));
                        }

                        this.currentDate = this.formatDateForInput(date);
                        this.getEvents();
                    },

                    resetToday() {
                        this.currentDate = this.formatDateForInput(new Date());
                        this.getEvents();
                    },

                    getEvents() {
                        this.isLoading = true;

                        this.$axios.get(this.calendarUrl, {
                            params: {
                                view_type: this.viewType,
                                date: this.currentDate,
                            },
                        })
                            .then(response => {
                                this.events = (response.data.events || []).sort((a, b) => (a.sort_at || 0) - (b.sort_at || 0));
                                this.period = response.data.period || { start: '', end: '' };
                            })
                            .catch(error => {
                                console.log(error);

                                this.events = [];
                            })
                            .finally(() => {
                                this.isLoading = false;
                            });
                    },

                    visibleEvents(day) {
                        return (this.eventsByDate[day.date] || []).slice(0, this.visibleEventLimit());
                    },

                    hiddenEventCount(day) {
                        return Math.max(0, (this.eventsByDate[day.date] || []).length - this.visibleEventLimit());
                    },

                    visibleEventLimit() {
                        return this.viewType === 'week' ? 4 : 2;
                    },

                    tooltipForDay(day) {
                        const events = this.eventsByDate[day.date] || [];

                        if (! events.length) {
                            return 'No meetings or follow-ups';
                        }

                        return `
                            <div class="grid gap-1 text-left">
                                ${events.map((event) => `
                                    <div>
                                        <div class="font-semibold text-white">${this.escapeHtml(event.type)} · ${this.escapeHtml(event.time_label || '')}</div>
                                        <div class="text-xs text-gray-200">${this.escapeHtml(event.lead_title || event.title || '')}</div>
                                        ${event.description ? `<div class="text-xs text-gray-300">${this.escapeHtml(event.description)}</div>` : ''}
                                    </div>
                                `).join('')}
                            </div>
                        `;
                    },

                    tooltipForEvent(event) {
                        return `
                            <div class="text-left">
                                <div class="mb-1 font-semibold text-white">${this.escapeHtml(event.type)} · ${this.escapeHtml(event.time_label || '')}</div>
                                <div class="mb-1 text-xs text-gray-200">${this.escapeHtml(event.lead_title || event.title || '')}</div>
                                ${event.description ? `<div class="text-xs text-gray-300">${this.escapeHtml(event.description)}</div>` : ''}
                            </div>
                        `;
                    },

                    openEvent(event) {
                        if (event.url) {
                            window.location.href = event.url;
                        }
                    },

                    openLeadEvent(event) {
                        if (event.lead_url) {
                            window.location.href = event.lead_url;
                        }
                    },

                    formatDateForInput(date) {
                        const value = new Date(date);
                        const year = value.getFullYear();
                        const month = `${value.getMonth() + 1}`.padStart(2, '0');
                        const day = `${value.getDate()}`.padStart(2, '0');

                        return `${year}-${month}-${day}`;
                    },

                    shortDate(date) {
                        if (['lge', 'lge_jobs', 'developer'].includes(this.dashboardVariant)) {
                            return this.$admin.formatDate(date, 'DD/MM/yyyy');
                        }

                        return new Intl.DateTimeFormat('en-US', {
                            month: 'short',
                            day: 'numeric',
                        }).format(new Date(`${date}T00:00:00`));
                    },

                    escapeHtml(value) {
                        return String(value || '')
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#039;');
                    },
                },
            });

            app.component('v-sdr-lead-sections', {
                template: '#v-sdr-lead-sections-template',

                props: {
                    sectionsUrl: {
                        type: String,
                        required: true,
                    },
                    showUsFeatures: {
                        type: Boolean,
                        default: true,
                    },
                    showMeetings: {
                        type: Boolean,
                        default: true,
                    },
                    dashboardVariant: {
                        type: String,
                        default: 'sdr',
                    },
                },

                data() {
                    return {
                        todayCalendar: [],
                        calendarFilter: 'all',
                        calendarDate: '',
                        calendarDatePicker: null,
                        summary: {
                            meetings: 0,
                            followups: 0,
                            total: 0,
                        },
                        refreshInterval: null,
                        pages: {
                            'today-calendar': 1,
                        },
                    };
                },

                computed: {
                    layoutColumns() {
                        return [
                            {
                                key: 'today-column',
                                sections: [
                                    {
                                        key: 'today-calendar',
                                        title: this.calendarTitle,
                                        description: this.showMeetings
                                            ? (this.showUsFeatures
                                                ? `${this.calendarDateDescription}.<br>Items with a green border are high priority during 11:00 AM – 4:00 PM in the prospect US timezone.`
                                                : `${this.calendarDateDescription}.`)
                                            : (this.showUsFeatures
                                                ? `${this.calendarFollowupDescription}.<br>Items with a green border are high priority during 11:00 AM – 4:00 PM in the prospect US timezone.`
                                                : `${this.calendarFollowupDescription}.`),
                                        items: this.filteredTodayCalendar,
                                        pageSize: 10,
                                        tall: true,
                                    },
                                ],
                            },
                        ];
                    },

                    filteredTodayCalendar() {
                        const items = this.showMeetings
                            ? this.todayCalendar
                            : this.todayCalendar.filter((item) => item.type !== 'Meeting');

                        if (this.calendarFilter === 'meeting') {
                            return items.filter((item) => ['Meeting', 'Interview'].includes(item.type));
                        }

                        if (this.calendarFilter === 'followup') {
                            return items.filter((item) => ['Follow-up', 'Assessment'].includes(item.type));
                        }

                        return items;
                    },

                    calendarTitle() {
                        return this.isSelectedCalendarDateToday
                            ? "Today's Calendar"
                            : 'Calendar';
                    },

                    calendarDateDescription() {
                        if (this.dashboardVariant === 'lge_jobs') {
                            return this.isSelectedCalendarDateToday
                                ? 'Interviews and assessments due today'
                                : `Interviews and assessments due on ${this.calendarDateLabel}`;
                        }

                        return this.isSelectedCalendarDateToday
                            ? 'Meetings and follow-ups due today'
                            : `Meetings and follow-ups due on ${this.calendarDateLabel}`;
                    },

                    calendarFollowupDescription() {
                        if (this.dashboardVariant === 'lge_jobs') {
                            return this.isSelectedCalendarDateToday
                                ? 'Assessments due today'
                                : `Assessments due on ${this.calendarDateLabel}`;
                        }

                        return this.isSelectedCalendarDateToday
                            ? 'Follow-ups due today'
                            : `Follow-ups due on ${this.calendarDateLabel}`;
                    },

                    calendarDateLabel() {
                        if (! this.calendarDate) {
                            return 'Select Date';
                        }

                        if (['lge', 'lge_jobs', 'developer'].includes(this.dashboardVariant)) {
                            return this.$admin.formatDate(this.calendarDate, 'DD/MM/yyyy');
                        }

                        return new Intl.DateTimeFormat('en-US', {
                            month: 'short',
                            day: 'numeric',
                            year: 'numeric',
                        }).format(new Date(`${this.calendarDate}T00:00:00`));
                    },

                    isSelectedCalendarDateToday() {
                        return this.calendarDate === this.formatDateForInput(new Date());
                    },
                },

                mounted() {
                    this.calendarDate = this.formatDateForInput(new Date());

                    this.$nextTick(() => this.activateCalendarDatePicker());

                    this.getSections();

                    this.unsubscribeRealtime = window.crmRealtime?.subscribe(() => this.getSections(true));
                    this.refreshInterval = setInterval(() => {
                        if (!window.crmRealtime?.isConnected()) this.getSections(true);
                    }, 60000);
                },

                beforeUnmount() {
                    clearInterval(this.refreshInterval);
                    this.calendarDatePicker?.destroy?.();
                    this.unsubscribeRealtime?.();
                },

                methods: {
                    activateCalendarDatePicker() {
                        const calendarDateInput = Array.isArray(this.$refs.calendarDateInput)
                            ? this.$refs.calendarDateInput[0]
                            : this.$refs.calendarDateInput;

                        if (! calendarDateInput || typeof Flatpickr === 'undefined') {
                            return;
                        }

                        this.calendarDatePicker = new Flatpickr(calendarDateInput, {
                            dateFormat: 'Y-m-d',
                            defaultDate: this.calendarDate,
                            clickOpens: false,
                            allowInput: false,
                            onChange: (selectedDates) => {
                                if (! selectedDates.length) {
                                    return;
                                }

                                this.setCalendarDate(this.formatDateForInput(selectedDates[0]));
                            },
                        });
                    },

                    openCalendarDatePicker() {
                        this.calendarDatePicker?.open();
                    },

                    setCalendarDate(date) {
                        if (! date || this.calendarDate === date) {
                            return;
                        }

                        this.calendarDate = date;
                        this.calendarDatePicker?.setDate(date, false);
                        this.pages['today-calendar'] = 1;
                        this.getSections();
                    },

                    moveCalendarDate(days) {
                        const date = new Date(`${this.calendarDate}T00:00:00`);

                        date.setDate(date.getDate() + days);

                        this.setCalendarDate(this.formatDateForInput(date));
                    },

                    formatDateForInput(date) {
                        const value = new Date(date);
                        const year = value.getFullYear();
                        const month = `${value.getMonth() + 1}`.padStart(2, '0');
                        const day = `${value.getDate()}`.padStart(2, '0');

                        return `${year}-${month}-${day}`;
                    },

                    pageFor(key) {
                        return this.pages[key] || 1;
                    },

                    pageSizeFor(section) {
                        return section.pageSize || 5;
                    },

                    totalPages(section) {
                        return Math.max(1, Math.ceil(section.items.length / this.pageSizeFor(section)));
                    },

                    paginatedItems(section) {
                        const pageSize = this.pageSizeFor(section);
                        const start = (this.pageFor(section.key) - 1) * pageSize;

                        return section.items.slice(start, start + pageSize);
                    },

                    paginationLabel(section) {
                        const pageSize = this.pageSizeFor(section);
                        const start = ((this.pageFor(section.key) - 1) * pageSize) + 1;
                        const end = Math.min(this.pageFor(section.key) * pageSize, section.items.length);

                        return `${start}-${end} of ${section.items.length}`;
                    },

                    visiblePages(section) {
                        return Array.from({ length: this.totalPages(section) }, (_, index) => index + 1);
                    },

                    goToPage(key, page) {
                        this.pages[key] = page;
                    },

                    previousPage(key) {
                        this.pages[key] = Math.max(1, this.pageFor(key) - 1);
                    },

                    nextPage(key, section) {
                        this.pages[key] = Math.min(this.totalPages(section), this.pageFor(key) + 1);
                    },

                    setCalendarFilter(filter) {
                        this.calendarFilter = filter;
                        this.pages['today-calendar'] = 1;
                    },

                    isCalendarFilterActive(filter) {
                        return this.calendarFilter === filter;
                    },

                    itemTypeClass(item) {
                        const sourceClass = this.isWarm(item) ? ' warm-source' : '';

                        if (['Meeting', 'Interview'].includes(item.type)) {
                            return `meeting${sourceClass}`;
                        }

                        if (item.type === 'Call') {
                            return `call${sourceClass}`;
                        }

                        return `followup${sourceClass}`;
                    },

                    isWarm(item) {
                        return item.source_group === 'warm'
                            || String(item.source || '').toLowerCase() === 'warm leads';
                    },

                    openItem(item) {
                        if (! item.url) {
                            return;
                        }

                        if (item.lead_url && item.url === item.lead_url) {
                            window.open(item.url, '_blank', 'noopener,noreferrer');

                            return;
                        }

                        window.location.href = item.url;
                    },

                    openLead(item) {
                        if (item.lead_url || item.url) {
                            window.open(item.lead_url || item.url, '_blank', 'noopener,noreferrer');
                        }
                    },

                    getSections(preservePage = false) {
                        this.$axios.get(this.sectionsUrl, {
                            params: {
                                date: this.calendarDate,
                            },
                        })
                            .then(response => {
                                const summary = response.data.summary || {};

                                if (response.data.calendar_date) {
                                    this.calendarDate = response.data.calendar_date;
                                    this.calendarDatePicker?.setDate(this.calendarDate, false);
                                }

                                this.todayCalendar = response.data.today_calendar || [];
                                this.summary = {
                                    meetings: this.showMeetings ? (summary.meetings || 0) : 0,
                                    followups: summary.followups || 0,
                                    total: this.showMeetings ? (summary.total || 0) : (summary.followups || 0),
                                };
                                if (!preservePage) this.pages = {
                                    'today-calendar': 1,
                                };
                            })
                            .catch(error => {
                                console.log(error);

                                this.todayCalendar = [];
                                this.summary = {
                                    meetings: 0,
                                    followups: 0,
                                    total: 0,
                                };
                            });
                    },
                },
            });

            app.component('v-sdr-today-summary', {
                template: '#v-sdr-today-summary-template',

                props: {
                    sectionsUrl: {
                        type: String,
                        required: true,
                    },
                    showMeetings: {
                        type: Boolean,
                        default: true,
                    },
                    dashboardVariant: {
                        type: String,
                        default: 'sdr',
                    },
                },

                data() {
                    return {
                        summary: {
                            meetings: 0,
                            followups: 0,
                            total: 0,
                        },
                        refreshInterval: null,
                    };
                },

                mounted() {
                    this.getSummary();

                    this.unsubscribeRealtime = window.crmRealtime?.subscribe(() => this.getSummary());
                    this.refreshInterval = setInterval(() => {
                        if (!window.crmRealtime?.isConnected()) this.getSummary();
                    }, 60000);
                },

                beforeUnmount() {
                    clearInterval(this.refreshInterval);
                    this.unsubscribeRealtime?.();
                },

                methods: {
                    getSummary() {
                        this.$axios.get(this.sectionsUrl)
                            .then(response => {
                                const summary = response.data.summary || {};

                                this.summary = {
                                    meetings: summary.meetings || 0,
                                    followups: summary.followups || 0,
                                    total: summary.total || 0,
                                };
                            })
                            .catch(error => {
                                console.log(error);

                                this.summary = {
                                    meetings: 0,
                                    followups: 0,
                                    total: 0,
                                };
                            });
                    },
                },
            });

            app.component('v-sdr-call-summary', {
                template: '#v-sdr-call-summary-template',

                props: {
                    summaryUrl: {
                        type: String,
                        required: true,
                    },
                    showMeetings: {
                        type: Boolean,
                        default: true,
                    },
                    roleLabel: {
                        type: String,
                        default: 'SDR',
                    },
                    dashboardVariant: {
                        type: String,
                        default: 'sdr',
                    },
                },

                data() {
                    return {
                        period: 'day',
                        periodOptions: [
                            { label: 'Day', value: 'day' },
                            { label: 'Week', value: 'week' },
                            { label: 'Month', value: 'month' },
                        ],
                        filters: {
                            startDate: '',
                            endDate: '',
                        },
                        rangePicker: null,
                        summary: {
                            period: {
                                start: '',
                                end: '',
                            },
                            calls: {
                                total: 0,
                                answered: 0,
                                answer_rate: 0,
                                answered_average_per_day: 0,
                            },
                            outcomes: {
                                won: 0,
                                lost: 0,
                                won_percent: 0,
                                lost_percent: 0,
                            },
                            meetings: {
                                booked: 0,
                                assigned: 0,
                                attended: 0,
                                attend_rate: 0,
                                percent: 0,
                            },
                            linkedin: {
                                requests: 0,
                                accepted: 0,
                                responses: 0,
                                forwarded: 0,
                                acceptance_rate: 0,
                                response_rate: 0,
                            },
                            bde: {
                                total_created: 0,
                                forwarded: 0,
                                followups: 0,
                            },
                            data_scraper: {
                                created: 0,
                                forwarded: 0,
                                meeting_booked: 0,
                            },
                        },
                    };
                },

                computed: {
                    isBdeDashboard() {
                        return this.dashboardVariant === 'bde';
                    },

                    isLgeDashboard() {
                        return this.dashboardVariant === 'lge';
                    },

                    isLgeJobsDashboard() {
                        return this.dashboardVariant === 'lge_jobs';
                    },

                    isDataScraperDashboard() {
                        return this.dashboardVariant === 'data_scraper';
                    },

                    isCloserDashboard() {
                        return this.dashboardVariant === 'lead_clouser';
                    },

                    periodLabel() {
                        return this.periodOptions.find((option) => option.value === this.period)?.label || 'Day';
                    },

                    displayRangeLabel() {
                        if (['lge', 'lge_jobs', 'developer'].includes(this.dashboardVariant)) {
                            return this.shortDate(this.filters.startDate) + ' to ' + this.shortDate(this.filters.endDate);
                        }

                        return `${this.filters.startDate} to ${this.filters.endDate}`;
                    },

                    rangeLabel() {
                        return this.filters.startDate + ' to ' + this.filters.endDate;
                    },

                    compactRangeLabel() {
                        if (! this.filters.startDate || ! this.filters.endDate) {
                            return 'Date Range';
                        }

                        if (this.filters.startDate === this.filters.endDate) {
                            return ['lge', 'lge_jobs', 'developer'].includes(this.dashboardVariant)
                                ? this.shortDate(this.filters.startDate) : this.filters.startDate;
                        }

                        return `${this.shortDate(this.filters.startDate)} - ${this.shortDate(this.filters.endDate)}`;
                    },
                },

                mounted() {
                    this.filters = this.defaultPeriodDates(this.period);

                    this.$nextTick(() => this.activateRangePicker());

                    this.getSummary();
                    this.unsubscribeRealtime = window.crmRealtime?.subscribe(() => this.getSummary());
                },
                beforeUnmount() {
                    this.unsubscribeRealtime?.();
                    this.rangePicker?.destroy?.();
                },

                watch: {
                    filters: {
                        handler() {
                            this.getSummary();
                        },

                        deep: true,
                    },
                },

                methods: {
                    setPeriod(period) {
                        this.period = period;
                        this.filters = this.defaultPeriodDates(period);
                        this.rangePicker?.setDate([this.filters.startDate, this.filters.endDate], false);
                    },

                    activateRangePicker() {
                        this.rangePicker = new Flatpickr(this.$refs.summaryRangeInput, {
                            mode: 'range',
                            dateFormat: 'Y-m-d',
                            defaultDate: [this.filters.startDate, this.filters.endDate],
                            clickOpens: false,
                            allowInput: false,
                            onChange: (selectedDates) => {
                                if (selectedDates.length < 2) {
                                    return;
                                }

                                this.filters.startDate = this.formatDateForInput(selectedDates[0]);
                                this.filters.endDate = this.formatDateForInput(selectedDates[1]);
                            },
                        });
                    },

                    openRangePicker() {
                        this.rangePicker?.open();
                    },

                    defaultPeriodDates(period) {
                        const now = new Date();
                        let start = new Date(now);
                        let end = new Date(now);

                        if (period === 'week') {
                            const day = now.getDay() || 7;
                            start.setDate(now.getDate() - day + 1);
                            end = new Date(start);
                            end.setDate(start.getDate() + 6);
                        } else if (period === 'month') {
                            start = new Date(now.getFullYear(), now.getMonth(), 1);
                            end = new Date(now.getFullYear(), now.getMonth() + 1, 0);
                        }

                        return {
                            startDate: this.formatDateForInput(start),
                            endDate: this.formatDateForInput(end),
                        };
                    },

                    formatDateForInput(date) {
                        const value = new Date(date);
                        const year = value.getFullYear();
                        const month = `${value.getMonth() + 1}`.padStart(2, '0');
                        const day = `${value.getDate()}`.padStart(2, '0');

                        return `${year}-${month}-${day}`;
                    },

                    shortDate(date) {
                        if (['lge', 'lge_jobs', 'developer'].includes(this.dashboardVariant)) {
                            return this.$admin.formatDate(date, 'DD/MM/yyyy');
                        }

                        const value = new Date(`${date}T00:00:00`);

                        return new Intl.DateTimeFormat('en-US', {
                            month: 'short',
                            day: 'numeric',
                        }).format(value);
                    },

                    getSummary() {
                        this.$axios.get(this.summaryUrl, {
                            params: {
                                period: this.period,
                                start_date: this.filters.startDate,
                                end_date: this.filters.endDate,
                            },
                        })
                            .then(response => {
                                this.summary = response.data;
                            })
                            .catch(error => {
                                console.log(error);
                            });
                    },
                },
            });

        </script>
    @endPushOnce

    @pushOnce('styles')
        <style>
            .sdr-dashboard-split {
                align-items: start;
            }

            .sdr-dashboard-left-scroll {
                max-height: calc(100vh - 150px);
                overflow-y: auto;
                padding-right: 4px;
            }

            .sdr-dashboard-right-static {
                position: sticky;
                top: 16px;
            }

            .sdr-section-count {
                align-items: center;
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 9999px;
                color: #111827;
                display: inline-flex;
                font-size: 12px;
                font-weight: 700;
                height: 28px;
                justify-content: center;
                min-width: 34px;
                padding: 0 10px;
            }

            .sdr-summary-badge {
                align-items: center;
                border: 1px solid transparent;
                border-radius: 9999px;
                cursor: pointer;
                display: inline-flex;
                font-size: 11px;
                font-weight: 700;
                height: 28px;
                padding: 0 10px;
                transition: all 160ms ease;
                white-space: nowrap;
            }

            .sdr-summary-badge:hover,
            .sdr-summary-badge.active {
                border-color: currentColor;
                box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.8);
            }

            .sdr-summary-badge.meeting {
                background: #dbeafe;
                color: #1d4ed8;
            }

            .sdr-summary-badge.followup {
                background: #fee2e2;
                color: #b91c1c;
            }

            .sdr-summary-badge.total {
                background: #f3f4f6;
                color: #111827;
            }

            .dark .sdr-summary-badge.meeting {
                background: rgba(30, 58, 138, 0.45);
                color: #bfdbfe;
            }

            .dark .sdr-summary-badge.followup {
                background: rgba(127, 29, 29, 0.45);
                color: #fecaca;
            }

            .dark .sdr-summary-badge.total {
                background: rgba(55, 65, 81, 0.6);
                color: #e5e7eb;
            }

            .sdr-row-type-badge {
                align-items: center;
                border-radius: 9999px;
                display: inline-flex;
                font-size: 10px;
                font-weight: 800;
                gap: 5px;
                letter-spacing: 0;
                line-height: 1;
                padding: 5px 8px;
                text-transform: uppercase;
                white-space: nowrap;
            }

            .sdr-row-type-badge::before {
                border-radius: 9999px;
                content: "";
                height: 6px;
                width: 6px;
            }

            .sdr-row-type-badge.followup {
                background: #fee2e2;
                color: #b91c1c;
            }

            .sdr-row-type-badge.followup::before {
                background: #ef4444;
            }

            .sdr-row-type-badge.meeting {
                background: #dbeafe;
                color: #1d4ed8;
            }

            .sdr-row-type-badge.meeting::before {
                background: #2563eb;
            }

            .sdr-row-type-badge.call {
                background: #ccfbf1;
                color: #0f766e;
            }

            .sdr-row-type-badge.call::before {
                background: #14b8a6;
            }

            .sdr-row-type-badge.warm-source {
                background: #fee2e2;
                color: #991b1b;
            }

            .sdr-row-type-badge.warm-source::before {
                background: #dc2626;
            }

            .sdr-row-source-badge {
                align-items: center;
                background: #dbeafe;
                border-radius: 9999px;
                color: #1e3a8a;
                display: inline-flex;
                font-size: 10px;
                font-weight: 700;
                line-height: 1;
                padding: 5px 8px;
                white-space: nowrap;
            }

            .sdr-row-source-badge.warm {
                background: #fecaca;
                color: #7f1d1d;
            }

            .sdr-row-card-warm {
                background: #fff7f7;
                border-color: #fecaca !important;
            }

            .sdr-row-card-warm:hover {
                background: #fee2e2 !important;
                border-color: #ef4444 !important;
            }

            .sdr-row-card-priority {
                border-color: #16a34a !important;
                border-width: 3px !important;
            }

            .sdr-row-card-priority:hover {
                border-color: #15803d !important;
            }

            .sdr-priority-legend-swatch {
                border: 3px solid #16a34a;
                border-radius: 4px;
                display: inline-block;
                flex-shrink: 0;
                height: 14px;
                width: 22px;
            }

            .sdr-row-lead-title {
                cursor: pointer;
                overflow-wrap: anywhere;
                text-decoration: none;
                text-underline-offset: 3px;
            }

            .sdr-row-lead-title:hover {
                text-decoration: underline;
            }

            .sdr-row-time-badge {
                align-items: center;
                align-self: flex-end;
                background: #fff7ed;
                border: 1px solid #fed7aa;
                border-radius: 9999px;
                color: #ea580c;
                display: inline-flex;
                flex-shrink: 0;
                font-size: 11px;
                font-weight: 800;
                height: 28px;
                justify-content: center;
                line-height: 1;
                padding: 0 10px;
                white-space: nowrap;
            }

            .sdr-row-time-badge-us {
                background: #eff6ff;
                border-color: #bfdbfe;
                color: #1d4ed8;
            }

            .sdr-dashboard-calendar-day {
                border-bottom: 1px solid #e5e7eb;
                border-right: 1px solid #e5e7eb;
                min-width: 0;
                overflow: hidden;
                padding: 8px;
            }

            .sdr-dashboard-calendar-scroll {
                overflow-x: auto;
                padding-bottom: 2px;
            }

            .sdr-dashboard-calendar-board {
                border-left: 1px solid #e5e7eb;
                border-top: 1px solid #e5e7eb;
                min-width: 900px;
            }

            .sdr-dashboard-calendar-grid {
                display: grid;
                grid-template-columns: repeat(7, minmax(0, 1fr));
                width: 100%;
            }

            .sdr-dashboard-calendar-weekday-row {
                background: #f3f4f6;
                border-bottom: 1px solid #e5e7eb;
                display: grid;
                grid-template-columns: repeat(7, minmax(0, 1fr));
                width: 100%;
            }

            .sdr-dashboard-calendar-weekday {
                border-right: 1px solid #e5e7eb;
                color: #4b5563;
                font-size: 11px;
                font-weight: 800;
                letter-spacing: 0;
                padding: 8px;
                text-align: center;
                text-transform: uppercase;
            }

            .sdr-dashboard-calendar-day-header {
                align-items: center;
                display: flex;
                gap: 8px;
                justify-content: space-between;
                margin-bottom: 8px;
            }

            .sdr-dashboard-calendar-day-month {
                min-height: 92px;
            }

            .sdr-dashboard-calendar-day-muted {
                background: #e5e7eb;
                color: #6b7280;
            }

            .sdr-dashboard-calendar-day-week {
                min-height: 235px;
            }

            .sdr-dashboard-calendar-events {
                display: grid;
                gap: 6px;
                min-width: 0;
            }

            .sdr-dashboard-calendar-event {
                box-sizing: border-box;
                border-radius: 6px;
                display: grid;
                font-size: 12px;
                gap: 2px;
                grid-template-columns: minmax(0, 1fr);
                line-height: 1.25;
                max-width: 100%;
                min-height: 26px;
                min-width: 0;
                overflow: hidden;
                padding: 5px 7px;
                text-align: left;
                transition: all 160ms ease;
                width: 100%;
            }

            .sdr-dashboard-calendar-event span {
                max-width: 100%;
                min-width: 0;
                overflow: hidden;
            }

            .sdr-dashboard-calendar-event .event-time-type {
                font-weight: 700;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .sdr-dashboard-calendar-event .event-title {
                display: -webkit-box;
                line-height: 1.2;
                overflow-wrap: anywhere;
                -webkit-box-orient: vertical;
                -webkit-line-clamp: 2;
            }

            .sdr-dashboard-calendar-event.meeting {
                background: #dbeafe;
                color: #1d4ed8;
            }

            .sdr-dashboard-calendar-event.meeting-attended {
                background: #dcfce7;
                color: #15803d;
                border: 1px solid #22c55e;
            }

            .sdr-dashboard-calendar-event.followup {
                background: #fee2e2;
                color: #b91c1c;
            }

            .sdr-dashboard-calendar-event.assessment {
                background: #ede9fe;
                color: #6d28d9;
            }

            .sdr-dashboard-calendar-event:hover {
                filter: brightness(0.97);
            }

            .dark .sdr-section-count {
                background: #111827;
                border-color: #1f2937;
                color: #e5e7eb;
            }

            .dark .sdr-row-type-badge.followup {
                background: rgba(127, 29, 29, 0.35);
                color: #fca5a5;
            }

            .dark .sdr-row-type-badge.meeting {
                background: rgba(30, 64, 175, 0.35);
                color: #bfdbfe;
            }

            .dark .sdr-dashboard-calendar-event.meeting-attended {
                background: rgba(22, 163, 74, 0.28);
                border-color: #22c55e;
                color: #bbf7d0;
            }

            .dark .sdr-row-type-badge.warm-source {
                background: rgba(127, 29, 29, 0.55);
                color: #fecaca;
            }

            .dark .sdr-row-source-badge {
                background: rgba(30, 58, 138, 0.45);
                color: #bfdbfe;
            }

            .dark .sdr-row-source-badge.warm {
                background: rgba(127, 29, 29, 0.45);
                color: #fecaca;
            }

            .dark .sdr-row-card-warm {
                background: rgba(127, 29, 29, 0.16);
                border-color: rgba(248, 113, 113, 0.35) !important;
            }

            .dark .sdr-row-card-warm:hover {
                background: rgba(127, 29, 29, 0.28) !important;
                border-color: rgba(248, 113, 113, 0.7) !important;
            }

            .dark .sdr-row-card-priority {
                border-color: #22c55e !important;
            }

            .dark .sdr-row-card-priority:hover {
                border-color: #4ade80 !important;
            }

            .dark .sdr-row-time-badge {
                background: rgba(124, 45, 18, 0.28);
                border-color: rgba(251, 146, 60, 0.35);
                color: #fdba74;
            }

            .dark .sdr-row-time-badge-us {
                background: rgba(30, 64, 175, 0.28);
                border-color: rgba(147, 197, 253, 0.35);
                color: #93c5fd;
            }

            .dark .sdr-dashboard-calendar-board,
            .dark .sdr-dashboard-calendar-day,
            .dark .sdr-dashboard-calendar-weekday-row,
            .dark .sdr-dashboard-calendar-weekday {
                border-color: #1f2937;
            }

            .dark .sdr-dashboard-calendar-weekday-row {
                background: #111827;
            }

            .dark .sdr-dashboard-calendar-weekday {
                color: #d1d5db;
            }

            .dark .sdr-dashboard-calendar-day-muted {
                background: #1f2937;
                color: #9ca3af;
            }

            .dark .sdr-dashboard-calendar-event.meeting {
                background: rgba(30, 64, 175, 0.35);
                color: #bfdbfe;
            }

            .dark .sdr-dashboard-calendar-event.assessment {
                background: rgba(109, 40, 217, 0.28);
                color: #ddd6fe;
            }

            .dark .sdr-dashboard-calendar-event.followup {
                background: rgba(127, 29, 29, 0.35);
                color: #fca5a5;
            }

            @media (max-width: 1279px) {
                .sdr-dashboard-left-scroll {
                    max-height: none;
                    overflow-y: visible;
                    padding-right: 0;
                }

                .sdr-dashboard-right-static {
                    position: static;
                }
            }

        </style>
    @endPushOnce
</x-admin::layouts>
