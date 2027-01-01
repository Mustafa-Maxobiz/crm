<x-admin::layouts>
    <x-slot:title>{{ $member ? $member['name'].' — Team Performance' : 'Team Performance' }}</x-slot>
    <div class="flex min-w-0 flex-col gap-4">
        <header class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <div class="min-w-0">
                <a href="{{ route('admin.job_applications.dashboard') }}" class="text-sm font-medium text-brandColor hover:underline">LGE Jobs Dashboard</a>
                @if($member)
                    <span class="px-1 text-gray-500">/</span>
                    <a href="{{ route('admin.job_applications.team_performance.index', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="text-sm font-medium text-brandColor hover:underline">Team Performance</a>
                @endif
                <h1 class="mt-2 break-words text-2xl font-bold text-gray-900 dark:text-white">{{ $member ? $member['name'] : 'Team Performance' }}</h1>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $member ? 'Individual applications, recorded work and activity history.' : 'Review team workload and the work completed by each LGE Jobs user.' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($member)
                    <a class="secondary-button" href="{{ route('admin.job_applications.index', ['view_type' => 'table', 'team_member_id' => $member['id']]) }}">Application Table</a>
                    <a class="primary-button" href="{{ route('admin.job_applications.index', ['view_type' => 'kanban', 'team_member_id' => $member['id']]) }}">Open Pipeline</a>
                @else
                    <a class="secondary-button" href="{{ route('admin.job_applications.index') }}">Job Applications</a>
                @endif
            </div>
        </header>

        <form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-gray-900 dark:text-white">Performance period</p>
                <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">Date filters apply to recorded work and period outcomes; current workload remains an all-time snapshot.</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach(['Today' => [now()->startOfDay(), now()->endOfDay()], 'This Week' => [now()->startOfWeek(), now()->endOfWeek()], 'This Month' => [now()->startOfMonth(), now()->endOfMonth()]] as $label => [$start, $end])
                        <a class="{{ $from->toDateString() === $start->toDateString() && $to->toDateString() === $end->toDateString() ? 'primary-button' : 'secondary-button' }}" href="{{ url()->current().'?'.http_build_query(['from' => $start->toDateString(), 'to' => $end->toDateString()]) }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <label class="grid gap-1 text-sm font-medium dark:text-white">From
                <input type="date" name="from" value="{{ $from->toDateString() }}" required class="h-10 rounded-md border border-gray-200 bg-white px-3 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
            </label>
            <label class="grid gap-1 text-sm font-medium dark:text-white">To
                <input type="date" name="to" value="{{ $to->toDateString() }}" required class="h-10 rounded-md border border-gray-200 bg-white px-3 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
            </label>
            <button type="submit" class="primary-button">Apply Dates</button>
            @error('from')<p class="text-xs text-red-600 dark:text-red-300">{{ $message }}</p>@enderror
            @error('to')<p class="text-xs text-red-600 dark:text-red-300">{{ $message }}</p>@enderror
        </form>

        @php($initialHtml = view('admin::job-applications.team-performance.content', ['summary' => $summary, 'member' => $member, 'from' => $from, 'to' => $to, 'applications' => $applications ?? null, 'followups' => $followups ?? null, 'activities' => $activities ?? null])->render())
        <v-job-team-performance :initial-html="@js($initialHtml)"></v-job-team-performance>
    </div>

    @pushOnce('scripts')
        <script type="text/x-template" id="v-job-team-performance-template">
            <div>
                <p v-if="failed" role="status" class="mb-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-gray-800 dark:text-amber-200">
                    @{{ denied ? 'This team performance view is no longer available.' : 'Live refresh failed. Showing the last loaded information.' }}
                    <a v-if="!denied" href="" class="font-semibold underline">Refresh</a>
                </p>
                <div v-html="html" data-team-performance-live></div>
            </div>
        </script>
        <script type="module">
            app.component('v-job-team-performance', {
                template: '#v-job-team-performance-template',
                props: { initialHtml: { type: String, required: true } },
                data() { return { html: this.initialHtml, failed: false, denied: false, refreshVersion: 0 }; },
                mounted() {
                    this.unsubscribe = window.crmRealtime?.subscribe(() => this.queueRefresh());
                    window.addEventListener('focus', this.queueRefresh);
                    this.clockTimer = setInterval(() => this.queueRefresh(), 60000);
                },
                beforeUnmount() {
                    this.unsubscribe?.();
                    window.removeEventListener('focus', this.queueRefresh);
                    clearTimeout(this.refreshTimer);
                    clearInterval(this.clockTimer);
                    this.controller?.abort();
                },
                methods: {
                    queueRefresh() {
                        if (document.visibilityState !== 'visible' || this.denied) return;
                        clearTimeout(this.refreshTimer);
                        this.refreshTimer = setTimeout(() => this.refresh(), 250);
                    },
                    async refresh() {
                        const version = ++this.refreshVersion;
                        this.controller?.abort();
                        this.controller = new AbortController();
                        const url = new URL(window.location.href);
                        url.searchParams.set('fragment', '1');
                        try {
                            const response = await fetch(url, {
                                credentials: 'same-origin',
                                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                                cache: 'no-store',
                                signal: this.controller.signal,
                            });
                            if (version !== this.refreshVersion) return;
                            if (response.redirected || [401,403,404,419].includes(response.status)) {
                                this.html = '';
                                this.denied = this.failed = true;
                                return;
                            }
                            if (!response.ok || response.headers.get('X-Job-Team-Performance') !== '1') throw new Error('Refresh failed');
                            const html = await response.text();
                            if (version !== this.refreshVersion) return;
                            this.html = html;
                            this.failed = false;
                        } catch (error) {
                            if (error.name !== 'AbortError' && version === this.refreshVersion) this.failed = true;
                        }
                    },
                },
            });
        </script>
    @endPushOnce
</x-admin::layouts>
