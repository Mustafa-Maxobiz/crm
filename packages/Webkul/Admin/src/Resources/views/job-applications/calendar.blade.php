<x-admin::layouts>
    <x-slot:title>Job Applications Calendar</x-slot>
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-900">
            <div><x-admin::breadcrumbs name="dashboard" /><h1 class="mt-1 text-xl font-bold text-gray-800 dark:text-white">Calendar</h1><p class="mt-1 text-sm text-gray-500">Interviews and assessment deadlines across your visible applications.</p></div>
            <a href="{{ route('admin.job_applications.dashboard') }}" class="secondary-button">Dashboard</a>
        </div>
        <v-sdr-dashboard-calendar calendar-url="{{ route('admin.dashboard.calendar_events', ['variant' => 'lge_jobs']) }}" dashboard-variant="lge_jobs" default-view="week">
            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900"><div class="light-shimmer-bg dark:shimmer h-[480px] rounded-md"></div></div>
        </v-sdr-dashboard-calendar>
    </div>
    @include('admin::developer._dashboard_calendar_styles')
    @include('admin::developer._dashboard_calendar')
</x-admin::layouts>
