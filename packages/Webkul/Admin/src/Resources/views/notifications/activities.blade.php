<x-admin::layouts>
    <x-slot:title>{{ __('admin::notifications.activities') }}</x-slot:title>
    <div class="min-w-0 space-y-4">
        <h1 class="text-2xl font-bold dark:text-white">{{ __('admin::notifications.activities') }}</h1>
        <nav class="flex gap-4 border-b border-gray-200 dark:border-gray-800">
            <a class="px-3 py-3 text-gray-600 hover:text-brandColor dark:text-gray-300" href="{{ route('admin.notifications.index') }}">{{ __('admin::notifications.title') }}</a>
            <a class="border-b-2 border-brandColor px-3 py-3 font-semibold text-brandColor" aria-current="page" href="{{ route('admin.notifications.activities') }}">{{ __('admin::notifications.activities') }}</a>
        </nav>
        <form method="GET" class="flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <label class="flex flex-col gap-1 text-sm">
                {{ __('admin::notifications.status') }}
                <select name="status" class="rounded-md border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-800">
                    @foreach (__('admin::notifications.statuses') as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm">
                {{ __('admin::notifications.period') }}
                <select name="period" id="crm-activity-period" class="rounded-md border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-800" onchange="document.getElementById('crm-activity-dates').classList.toggle('hidden', this.value !== 'custom'); document.querySelectorAll('#crm-activity-dates input').forEach(input => input.required = this.value === 'custom')">
                    @foreach (__('admin::notifications.periods') as $key => $label)
                        <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div id="crm-activity-dates" class="flex flex-wrap gap-2 {{ $period === 'custom' ? '' : 'hidden' }}">
                <label class="flex flex-col gap-1 text-sm">From<input name="from" type="date" value="{{ $period === 'custom' ? $from : '' }}" @required($period === 'custom') class="rounded-md border border-gray-300 bg-white p-2 dark:border-gray-700 dark:bg-gray-800"></label>
                <label class="flex flex-col gap-1 text-sm">To<input name="to" type="date" value="{{ $period === 'custom' ? $to : '' }}" @required($period === 'custom') class="rounded-md border border-gray-300 bg-white p-2 dark:border-gray-700 dark:bg-gray-800"></label>
            </div>
            <button type="submit" class="primary-button">{{ __('admin::notifications.apply') }}</button>
        </form>
        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 dark:bg-gray-800"><tr><th class="p-3">Activity</th><th class="p-3">Type</th><th class="p-3">{{ __('admin::notifications.status') }}</th><th class="p-3">{{ __('admin::notifications.scheduled-at') }}</th><th class="p-3"></th></tr></thead>
                <tbody v-pre class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($items as $item)
                        <tr>
                            <td class="p-3"><div class="font-semibold">{{ $item->title }}</div><div class="text-xs text-gray-500">{{ __('admin::notifications.sources.'.$item->source) }}</div></td>
                            <td class="p-3">{{ str($item->type)->replace('_', ' ')->title() }}</td>
                            <td class="p-3"><span class="rounded-full px-2 py-1 text-xs {{ match($item->status) { 'overdue' => 'bg-red-100 text-red-700', 'completed' => 'bg-green-100 text-green-700', 'in_progress' => 'bg-blue-100 text-blue-700', default => 'bg-gray-100 text-gray-700' } }}">{{ __('admin::notifications.statuses.'.$item->status) }}</span></td>
                            <td class="p-3">{{ $item->due_at ? \Carbon\Carbon::parse($item->due_at)->format($dateTimeFormat ?? 'M d, Y g:i A') : '—' }}</td>
                            <td class="p-3">@if ($item->url)<a class="text-brandColor hover:underline" href="{{ $item->url }}">{{ __('admin::notifications.view-details') }}</a>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-8 text-center text-gray-500">{{ __('admin::notifications.no-activities') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-3">{{ $items->links() }}</div>
        </div>
    </div>
</x-admin::layouts>
