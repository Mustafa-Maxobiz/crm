@forelse ($page as $row)
    @php($notice = $row->presentation)
    <article class="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900 {{ $notice['read_at'] ? '' : 'border-l-4 border-l-blue-500' }}" v-pre>
        <div class="flex min-w-0 flex-1 gap-3">
            <span class="icon-notification flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xl text-gray-600 dark:bg-gray-800 dark:text-gray-300"></span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                    {{ __('admin::notifications.sources.'.$notice['source']) }} · {{ str($notice['type'])->replace('_', ' ')->title() }}
                    <span class="rounded-full px-2 py-0.5 {{ $notice['read_at'] ? 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-100' : 'bg-blue-50 text-blue-700' }}">{{ __('admin::notifications.'.($notice['read_at'] ? 'read' : 'unread')) }}</span>
                </div>
                <div class="mt-1 break-words font-medium dark:text-white">
                    @if ($notice['edit_url'])
                        <a class="hover:text-brandColor hover:underline" href="{{ $notice['edit_url'] }}">{{ $notice['title'] }}</a>
                    @else
                        {{ $notice['title'] }}
                    @endif
                </div>
                <time class="text-xs text-gray-600 dark:text-gray-300" datetime="{{ \Carbon\Carbon::parse($notice['created_at'])->toIso8601String() }}">{{ \Carbon\Carbon::parse($notice['created_at'])->format($dateTimeFormat ?? 'M d, Y g:i A') }}</time>
                @if ($notice['schedule_from'])<div class="text-xs text-gray-600 dark:text-gray-300">{{ __('admin::notifications.scheduled-at') }}: {{ \Carbon\Carbon::parse($notice['schedule_from'])->format($dateTimeFormat ?? 'M d, Y g:i A') }}</div>@endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($notice['edit_url'])
                <a class="secondary-button" href="{{ $notice['edit_url'] }}">{{ __('admin::notifications.view-details') }}</a>
            @endif
            @unless ($notice['read_at'])
                <form method="POST" action="{{ route('admin.notifications.read', $notice['id']) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="secondary-button">{{ __('admin::notifications.mark-read') }}</button>
                </form>
            @endunless
        </div>
    </article>
@empty
    <p class="rounded-lg border bg-white p-8 text-center text-gray-600 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">{{ __('admin::notifications.empty') }}</p>
@endforelse
