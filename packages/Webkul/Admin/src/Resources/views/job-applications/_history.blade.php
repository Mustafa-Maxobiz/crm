@php
    $historyItems = $application->activities
        ->sortByDesc(fn ($item) => sprintf('%s-%010d', $item->created_at?->format('YmdHis') ?? '0', (int) $item->id))
        ->values();

    $decodedPayloads = [];
    $referencedUserIds = [];

    foreach ($historyItems as $item) {
        $payload = is_array($item->additional)
            ? $item->additional
            : json_decode((string) $item->additional, true);

        if (! is_array($payload)) {
            $payload = null;
        }

        $decodedPayloads[$item->id] = $payload;

        if ($payload) {
            foreach ([
                data_get($payload, 'old.assigned_user_id'),
                data_get($payload, 'new.assigned_user_id'),
                data_get($payload, 'old.fields.assigned_user_id'),
                data_get($payload, 'new.fields.assigned_user_id'),
                data_get($payload, 'new.details.assigned_developer_id'),
            ] as $uid) {
                if (is_numeric($uid) && (int) $uid > 0) {
                    $referencedUserIds[] = (int) $uid;
                }
            }
        }
    }

    $referencedUserIds = array_values(array_unique($referencedUserIds));
    $userNamesById = ! empty($referencedUserIds)
        ? \Webkul\User\Models\User::query()->whereIn('id', $referencedUserIds)->pluck('name', 'id')->all()
        : [];

    $developerActivityIds = isset($developerActivities)
        ? $developerActivities->pluck('id')->map(fn ($id) => (int) $id)->all()
        : [];

    $bucketLabel = static fn (?string $bucket): string => filled($bucket)
        ? (string) str($bucket)->replace('_', ' ')->title()
        : 'None';

    $bucketBadgeClass = static fn (?string $bucket): string => match ($bucket) {
        'follow_up' => 'border border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-300',
        'interview' => 'border border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-200 dark:bg-violet-50 dark:text-violet-700',
        'assessment' => 'border border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-200 dark:bg-amber-950/40 dark:text-amber-300',
        'won' => 'border border-green-200 bg-green-50 text-green-700 dark:border-green-900 dark:bg-green-950/40 dark:text-green-300',
        'lost' => 'border border-red-200 bg-red-50 text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300',
        default => 'border border-gray-200 bg-gray-100 text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300',
    };

    $formatDateTime = static function ($value): string {
        if ($value === null || $value === '') {
            return '—';
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->format('d/m/Y g:i A');
        } catch (\Throwable) {
            return (string) $value;
        }
    };

    $formatDate = static function ($value): string {
        if ($value === null || $value === '') {
            return '—';
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->format('d/m/Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    };

    $formatFieldValue = static function (string $field, $value) use ($userNamesById, $formatDate, $bucketLabel): string {
        if ($value === null || $value === '') {
            return '—';
        }

        if ($field === 'assigned_user_id' && is_numeric($value)) {
            return $userNamesById[(int) $value] ?? 'User #'.(int) $value;
        }

        if ($field === 'bucket' && is_string($value)) {
            return $bucketLabel($value);
        }

        if (in_array($field, ['application_date', 'offer_date', 'expected_joining_date'], true)) {
            return $formatDate($value);
        }

        if (in_array($field, ['budget_min', 'budget_max', 'offer_salary'], true) && is_numeric($value)) {
            $num = (float) $value;

            return fmod($num, 1.0) === 0.0 ? number_format($num, 0) : number_format($num, 2);
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            return json_encode($value);
        }

        return (string) \Illuminate\Support\Str::limit((string) $value, 180);
    };

    $humanizeKey = static fn (string $key): string => (string) str($key)->replace('_', ' ')->title();

    $eventMeta = static function (string $title, ?array $payload): array {
        $lower = strtolower($title);
        $newBucket = data_get($payload, 'new.bucket');

        if (str_contains($lower, 'created')) {
            return ['label' => 'Created', 'dot' => 'bg-green-500', 'badge' => 'border border-green-200 bg-green-50 text-green-700 dark:border-green-900 dark:bg-green-950/40 dark:text-green-300'];
        }

        if (str_contains($lower, 'bucket')) {
            $dot = match ($newBucket) {
                'won' => 'bg-green-500',
                'lost' => 'bg-red-500',
                'interview' => 'bg-violet-500',
                'assessment' => 'bg-amber-100 border-amber-300',
                default => 'bg-blue-500',
            };

            return ['label' => 'Stage Changed', 'dot' => $dot, 'badge' => 'border border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-300'];
        }

        if (str_contains($lower, 'follow-up') || str_contains($lower, 'follow up')) {
            return ['label' => 'Follow-up', 'dot' => 'bg-blue-500', 'badge' => 'border border-cyan-200 bg-cyan-50 text-cyan-700 dark:border-cyan-200 dark:bg-cyan-50 dark:text-cyan-700'];
        }

        if (str_contains($lower, 'assignment')) {
            return ['label' => 'Assignment', 'dot' => 'bg-amber-100', 'badge' => 'border border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-200 dark:bg-amber-950/40 dark:text-amber-300'];
        }

        if (str_contains($lower, 'details updated')) {
            return ['label' => 'Updated', 'dot' => 'bg-slate-400', 'badge' => 'border border-slate-200 bg-slate-100 text-slate-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300'];
        }

        return ['label' => 'Event', 'dot' => 'bg-gray-400', 'badge' => 'border border-gray-200 bg-gray-100 text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300'];
    };
@endphp

<section class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-3 dark:border-gray-800">
        <div>
            <h2 class="font-semibold text-gray-800 dark:text-white">Application History</h2>
            <p class="mt-1 text-xs text-gray-500">Timeline of stage transitions, updates, assignments and follow-ups.</p>
        </div>
        <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
            {{ $historyItems->count() }} {{ \Illuminate\Support\Str::plural('event', $historyItems->count()) }}
        </span>
    </div>

    <div class="p-4">
        @if($historyItems->isNotEmpty())
            <ol class="relative ml-2 space-y-4 border-l border-gray-200 pl-6 dark:border-gray-700">
                @foreach($historyItems as $activity)
                    @php
                        $payload = $decodedPayloads[$activity->id] ?? null;
                        $meta = $eventMeta((string) $activity->title, $payload);
                        $lowerTitle = strtolower((string) $activity->title);
                        $oldData = is_array(data_get($payload, 'old')) ? data_get($payload, 'old') : [];
                        $newData = is_array(data_get($payload, 'new')) ? data_get($payload, 'new') : [];
                        $details = is_array(data_get($newData, 'details')) ? data_get($newData, 'details') : [];
                        $isBucketEvent = str_contains($lowerTitle, 'bucket') && array_key_exists('bucket', $newData);
                        $isCreatedEvent = str_contains($lowerTitle, 'created');
                        $isDetailsUpdatedEvent = str_contains($lowerTitle, 'details updated') && is_array(data_get($newData, 'fields'));
                        $isAssignmentEvent = str_contains($lowerTitle, 'assignment') && array_key_exists('assigned_user_id', $newData);
                        $isFollowUpCompletedEvent = (str_contains($lowerTitle, 'follow-up') || str_contains($lowerTitle, 'follow up')) && str_contains($lowerTitle, 'completed');
                    @endphp

                    <li class="relative">
                        <span
                            class="absolute h-3 w-3 rounded-full border-2 border-white dark:border-gray-900 {{ $meta['dot'] }}"
                            style="left: -30.5px; top: 14px;"
                            aria-hidden="true"
                        ></span>

                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-800 dark:bg-gray-800">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="flex min-w-0 flex-wrap items-center gap-2">
                                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $meta['badge'] }}">{{ $meta['label'] }}</span>
                                    <h3 class="text-sm font-semibold text-gray-800 dark:text-white">{{ $activity->title }}</h3>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                                    <span class="font-medium text-gray-600 dark:text-gray-300">{{ $activity->user?->name ?: 'System' }}</span>
                                    <span aria-hidden="true">·</span>
                                    <time datetime="{{ $activity->created_at?->toIso8601String() }}">
                                        {{ $activity->created_at?->format('d/m/Y g:i A') ?: '—' }}
                                    </time>
                                </div>
                            </div>

                            @if($isBucketEvent)
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium {{ $bucketBadgeClass($oldData['bucket'] ?? null) }}">
                                        {{ $bucketLabel($oldData['bucket'] ?? null) }}
                                    </span>
                                    <span class="text-xs text-gray-400" aria-label="to">→</span>
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold {{ $bucketBadgeClass($newData['bucket'] ?? null) }}">
                                        {{ $bucketLabel($newData['bucket'] ?? null) }}
                                    </span>
                                </div>

                                @if(! empty($details))
                                    <dl class="mt-3 grid gap-2 border-t border-gray-200 pt-2 text-xs sm:grid-cols-2 lg:grid-cols-3 dark:border-gray-700">
                                        @foreach($details as $key => $val)
                                            @continue($val === null || $val === '')
                                            @if($key === 'assigned_developer_id')
                                                <div class="min-w-0">
                                                    <dt class="text-gray-500 dark:text-gray-400">Assigned Developer</dt>
                                                    <dd class="font-medium text-gray-800 dark:text-gray-200">{{ $userNamesById[(int) $val] ?? 'User #'.(int) $val }}</dd>
                                                </div>
                                            @elseif($key === 'developer_activity_id')
                                                <div class="min-w-0">
                                                    <dt class="text-gray-500 dark:text-gray-400">Activity</dt>
                                                    <dd class="font-medium text-gray-800 dark:text-gray-200">
                                                        @if(in_array((int) $val, $developerActivityIds, true))
                                                            <a href="#job-activity-{{ (int) $val }}" class="text-brandColor hover:underline">#{{ (int) $val }} — View activity</a>
                                                        @else
                                                            #{{ (int) $val }}
                                                        @endif
                                                    </dd>
                                                </div>
                                            @elseif($key === 'first_due_at')
                                                <div class="min-w-0">
                                                    <dt class="text-gray-500 dark:text-gray-400">First Follow-up Due</dt>
                                                    <dd class="font-medium text-gray-800 dark:text-gray-200">{{ $formatDateTime($val) }}</dd>
                                                </div>
                                            @elseif($key === 'mode' || $key === 'activity_type' || $key === 'loss_reason')
                                                <div class="min-w-0">
                                                    <dt class="text-gray-500 dark:text-gray-400">{{ $humanizeKey($key) }}</dt>
                                                    <dd class="font-medium text-gray-800 dark:text-gray-200">{{ $humanizeKey((string) $val) }}</dd>
                                                </div>
                                            @elseif($key === 'offer_date' || $key === 'expected_joining_date')
                                                <div class="min-w-0">
                                                    <dt class="text-gray-500 dark:text-gray-400">{{ $humanizeKey($key) }}</dt>
                                                    <dd class="font-medium text-gray-800 dark:text-gray-200">{{ $formatDate($val) }}</dd>
                                                </div>
                                            @elseif($key === 'offer_salary' && is_numeric($val))
                                                <div class="min-w-0">
                                                    <dt class="text-gray-500 dark:text-gray-400">Offer Salary</dt>
                                                    <dd class="font-medium text-gray-800 dark:text-gray-200">{{ number_format((float) $val, 2) }}{{ ! empty($details['offer_currency']) ? ' '.strtoupper((string) $details['offer_currency']) : '' }}</dd>
                                                </div>
                                            @elseif($key === 'offer_currency' && isset($details['offer_salary']) && is_numeric($details['offer_salary']))
                                                @continue
                                            @elseif($key === 'loss_notes')
                                                <div class="min-w-0 sm:col-span-2 lg:col-span-3">
                                                    <dt class="text-gray-500 dark:text-gray-400">Loss Notes</dt>
                                                    <dd class="whitespace-pre-wrap break-words font-medium text-gray-800 dark:text-gray-200">{{ $val }}</dd>
                                                </div>
                                            @else
                                                <div class="min-w-0">
                                                    <dt class="text-gray-500 dark:text-gray-400">{{ $humanizeKey($key) }}</dt>
                                                    <dd class="break-words font-medium text-gray-800 dark:text-gray-200">{{ is_array($val) ? json_encode($val) : $val }}</dd>
                                                </div>
                                            @endif
                                        @endforeach
                                    </dl>
                                @endif
                            @elseif($isCreatedEvent && ! empty($newData))
                                <dl class="mt-2 grid gap-2 text-xs sm:grid-cols-2 lg:grid-cols-3">
                                    @if(! empty($newData['bucket']))
                                        <div class="min-w-0">
                                            <dt class="text-gray-500 dark:text-gray-400">Initial Stage</dt>
                                            <dd class="mt-1">
                                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold {{ $bucketBadgeClass($newData['bucket']) }}">
                                                    {{ $bucketLabel($newData['bucket']) }}
                                                </span>
                                            </dd>
                                        </div>
                                    @endif
                                    @if(! empty($newData['follow_up_mode']))
                                        <div class="min-w-0">
                                            <dt class="text-gray-500 dark:text-gray-400">Follow-up Mode</dt>
                                            <dd class="mt-1 font-medium text-gray-800 dark:text-gray-200">{{ $humanizeKey((string) $newData['follow_up_mode']) }}</dd>
                                        </div>
                                    @endif
                                    @if(! empty($newData['first_follow_up_at']))
                                        <div class="min-w-0">
                                            <dt class="text-gray-500 dark:text-gray-400">First Follow-up</dt>
                                            <dd class="mt-1 font-medium text-gray-800 dark:text-gray-200">{{ $formatDateTime($newData['first_follow_up_at']) }}</dd>
                                        </div>
                                    @endif
                                </dl>
                            @elseif($isDetailsUpdatedEvent)
                                @php
                                    $oldFields = is_array(data_get($oldData, 'fields')) ? data_get($oldData, 'fields') : [];
                                    $newFields = data_get($newData, 'fields', []);
                                @endphp
                                <div class="mt-2 space-y-2 text-xs">
                                    @foreach($newFields as $field => $newVal)
                                        @php $oldVal = $oldFields[$field] ?? null; @endphp
                                        <div class="flex flex-wrap items-baseline gap-2 rounded border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-900">
                                            <span class="font-semibold text-gray-700 dark:text-gray-300">{{ $humanizeKey((string) $field) }}:</span>
                                            <span class="text-gray-400" style="text-decoration: line-through;">{{ $formatFieldValue((string) $field, $oldVal) }}</span>
                                            <span class="text-gray-400" aria-label="changed to">→</span>
                                            <span class="break-words font-medium text-gray-800 dark:text-white">{{ $formatFieldValue((string) $field, $newVal) }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @elseif($isAssignmentEvent)
                                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                                    <span class="text-gray-500 dark:text-gray-400">Owner:</span>
                                    <span class="rounded border border-gray-200 bg-white px-2 py-0.5 font-medium text-gray-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                                        {{ $formatFieldValue('assigned_user_id', $oldData['assigned_user_id'] ?? null) }}
                                    </span>
                                    <span class="text-gray-400" aria-label="to">→</span>
                                    <span class="rounded border border-amber-200 bg-amber-50 px-2 py-0.5 font-semibold text-amber-800 dark:border-amber-200 dark:bg-amber-950/40 dark:text-amber-300">
                                        {{ $formatFieldValue('assigned_user_id', $newData['assigned_user_id'] ?? null) }}
                                    </span>
                                </div>
                            @elseif($isFollowUpCompletedEvent)
                                <dl class="mt-2 grid gap-2 text-xs sm:grid-cols-2 lg:grid-cols-3">
                                    @if(isset($oldData['attempt']))
                                        <div>
                                            <dt class="text-gray-500 dark:text-gray-400">Attempt</dt>
                                            <dd class="font-medium text-gray-800 dark:text-gray-200">#{{ $oldData['attempt'] }}</dd>
                                        </div>
                                    @endif
                                    @if(! empty($oldData['scheduled_at']))
                                        <div>
                                            <dt class="text-gray-500 dark:text-gray-400">Scheduled For</dt>
                                            <dd class="font-medium text-gray-800 dark:text-gray-200">{{ $formatDateTime($oldData['scheduled_at']) }}</dd>
                                        </div>
                                    @endif
                                    @if(! empty($newData['next_follow_up_at']))
                                        <div>
                                            <dt class="text-gray-500 dark:text-gray-400">Next Follow-up</dt>
                                            <dd class="font-medium text-gray-800 dark:text-gray-200">{{ $formatDateTime($newData['next_follow_up_at']) }}</dd>
                                        </div>
                                    @endif
                                    @if(! empty($newData['notes']))
                                        <div class="sm:col-span-2 lg:col-span-3">
                                            <dt class="text-gray-500 dark:text-gray-400">Outcome Notes</dt>
                                            <dd class="whitespace-pre-wrap break-words font-medium text-gray-800 dark:text-gray-200">{{ $newData['notes'] }}</dd>
                                        </div>
                                    @endif
                                </dl>
                            @elseif($payload)
                                <dl class="mt-2 grid gap-2 text-xs sm:grid-cols-2">
                                    @foreach($payload as $key => $val)
                                        <div class="min-w-0">
                                            <dt class="text-gray-500 dark:text-gray-400">{{ $humanizeKey((string) $key) }}</dt>
                                            <dd class="break-words font-medium text-gray-800 dark:text-gray-200">{{ is_array($val) ? implode(', ', array_map(fn ($v, $k) => $humanizeKey((string) $k).': '.(is_scalar($v) ? $v : json_encode($v)), $val, array_keys($val))) : $val }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @elseif($activity->additional)
                                <p class="mt-2 whitespace-pre-wrap break-words text-xs text-gray-600 dark:text-gray-300">{{ $activity->additional }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @else
            <div class="rounded-lg border border-dashed border-gray-200 p-6 text-center dark:border-gray-700">
                <p class="text-sm font-medium text-gray-600 dark:text-gray-300">No application history recorded yet.</p>
                <p class="mt-1 text-xs text-gray-500">Stage changes, updates and follow-ups will appear here.</p>
            </div>
        @endif
    </div>
</section>
