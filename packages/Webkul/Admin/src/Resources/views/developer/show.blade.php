<x-admin::layouts>
    <x-slot:title>{{ $activity->title }}</x-slot:title>

    <div class="min-w-0 space-y-5">
        <header class="min-w-0 rounded-lg border bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
            <div class="flex min-w-0 flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <p class="text-xs uppercase text-gray-500">{{ ucfirst($activity->type) }} · {{ str($activity->status)->replace('_', ' ')->title() }}</p>
                    <h1 class="mt-1 break-words text-2xl font-bold">{{ $activity->title }}</h1>
                    <p class="mt-1 break-words">{{ $activity->application?->company_name }} · {{ $activity->application?->position }}</p>
                </div>
                <span class="rounded-full bg-gray-100 px-3 py-1 text-sm">{{ __('admin::app.developer.application-bucket') }}: {{ str($activity->application?->bucket)->replace('_', ' ')->title() }}</span>
            </div>
            @if($canViewApplication)
                <a class="primary-button mt-4 inline-block" href="{{ route('admin.developer.applications.show', $activity->job_application_id) }}">{{ __('admin::app.developer.view-job-application') }}</a>
            @endif
        </header>

        <section class="grid min-w-0 gap-4 rounded-lg border bg-white p-5 sm:grid-cols-2 dark:border-gray-800 dark:bg-gray-900">
            <div><h2 class="text-xs uppercase text-gray-500">{{ __('admin::app.developer.schedule') }}</h2><p>{{ $activity->scheduled_start?->format('d/m/Y H:i') ?: '--' }} @if($activity->scheduled_end) — {{ $activity->scheduled_end->format('H:i') }} @endif</p></div>
            <div><h2 class="text-xs uppercase text-gray-500">{{ __('admin::app.developer.deadline') }}</h2><p>{{ $activity->deadline?->format('d/m/Y H:i') ?: '--' }}</p></div>
            <div><h2 class="text-xs uppercase text-gray-500">{{ __('admin::app.developer.meeting-place') }}</h2><p class="break-words">{{ $activity->meeting_location ?: '--' }}</p></div>
            <div><h2 class="text-xs uppercase text-gray-500">{{ __('admin::app.developer.activity-url') }}</h2>@if($activity->meeting_url)<a class="break-all text-blue-600" href="{{ $activity->meeting_url }}" target="_blank" rel="noopener noreferrer">{{ __('admin::app.developer.join-meeting') }}</a>@elseif($activity->assessment_url)<a class="break-all text-blue-600" href="{{ $activity->assessment_url }}" target="_blank" rel="noopener noreferrer">{{ __('admin::app.developer.open-assessment') }}</a>@else--@endif</div>
            <div class="min-w-0 sm:col-span-2"><h2 class="text-xs uppercase text-gray-500">{{ __('admin::app.developer.instructions') }}</h2><p class="mt-2 whitespace-pre-wrap break-words">{{ $activity->instructions ?: '--' }}</p></div>
        </section>

        @if($canStart)
            <form method="POST" action="{{ route('admin.developer.activities.start', $activity->id) }}" class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                @csrf @method('PUT')
                <button class="primary-button">{{ __('admin::app.developer.start-activity') }}</button>
            </form>
        @endif

        @if($activity->status === 'completed')
            <section class="min-w-0 space-y-3 rounded-lg border bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
                <h2 class="text-lg font-semibold">{{ __('admin::app.developer.submitted-feedback') }}</h2>
                <p>{{ __('admin::app.developer.completed-date') }}: {{ $activity->completed_at?->format('d/m/Y H:i') }}</p>
                @if($activity->notes)<div><h3 class="font-medium">{{ __('admin::app.developer.interview-notes') }}</h3><p class="whitespace-pre-wrap break-words">{{ $activity->notes }}</p></div>@endif
                @if($activity->submission_url)<p class="break-all"><strong>{{ __('admin::app.developer.submission-url') }}:</strong> <a class="text-blue-600" href="{{ $activity->submission_url }}" target="_blank" rel="noopener noreferrer">{{ $activity->submission_url }}</a></p>@endif
                @if($activity->submission_notes)<div><h3 class="font-medium">{{ __('admin::app.developer.submission-notes') }}</h3><p class="whitespace-pre-wrap break-words">{{ $activity->submission_notes }}</p></div>@endif
                @if($activity->review)<div><h3 class="font-medium">{{ __('admin::app.developer.technical-review') }}</h3><p class="whitespace-pre-wrap break-words">{{ $activity->review }}</p></div>@endif
                @if($activity->outcome)<p><strong>{{ __('admin::app.developer.recommendation') }}:</strong> {{ str($activity->outcome)->title() }}</p>@endif
            </section>
        @elseif($canComplete)
            <form method="POST" action="{{ route('admin.developer.activities.complete', $activity->id) }}" class="grid min-w-0 gap-3 rounded-lg border bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
                @csrf @method('PUT')
                <h2 class="font-semibold">{{ __('admin::app.developer.submit-complete') }}</h2>
                @if($activity->type === 'interview')
                    <label>{{ __('admin::app.developer.interview-notes') }} <span class="text-red-600">*</span><textarea name="notes" required class="mt-1 w-full min-w-0 rounded border p-2">{{ old('notes') }}</textarea>@error('notes')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror</label>
                    <label>{{ __('admin::app.developer.technical-review') }} <span class="text-red-600">*</span><textarea name="review" required class="mt-1 w-full min-w-0 rounded border p-2">{{ old('review') }}</textarea>@error('review')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror</label>
                    <label>{{ __('admin::app.developer.recommendation') }} <span class="text-red-600">*</span><select name="outcome" required class="mt-1 w-full min-w-0 rounded border p-2"><option value="">Select recommendation</option><option value="recommend" @selected(old('outcome') === 'recommend')>Recommend</option><option value="hold" @selected(old('outcome') === 'hold')>Hold</option><option value="reject" @selected(old('outcome') === 'reject')>Reject</option></select>@error('outcome')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror</label>
                @else
                    <label>{{ __('admin::app.developer.submission-url') }}<input type="url" name="submission_url" value="{{ old('submission_url') }}" class="mt-1 w-full min-w-0 rounded border p-2">@error('submission_url')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror</label>
                    <label>{{ __('admin::app.developer.submission-notes') }}<textarea name="submission_notes" class="mt-1 w-full min-w-0 rounded border p-2">{{ old('submission_notes') }}</textarea>@error('submission_notes')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror</label>
                    <label>{{ __('admin::app.developer.technical-review') }} <span class="text-red-600">*</span><textarea name="review" required class="mt-1 w-full min-w-0 rounded border p-2">{{ old('review') }}</textarea>@error('review')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror</label>
                    <label>{{ __('admin::app.developer.recommendation') }} <span class="text-red-600">*</span><select name="outcome" required class="mt-1 w-full min-w-0 rounded border p-2"><option value="">Select recommendation</option><option value="recommend" @selected(old('outcome') === 'recommend')>Recommend</option><option value="hold" @selected(old('outcome') === 'hold')>Hold</option><option value="reject" @selected(old('outcome') === 'reject')>Reject</option></select>@error('outcome')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror</label>
                @endif
                <div class="border-t pt-3"><button class="primary-button">{{ __('admin::app.developer.complete') }}</button></div>
            </form>
        @elseif($activity->status === 'cancelled')
            <p class="rounded border bg-gray-50 p-4">{{ __('admin::app.developer.activity-cancelled') }}</p>
        @endif

        @if($recentHistory->isNotEmpty())
            <section class="min-w-0 space-y-3">
                <h2 class="text-lg font-semibold">{{ __('admin::app.developer.previous-feedback') }}</h2>
                @foreach($recentHistory as $previous)
                    <article class="min-w-0 space-y-2 rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                        <h3 class="break-words font-semibold">{{ $previous->title }} · {{ ucfirst($previous->type) }}</h3>
                        <p class="text-xs text-gray-500">{{ __('admin::app.developer.completed-by') }} {{ $previous->completer?->name ?: $previous->developer?->name ?: '--' }} · {{ $previous->completed_at?->format('d/m/Y H:i') }}</p>
                        <p class="whitespace-pre-wrap break-words">{{ $previous->review ?: $previous->notes ?: $previous->submission_notes }}</p>
                    </article>
                @endforeach
            </section>
        @endif
    </div>
</x-admin::layouts>
