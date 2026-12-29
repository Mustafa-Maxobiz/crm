<x-admin::layouts>
    <x-slot:title>{{ __('admin::notifications.title') }}</x-slot:title>
    <div class="min-w-0 space-y-4">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold dark:text-white">{{ __('admin::notifications.title') }} <span id="crm-notification-unread-count" class="rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-700 {{ $unread ? '' : 'hidden' }}">{{ $unread }} {{ __('admin::notifications.unread') }}</span></h1>
                <form id="crm-notification-mark-all" class="{{ $unread ? '' : 'hidden' }}" method="POST" action="{{ route('admin.notifications.read_all') }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="secondary-button">{{ __('admin::notifications.mark-all-read') }}</button>
                </form>
        </header>
        <nav class="flex gap-4 border-b border-gray-200 dark:border-gray-800" aria-label="{{ __('admin::notifications.title') }}">
            <a class="border-b-2 border-brandColor px-3 py-3 font-semibold text-brandColor" aria-current="page" href="{{ route($inboxRoute) }}">{{ __('admin::notifications.title') }}</a>
            <a class="px-3 py-3 text-gray-600 hover:text-brandColor dark:text-gray-300" href="{{ route('admin.notifications.activities') }}">{{ __('admin::notifications.activities') }}</a>
        </nav>
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('admin::notifications.status') }}">
            @foreach (['all', 'unread', 'read'] as $option)
                <a href="{{ route($inboxRoute, ['filter' => $option]) }}" @if($filter === $option) aria-current="page" @endif class="rounded-md border px-4 py-2 text-sm {{ $filter === $option ? 'border-brandColor bg-blue-50 font-semibold text-brandColor dark:bg-gray-800' : 'border-gray-200 bg-white text-gray-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300' }}">{{ __('admin::notifications.'.$option) }}</a>
            @endforeach
        </nav>
        <div id="crm-notification-list" class="space-y-3" data-next="{{ $next }}" data-url="{{ route($inboxRoute, ['filter' => $filter]) }}">
            @include('admin::notifications.items')
        </div>
        <div class="flex flex-col items-center gap-2 py-3">
            <button id="crm-notification-more" type="button" class="secondary-button {{ $page->hasMorePages() ? '' : 'hidden' }}">{{ __('admin::notifications.load-more') }}</button>
            <p id="crm-notification-status" class="text-sm text-gray-600 dark:text-gray-300" role="status">{{ !$page->hasMorePages() && $page->count() ? __('admin::notifications.end') : '' }}</p>
        </div>
    </div>

    @pushOnce('scripts')
        <script>
            (() => {
                const init = () => {
                    const list = document.getElementById('crm-notification-list');
                    const button = document.getElementById('crm-notification-more');
                    const status = document.getElementById('crm-notification-status');
                    if (!list || !button || !status || list.dataset.initialized) return;
                    list.dataset.initialized = '1';
                    let loading = false;
                    let pendingRefresh = false;
                    let loadedPages = 1;
                    let observer;
                    const load = async () => {
                        if (loading || !list.dataset.next) return;
                        loading = true;
                        button.disabled = true;
                        observer?.unobserve(button);
                        status.textContent = @json(__('admin::notifications.loading'));
                        try {
                            const url = new URL(list.dataset.url, window.location.origin);
                            url.searchParams.set('cursor', list.dataset.next);
                            const response = await fetch(url, { headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'} });
                            if (!response.ok) throw new Error('Request failed');
                            const data = await response.json();
                            list.insertAdjacentHTML('beforeend', data.html);
                            loadedPages++;
                            list.dataset.next = data.next_cursor || '';
                            button.classList.toggle('hidden', !data.has_more);
                            status.textContent = data.has_more ? '' : @json(__('admin::notifications.end'));
                            if (data.has_more) observer?.observe(button);
                        } catch (error) {
                            status.textContent = @json(__('admin::notifications.load-error'));
                            // Leave the button available for an explicit retry.
                        } finally {
                            button.disabled = false;
                            loading = false;
                            if (pendingRefresh) refresh();
                        }
                    };
                    const refresh = async () => {
                        if (loading) { pendingRefresh = true; return; }
                        pendingRefresh = false;
                        loading = true;
                        button.disabled = true;
                        observer?.unobserve(button);
                        try {
                            let html = '', cursor = '', more = true, count = 0, unread = 0;
                            while (more && count < loadedPages) {
                                const url = new URL(list.dataset.url, window.location.origin);
                                if (cursor) url.searchParams.set('cursor', cursor);
                                const response = await fetch(url, { headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store' });
                                if (!response.ok || response.redirected) throw new Error('Refresh failed');
                                const data = await response.json();
                                html += data.html;
                                if (count === 0) unread = Number(data.unread_count || 0);
                                cursor = data.next_cursor || '';
                                more = data.has_more && !!cursor;
                                count++;
                            }
                            list.innerHTML = html;
                            list.dataset.next = cursor;
                            loadedPages = count;
                            const badge = document.getElementById('crm-notification-unread-count');
                            if (badge) {
                                badge.textContent = unread + ' ' + @json(__('admin::notifications.unread'));
                                badge.classList.toggle('hidden', !unread);
                            }
                            document.getElementById('crm-notification-mark-all')?.classList.toggle('hidden', !unread);
                            button.classList.toggle('hidden', !more);
                            status.textContent = more ? '' : @json(__('admin::notifications.end'));
                            if (more) observer?.observe(button);
                        } catch (error) {
                            if (list.dataset.next) observer?.observe(button);
                        } finally {
                            button.disabled = false;
                            loading = false;
                            if (pendingRefresh) setTimeout(refresh, 250);
                        }
                    };
                    window.crmRealtime?.subscribe(refresh, 'inbox');
                    button.addEventListener('click', load);
                    if ('IntersectionObserver' in window && list.dataset.next) {
                        observer = new IntersectionObserver(entries => {
                            if (entries.some(entry => entry.isIntersecting)) load();
                        }, { rootMargin: '120px' });
                        observer.observe(button);
                    }
                };
                // The layout mounts Vue on window.load and can replace the original nodes.
                if (document.readyState === 'complete') requestAnimationFrame(init);
                else window.addEventListener('load', () => requestAnimationFrame(init), {once: true});
            })();
        </script>
    @endPushOnce
</x-admin::layouts>
