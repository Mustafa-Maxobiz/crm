<div class="grid min-w-0 gap-3">
    @forelse($items as $item)
        <article class="min-w-0 rounded border p-4">
            <div class="flex min-w-0 flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <span class="rounded-full bg-blue-50 px-2 py-1 text-xs text-blue-700">{{ ucfirst($item->type) }}</span>
                    <h3 class="mt-2 break-words font-semibold">{{ $item->title }}</h3>
                    <p class="break-words text-sm text-gray-500">{{ $item->application?->company_name }} · {{ $item->application?->position }}</p>
                </div>
                <span class="text-sm">{{ str($item->status)->replace('_', ' ')->title() }} @if($item->type === 'assessment' && $item->deadline?->isPast() && !in_array($item->status, ['completed','cancelled'], true)) · {{ __('admin::app.developer.overdue') }} @endif</span>
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                <span>{{ ($item->scheduled_start ?? $item->deadline)?->format('d/m/Y H:i') ?: '--' }}</span>
                <div class="flex flex-wrap gap-x-3 gap-y-2">
                    <a class="text-blue-600" href="{{ route('admin.developer.applications.show', $item->application->id) }}">{{ __('admin::app.developer.view-job-application') }}</a>
                    <a class="font-medium text-blue-600" href="{{ route('admin.developer.activities.show', $item->id) }}">{{ __('admin::app.developer.view-details') }}</a>
                </div>
            </div>
        </article>
    @empty
        <p class="p-3 text-gray-500">@lang('admin::app.developer.no-work')</p>
    @endforelse
</div>
