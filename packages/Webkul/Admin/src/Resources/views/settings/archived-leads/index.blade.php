<x-admin::layouts>
    <x-slot:title>Archived Leads</x-slot>

    @php
        $tab = $activeTab ?? (request('tab') === 'job_applications' ? 'job_applications' : 'leads');
    @endphp

    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
            <div class="flex flex-col gap-2">
                <x-admin::breadcrumbs name="settings.archived_leads" />
                <div class="text-xl font-bold dark:text-white">Archived Leads</div>
                <p class="text-gray-500">Leads and job applications archived automatically by retention rules.</p>
            </div>

            <div class="flex items-center gap-2">
                <a
                    href="{{ route('admin.settings.archived_leads.index', ['tab' => 'leads']) }}"
                    class="{{ $tab === 'leads' ? 'primary-button' : 'secondary-button' }}"
                >
                    Archived Leads
                </a>
                <a
                    href="{{ route('admin.settings.archived_leads.index', ['tab' => 'job_applications']) }}"
                    class="{{ $tab === 'job_applications' ? 'primary-button' : 'secondary-button' }}"
                >
                    Archived Job Applications
                </a>
            </div>
        </div>

        @if($tab === 'job_applications')
            <x-admin::datagrid :src="route('admin.settings.archived_leads.job_applications.index')" fixed-height />
        @else
            <x-admin::datagrid :src="route('admin.settings.archived_leads.index')" fixed-height />
        @endif
    </div>
</x-admin::layouts>
