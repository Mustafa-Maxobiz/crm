<x-admin::layouts>
    <x-slot:title>@lang('admin::app.developer.calendar')</x-slot:title>

    <div class="min-w-0">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <x-admin::breadcrumbs name="dashboard" />
                <h1 class="mt-1 text-2xl font-semibold text-gray-800 dark:text-white">My Calendar</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Your assigned interviews and assessment deadlines.</p>
            </div>
            <a href="{{ route('admin.developer.activities.index') }}" class="secondary-button">My Activities</a>
        </div>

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
</x-admin::layouts>
