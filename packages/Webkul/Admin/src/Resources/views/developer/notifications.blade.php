<x-admin::layouts>
    <x-slot:title>{{ __('admin::app.developer.notifications-inbox') }}</x-slot:title>
    <div class="min-w-0 space-y-5">
        <header class="flex flex-wrap items-center justify-between gap-3"><h1 class="text-2xl font-bold">{{ __('admin::app.developer.notifications-inbox') }}</h1>
            @if($notifications->contains(fn ($notification) => ! $notification->read_at))<form method="POST" action="{{ route('admin.developer.notifications.read_all') }}">@csrf @method('PATCH')<button class="secondary-button">{{ __('admin::app.developer.mark-all-read') }}</button></form>@endif
        </header>
        <div id="developer-notifications-list" class="space-y-3" data-next-cursor="{{ $nextCursor }}" data-has-more="{{ $notifications->count() === 10 ? '1' : '0' }}" data-url="{{ route('admin.developer.notifications.index') }}">
            @include('admin::developer._notification_items', ['notifications' => $notifications])
        </div>
        <div id="developer-notifications-loader" class="hidden py-5 text-center text-sm text-gray-500" aria-live="polite">Loading more notifications…</div>
        <div id="developer-notifications-end" class="{{ $notifications->count() < 10 ? '' : 'hidden' }} py-4 text-center text-xs text-gray-400">You're all caught up.</div>
        <div id="developer-notifications-sentinel" class="h-1"></div>
    </div>

@pushOnce('scripts')
<script>
(() => {
    const init = () => {
        const list = document.getElementById('developer-notifications-list');
        const sentinel = document.getElementById('developer-notifications-sentinel');
        const loader = document.getElementById('developer-notifications-loader');
        const end = document.getElementById('developer-notifications-end');
        if (!list || !sentinel || !loader || !end || list.dataset.initialized) return;
        list.dataset.initialized = '1';
        let loading = false;
        const observer = new IntersectionObserver(async entries => {
            if (!entries.some(entry => entry.isIntersecting) || loading || list.dataset.hasMore !== '1') return;
            const cursor = list.dataset.nextCursor;
            if (!cursor) { list.dataset.hasMore = '0'; end.classList.remove('hidden'); return; }
            loading = true;
            loader.classList.remove('hidden');
            try {
                const url = new URL(list.dataset.url, window.location.origin);
                url.searchParams.set('before_id', cursor);
                url.searchParams.set('ajax', '1');
                const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                if (!response.ok) throw new Error('Could not load notifications.');
                const data = await response.json();
                if (data.html) list.insertAdjacentHTML('beforeend', data.html);
                list.dataset.nextCursor = data.next_cursor || '';
                list.dataset.hasMore = data.has_more ? '1' : '0';
                if (!data.has_more) { observer.disconnect(); end.classList.remove('hidden'); }
            } catch (error) {
                loader.textContent = 'Could not load more notifications. Scroll to retry.';
            } finally {
                loading = false;
                loader.classList.add('hidden');
            }
        }, { rootMargin: '240px 0px' });
        observer.observe(sentinel);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
</script>
@endPushOnce

</x-admin::layouts>
