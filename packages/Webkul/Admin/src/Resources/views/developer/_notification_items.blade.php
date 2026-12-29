@forelse($notifications as $notification)
    @php($payload = json_decode($notification->payload, true) ?: [])
    <article class="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900 {{ $notification->read_at ? 'opacity-70' : 'border-l-4 border-l-blue-500' }}">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ str($payload['type'] ?? 'Activity')->replace('_', ' ')->title() }}</span>@unless($notification->read_at)<span class="rounded-full bg-blue-50 px-2 py-0.5 text-xs text-blue-700">{{ __('admin::app.developer.unread') }}</span>@endunless</div>
            <p class="mt-1 break-words">{{ $payload['title'] ?? __('admin::app.developer.activity') }} · {{ $payload['company_name'] ?? '' }} · {{ $payload['position'] ?? '' }}</p>
            <p class="text-xs text-gray-500">{{ $notification->created_at }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a class="secondary-button" href="{{ $payload['url'] ?? route('admin.developer.activities.index') }}">{{ __('admin::app.developer.view-details') }}</a>
            @unless($notification->read_at)
                <form method="POST" action="{{ route('admin.developer.notifications.read', $notification->id) }}">@csrf @method('PATCH')<button class="secondary-button">{{ __('admin::app.developer.mark-read') }}</button></form>
            @endunless
        </div>
    </article>
@empty
    <p class="rounded-lg border bg-white p-8 text-center text-gray-500 dark:border-gray-800 dark:bg-gray-900">{{ __('admin::app.developer.no-recent-notifications') }}</p>
@endforelse
