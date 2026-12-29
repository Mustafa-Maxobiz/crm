<x-admin::layouts>
    <x-slot:title>Archived Leads</x-slot>

    <div class="flex flex-col gap-4">
        <div class="flex items-center justify-between rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
            <div class="flex flex-col gap-2">
                <x-admin::breadcrumbs name="settings.archived_leads" />
                <div class="text-xl font-bold dark:text-white">Archived Leads</div>
                <p class="text-gray-500">Leads archived automatically after reaching the configured follow-up attempt limit.</p>
            </div>
        </div>

        <x-admin::datagrid :src="route('admin.settings.archived_leads.index')" fixed-height />
    </div>
</x-admin::layouts>
