<x-admin::layouts>
    <x-slot:title>{{ __('admin::app.developer.my-activities') }}</x-slot:title>
    {!! view_render_event('admin.activities.index.activities.before') !!}

    <div class="flex flex-col gap-4">
        <div class="flex items-center justify-between rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
            <div class="flex flex-col gap-2">
                <div class="flex items-center gap-2 text-sm text-gray-500">
                    <a href="{{ route('admin.developer.dashboard') }}" class="hover:text-brandColor">Dashboard</a>
                    <span>/</span>
                    <span>My Activities</span>
                </div>
                <div class="text-xl font-bold dark:text-white">My Activities</div>
            </div>
            <div class="flex items-center gap-1">
                <span class="rounded-md bg-gray-200 p-2 text-2xl text-gray-800 dark:bg-gray-800 dark:text-white" title="List view"><i class="icon-list"></i></span>
                <a href="{{ route('admin.developer.calendar') }}" class="rounded-md p-2 text-2xl text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800" title="Calendar view"><i class="icon-calendar"></i></a>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.developer.activities.index') }}" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                <div class="relative min-w-[220px] flex-1">
                    <span class="icon-search pointer-events-none absolute top-1/2 -translate-y-1/2 text-xl text-gray-400 ltr:left-3 rtl:right-3"></span>
                    <input name="search" value="{{ $search }}" placeholder="Search by title, company or position..." class="h-10 w-full rounded-md border border-gray-300 bg-white py-2 ltr:pl-10 ltr:pr-3 rtl:pr-10 rtl:pl-3 dark:border-gray-700 dark:bg-gray-800">
                </div>
                <select name="filter" class="h-10 min-w-[170px] rounded-md border border-gray-300 bg-white px-3 dark:border-gray-700 dark:bg-gray-800">
                    @foreach(['all' => 'All activities', 'interviews' => 'Interviews', 'assessments' => 'Assessments', 'upcoming' => 'Upcoming', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'overdue' => 'Overdue'] as $key => $label)
                        <option value="{{ $key }}" @selected($filter === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="primary-button h-10">Filter</button>
                @if($search !== '' || $filter !== 'all')
                    <a href="{{ route('admin.developer.activities.index') }}" class="secondary-button h-10">Clear</a>
                @endif
            </div>
            <div class="flex shrink-0 items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                <span>Per Page</span>
                <select name="per_page" class="h-10 rounded-md border border-gray-300 bg-white px-2 dark:border-gray-700 dark:bg-gray-800" onchange="this.form.submit()">
                    @foreach([10,20,50,100] as $size)<option value="{{ $size }}" @selected($items->perPage() === $size)>{{ $size }}</option>@endforeach
                </select>
                <span>{{ $items->firstItem() ?? 0 }} - {{ $items->lastItem() ?? 0 }} of {{ $items->total() }}</span>
            </div>
        </form>

        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] table-auto border-collapse text-left dark:text-gray-200">
                    <thead class="bg-gray-50 text-sm dark:bg-gray-800">
                        <tr class="border-b border-gray-200 dark:border-gray-700">
                            <th class="px-4 py-3 font-semibold">ID / Activity / Assigned</th>
                            <th class="px-4 py-3 font-semibold">Type</th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                            <th class="px-4 py-3 font-semibold">Company / Position</th>
                            <th class="px-4 py-3 font-semibold">Schedule / Deadline</th>
                            <th class="px-4 py-3 text-right font-semibold">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm dark:divide-gray-800">
                        @forelse($items as $item)
                            @php($due = $item->type === 'interview' ? $item->scheduled_start : $item->deadline)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/60">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-gray-800 dark:text-white">#{{ $item->id }} · {{ $item->title }}</div>
                                    <div class="mt-1 text-xs text-gray-500">Assigned {{ $item->created_at?->format('d/m/Y') }}</div>
                                </td>
                                <td class="px-4 py-3"><span class="rounded-full px-2 py-1 text-xs font-semibold {{ $item->type === 'interview' ? 'bg-blue-50 text-blue-700' : 'bg-violet-50 text-violet-700' }}">{{ ucfirst($item->type) }}</span></td>
                                <td class="px-4 py-3">
                                    @php($isOverdue = in_array($item->status, ['scheduled','in_progress'], true) && $due?->isPast())
                                    <span class="rounded-full px-2 py-1 text-xs {{ $item->status === 'completed' ? 'bg-green-50 text-green-700' : ($isOverdue ? 'bg-red-50 text-red-700' : ($item->status === 'cancelled' ? 'bg-gray-100 text-gray-600' : 'bg-amber-50 text-amber-700')) }}">{{ $isOverdue ? 'Overdue' : str($item->status)->replace('_', ' ')->title() }}</span>
                                </td>
                                <td class="px-4 py-3"><div class="font-medium">{{ $item->application?->company_name }}</div><div class="text-xs text-gray-500">{{ $item->application?->position }}</div></td>
                                <td class="px-4 py-3">{{ $due?->format('d/m/Y g:i A') ?: '--' }}</td>
                                <td class="px-4 py-3 text-right"><a class="text-brandColor hover:underline" href="{{ route('admin.developer.activities.show', $item->id) }}">View details</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-12 text-center"><p class="font-semibold text-gray-700 dark:text-gray-200">No assigned activities yet.</p><p class="mt-1 text-sm text-gray-500">Interviews and assessments assigned to you will appear here.</p></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($items->hasPages())<div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $items->links() }}</div>@endif
        </div>
    </div>

    {!! view_render_event('admin.activities.index.activities.after') !!}
</x-admin::layouts>
