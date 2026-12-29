<x-admin::layouts>
    <x-slot:title>@lang('admin::app.developer.dashboard')</x-slot:title>

    <div class="min-w-0 space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold">@lang('admin::app.developer.dashboard')</h1>
                <p class="mt-1 text-sm text-gray-500">@lang('admin::app.developer.dashboard-help')</p>
            </div>
            <a class="secondary-button shrink-0" href="{{ route('admin.developer.activities.index') }}">@lang('admin::app.developer.view-all-activities')</a>
        </header>

        <div id="crm-developer-live-summary" class="sdr-dashboard-split mt-4 grid grid-cols-2 gap-4 max-xl:grid-cols-1">
            <section class="sdr-dashboard-left-scroll min-w-0 rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 p-3 dark:border-gray-800">
                    <div class="grid gap-1">
                        <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Today's Schedule</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Interviews and assessments assigned to you today.</p>
                    </div>
                    <a class="secondary-button" href="{{ route('admin.developer.calendar', ['mode' => 'day', 'date' => now(config('app.timezone'))->toDateString()]) }}">View day</a>
                </div>
                <div class="grid grid-cols-3 gap-2.5 border-b border-gray-200 p-3 dark:border-gray-800 max-sm:grid-cols-1">
                    @foreach(['interviews_today' => 'Interviews', 'assessments_due_today' => 'Assessments due', 'interviews_completed_today' => 'Completed today'] as $key => $label)
                        <article class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                            <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">{{ $label }}</p>
                            <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">{{ $metrics[$key] ?? 0 }}</p>
                        </article>
                    @endforeach
                </div>
                <div class="p-3">
                    @forelse($todaySchedule as $event)
                        @php
                            $eventAt = $event->type === 'interview'
                                ? ($event->scheduled_start ?? $event->scheduled_end)
                                : $event->deadline;
                            $overdueAt = $event->type === 'interview'
                                ? ($event->scheduled_end ?? $event->scheduled_start)
                                : $event->deadline;
                            $isOverdue = $overdueAt && $overdueAt->isPast();
                        @endphp
                        <a href="{{ route('admin.developer.activities.show', $event->id) }}" class="group flex flex-wrap items-center gap-3 border-b border-gray-100 py-3 last:border-b-0 dark:border-gray-800">
                            <div class="w-24 shrink-0 text-sm font-semibold text-gray-700 dark:text-gray-200">{{ $eventAt?->format('g:i A') ?: '--' }}</div>
                            <div class="h-10 w-1 shrink-0 rounded-full {{ $event->type === 'interview' ? 'bg-blue-500' : 'bg-violet-500' }}"></div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-semibold uppercase {{ $event->type === 'interview' ? 'text-blue-600' : 'text-violet-600' }}">{{ ucfirst($event->type) }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-xs {{ $isOverdue ? 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300' : 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300' }}">{{ $isOverdue ? 'Overdue' : ($event->status === 'in_progress' ? 'In Progress' : 'Scheduled') }}</span>
                                </div>
                                <p class="mt-1 break-words font-medium text-gray-800 group-hover:text-brandColor dark:text-white">{{ $event->title }}</p>
                                <p class="break-words text-sm text-gray-500">{{ $event->application?->company_name }} · {{ $event->application?->position }}</p>
                            </div>
                            <span class="text-sm font-medium text-brandColor">View <span aria-hidden="true">→</span></span>
                        </a>
                    @empty
                        <div class="rounded-md border border-dashed border-gray-200 p-8 text-center dark:border-gray-800">
                            <p class="font-semibold text-gray-700 dark:text-gray-200">No records found.</p>
                            <p class="mt-1 text-sm text-gray-500">Assigned interviews and assessment deadlines will appear here.</p>
                        </div>
                    @endforelse
                </div>
            </section>

            <div class="sdr-dashboard-right-static grid min-w-0 content-start gap-4">
                <section class="rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-200 p-3 dark:border-gray-800">
                        <div><h2 class="text-lg font-semibold text-gray-800 dark:text-white">Activity Summary</h2><p class="text-sm text-gray-500 dark:text-gray-400">Your interview, assessment and hiring performance.</p></div>
                        <form method="GET" action="{{ route('admin.developer.dashboard') }}" class="flex flex-wrap items-center justify-end gap-2">
                            <div class="flex flex-wrap items-center gap-1 rounded-lg border border-gray-200 p-1 dark:border-gray-700">
                                @foreach(['today' => 'Today', 'week' => 'Week', 'month' => 'Month', 'custom' => 'Selected dates'] as $value => $label)
                                    <button @if($value === 'custom') id="show-custom-date-filters" type="button" onclick="document.getElementById('custom-date-range-fields').style.display='flex'; document.querySelectorAll('#custom-date-range-fields input[type=date]').forEach(input => input.required = true);" @else type="submit" name="period" value="{{ $value }}" @endif class="rounded-md px-3 py-1.5 text-xs font-semibold transition {{ $period === $value ? 'bg-brandColor text-white' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' }}">{{ $label }}</button>
                                @endforeach
                            </div>
                                <div id="custom-date-range-fields" class="flex flex-wrap items-center gap-2" style="{{ $period === 'custom' ? '' : 'display:none' }}">
                                    <input type="date" name="date_from" value="{{ $dateFrom }}" @if($period === 'custom') required @endif class="h-9 rounded-md border border-gray-300 px-2 text-xs dark:border-gray-700 dark:bg-gray-800">
                                    <span class="text-xs text-gray-500">to</span>
                                    <input type="date" name="date_to" value="{{ $dateTo }}" @if($period === 'custom') required @endif class="h-9 rounded-md border border-gray-300 px-2 text-xs dark:border-gray-700 dark:bg-gray-800">
                                    <button type="submit" name="period" value="custom" class="primary-button !min-h-9 !px-3 !py-1.5 text-xs">Apply</button>
                                </div>
                        </form>
                    </div>
                    <div class="grid grid-cols-3 gap-3 p-3 max-lg:grid-cols-2 max-sm:grid-cols-1">
                        @foreach(['interviews_assigned' => 'Interviews assigned', 'interviews_completed' => 'Interviews completed', 'assessments_assigned' => 'Assessments assigned', 'assessments_completed' => 'Assessments completed', 'applications_worked' => 'Applications Worked', 'overdue_assessments' => 'Overdue assessments'] as $key => $label)
                            <article class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                                <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">{{ $label }}</p>
                                <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white">{{ $metrics[$key] ?? 0 }}</p>
                            </article>
                        @endforeach
                    </div>
                </section>

                <section class="rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                    <div class="border-b border-gray-200 p-3 dark:border-gray-800">
                        <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Hiring Outcomes</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Outcomes for applications where you completed assigned work.</p>
                    </div>
                    <div class="grid grid-cols-3 gap-3 p-3 max-sm:grid-cols-1">
                        @foreach(['won_applications' => 'Won Applications', 'lost_applications' => 'Lost Applications', 'win_ratio' => 'Win ratio'] as $key => $label)
                            <article class="rounded-md border border-gray-200 p-3 dark:border-gray-800">
                                <p class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">{{ $label }}</p>
                                <p class="mt-2 text-2xl font-semibold {{ $key === 'won_applications' ? 'text-green-600' : ($key === 'lost_applications' ? 'text-red-600' : 'text-gray-800 dark:text-white') }}">{{ $metrics[$key] ?? 0 }}{{ $key === 'win_ratio' ? '%' : '' }}</p>
                            </article>
                        @endforeach
                    </div>
                </section>
            </div>
        </div>

        <div class="mt-4">
            <v-sdr-dashboard-calendar
                calendar-url="{{ route('admin.dashboard.calendar_events', ['variant' => 'developer']) }}"
                dashboard-variant="developer"
                default-view="week"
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
        @include('admin::developer._dashboard_calendar_styles')
        @include('admin::developer._dashboard_calendar')

        <section class="min-w-0 rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">@lang('admin::app.developer.assigned-work')</h2>
                <a class="text-blue-600" href="{{ route('admin.developer.activities.index') }}">@lang('admin::app.developer.view-all-activities')</a>
            </div>
            @include('admin::developer._work_table', ['items' => $work])
        </section>

        <section class="min-w-0 rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">@lang('admin::app.developer.notifications')</h2>
                <a class="text-blue-600" href="{{ route('admin.developer.notifications.index') }}">@lang('admin::app.developer.open-inbox')</a>
            </div>
            <ul class="min-w-0 space-y-2">
                @forelse($notifications as $notification)
                    @php($payload = json_decode($notification->payload, true) ?: [])
                    <li class="min-w-0 border-t pt-2">
                        <a class="break-words text-blue-600" href="{{ $payload['url'] ?? '#' }}">{{ ucfirst(str_replace('_', ' ', $payload['type'] ?? 'Activity')) }}: {{ $payload['title'] ?? 'Developer activity' }}</a>
                        <span class="text-xs text-gray-500"> · {{ $notification->created_at }}</span>
                    </li>
                @empty
                    <li class="text-gray-500">@lang('admin::app.developer.no-recent-notifications')</li>
                @endforelse
            </ul>
        </section>
    </div>
    @pushOnce('scripts')
        <script>
            window.addEventListener('load', () => {
                let refreshing = false;
                let pending = false;
                const refresh = async () => {
                    const region = document.getElementById('crm-developer-live-summary');
                    if (!region) return;
                    if (refreshing || region.contains(document.activeElement) && document.activeElement.matches('input,select,textarea,button')) {
                        pending = true;
                        return;
                    }
                    refreshing = true;
                    pending = false;
                    try {
                        const response = await fetch(window.location.href, {headers: {'Accept': 'text/html'}, cache: 'no-store'});
                        if (!response.ok || response.redirected) return;
                        const parsed = new DOMParser().parseFromString(await response.text(), 'text/html');
                        const next = parsed.getElementById('crm-developer-live-summary');
                        if (next && !region.contains(document.activeElement)) {
                            const scroll = region.querySelector('.sdr-dashboard-left-scroll')?.scrollTop || 0;
                            region.replaceChildren(...Array.from(next.children, child => document.importNode(child, true)));
                            const left = region.querySelector('.sdr-dashboard-left-scroll');
                            if (left) left.scrollTop = scroll;
                        } else if (next) pending = true;
                    } catch (error) { /* preserve existing content on a transient error */ }
                    finally { refreshing = false; }
                };
                window.crmRealtime?.subscribe(refresh);
                document.addEventListener('focusout', () => { if (pending && !refreshing) setTimeout(refresh, 100); });
            }, {once: true});
        </script>
    @endPushOnce
</x-admin::layouts>
