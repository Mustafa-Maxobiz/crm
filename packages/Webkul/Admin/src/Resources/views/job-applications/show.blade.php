<x-admin::layouts>
    <x-slot:title>{{ $application->company_name }} — Job Application</x-slot>

    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-900">
            <div class="min-w-0"><x-admin::breadcrumbs name="dashboard" /><h1 class="mt-1 break-words text-xl font-bold text-gray-800 dark:text-white">{{ $application->company_name }} — {{ $application->position }}</h1><p class="mt-1 text-sm text-gray-500">Job ID: <span class="font-mono font-semibold text-gray-800 dark:text-white">{{ $application->job_id }}</span></p></div>
            <div class="flex shrink-0 flex-wrap gap-2"><a class="secondary-button" href="{{ route('admin.job_applications.index') }}">Back to Applications</a>@if(bouncer()->hasPermission('job_applications.edit'))<a class="primary-button" href="{{ route('admin.job_applications.edit',$application->id) }}">Edit Application</a>@endif</div>
        </div>

        <div class="flex flex-wrap items-center gap-2 rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
            <span class="mr-2 text-sm font-semibold text-gray-700 dark:text-gray-300">Application Stage</span>
            @foreach(\Webkul\Lead\Models\JobApplication::BUCKETS as $bucket)
                <span class="rounded-full px-3 py-1.5 text-xs font-semibold {{ $application->bucket === $bucket ? 'bg-brandColor text-white' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' }}">{{ str($bucket)->replace('_',' ')->title() }}</span>
            @endforeach
            @if(bouncer()->hasPermission('job_applications.edit'))
                <a href="{{ route('admin.job_applications.index', ['view_type' => 'kanban']) }}" class="secondary-button ml-auto">Move from Pipeline</a>
            @endif
        </div>

        <div class="relative flex gap-4 max-lg:flex-wrap">
            <aside class="flex w-full min-w-0 flex-col self-start overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900 lg:sticky lg:top-[73px] lg:w-[380px] lg:min-w-[380px]">
                <div class="flex flex-col gap-2 border-b border-gray-200 p-4 dark:border-gray-800">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Company</div>
                    <h2 class="break-words text-lg font-bold text-gray-800 dark:text-white">{{ $application->company_name }}</h2>
                    <p class="break-words text-sm text-gray-600 dark:text-gray-300">{{ $application->position }}</p>
                </div>
                <div class="border-b border-gray-200 p-4 dark:border-gray-800">
                    <h3 class="mb-3 font-semibold text-gray-800 dark:text-white">Application Information</h3>
                    <dl class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] gap-x-3 gap-y-3 text-sm">
                        @foreach(['Developer profile' => $application->developer_profile, 'Country' => $application->country, 'Job source' => $application->jobSource?->name, 'Budget range' => $application->formattedBudget(), 'Application date' => $application->application_date?->format('d/m/Y'), 'Created by' => $application->creator?->name, 'Assigned to' => $application->assignedUser?->name] as $label => $value)
                            <dt class="text-gray-500">{{ $label }}</dt><dd class="break-words font-medium text-gray-800 dark:text-gray-200">{{ $value ?: '--' }}</dd>
                        @endforeach
                    </dl>
                </div>
                <div class="border-b border-gray-200 p-4 dark:border-gray-800">
                    <h3 class="mb-3 font-semibold text-gray-800 dark:text-white">Recruiter Contact</h3>
                    <dl class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] gap-x-3 gap-y-3 text-sm">
                        @foreach(['Name' => $application->recruiter_name, 'Email' => $application->recruiter_email, 'Phone' => $application->recruiter_phone] as $label => $value)
                            <dt class="text-gray-500">{{ $label }}</dt><dd class="break-words font-medium text-gray-800 dark:text-gray-200">{{ $value ?: '--' }}</dd>
                        @endforeach
                    </dl>
                </div>
                <div class="border-b border-gray-200 p-4 dark:border-gray-800">
                    <h3 class="mb-3 font-semibold text-gray-800 dark:text-white">Important Links</h3>
                    <div class="flex flex-col gap-2 text-sm">
                        @if($application->job_description_url)<a class="break-all text-brandColor hover:underline" href="{{ $application->job_description_url }}" target="_blank" rel="noopener noreferrer">Job Description <span class="icon-link"></span></a>@endif
                        @if($application->application_url)<a class="break-all text-brandColor hover:underline" href="{{ $application->application_url }}" target="_blank" rel="noopener noreferrer">Company Application <span class="icon-link"></span></a>@endif
                        @if(!$application->job_description_url && !$application->application_url)<span class="text-gray-500">No external links added.</span>@endif
                    </div>
                </div>
                <div class="p-4">
                    <h3 class="mb-2 font-semibold text-gray-800 dark:text-white">Job Description</h3>
                    <p class="whitespace-pre-wrap break-words text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $application->job_description ?: 'No job description provided.' }}</p>
                </div>
                @if(empty($isDeveloperReadOnly) && $application->remarks)<div class="border-t border-gray-200 bg-amber-50 p-4 dark:border-gray-800 dark:bg-amber-950/20"><h3 class="mb-2 text-sm font-semibold text-amber-800 dark:text-amber-300">Internal Remarks</h3><p class="whitespace-pre-wrap break-words text-sm text-gray-700 dark:text-gray-300">{{ $application->remarks }}</p></div>@endif
            </aside>

            <main class="flex min-w-0 flex-1 flex-col gap-4">
                @unless($isDeveloperReadOnly ?? false)
                <section class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-3 dark:border-gray-800">
                        <div><h2 class="font-semibold text-gray-800 dark:text-white">Follow-up Schedule</h2><p class="mt-1 text-xs text-gray-500">Independent LGE Jobs follow-ups. Automatic intervals are 3, 5 and 7 days between attempts.</p></div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 dark:bg-blue-950 dark:text-blue-200">{{ ucfirst($application->follow_up_mode ?: 'auto') }} follow-up</span>
                            <span class="text-sm font-semibold text-gray-800 dark:text-white">Completed attempts: {{ (int) $application->follow_up_attempt }}{{ $application->follow_up_mode !== 'manual' ? ' / '.count(\Webkul\Lead\Models\JobApplication::AUTOMATIC_FOLLOW_UP_INTERVALS) : '' }}</span>
                        </div>
                    </div>
                    <div class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($application->followUps as $followUp)
                            <article id="job-follow-up-{{ $followUp->id }}" class="scroll-mt-24 flex flex-wrap items-start justify-between gap-3 p-4">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2"><span class="font-semibold text-gray-800 dark:text-white">Attempt {{ $followUp->attempt_number }}</span><span class="rounded-full px-2 py-1 text-xs {{ $followUp->status === 'completed' ? 'bg-green-50 text-green-700' : ($followUp->status === 'pending' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600') }}">{{ ucfirst($followUp->status) }}</span></div>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Due {{ $followUp->scheduled_at?->format('d/m/Y g:i A') }} · Created by {{ $followUp->creator?->name ?: '--' }}</p>
                                    @if($followUp->completed_at)<p class="mt-1 text-xs text-gray-500">Completed {{ $followUp->completed_at->format('d/m/Y g:i A') }} by {{ $followUp->completer?->name ?: '--' }}</p>@endif
                                    @if($followUp->notes)<p class="mt-2 whitespace-pre-wrap text-sm text-gray-700 dark:text-gray-300">{{ $followUp->notes }}</p>@endif
                                </div>
                                @if($application->bucket === 'follow_up' && bouncer()->hasPermission('job_applications.edit') && $followUp->status === 'pending' && (int) $followUp->attempt_number === (int) $application->follow_up_attempt + 1)
                                    <form method="POST" action="{{ route('admin.job_applications.follow_ups.complete', [$application->id, $followUp->id]) }}" class="flex min-w-[240px] flex-1 flex-col gap-2">
                                        @csrf
                                        <textarea name="notes" rows="2" maxlength="10000" placeholder="Follow-up outcome / notes" class="rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800"></textarea>
                                        @if($application->follow_up_mode === 'manual' && (int) $followUp->attempt_number < \Webkul\Lead\Models\JobApplication::MAX_FOLLOW_UP_ATTEMPTS)
                                            <div class="grid gap-1 text-sm font-medium">
                                                Next follow-up (optional)
                                                <v-schedule-zone day-first><v-zoned-datetime name="next_follow_up_at" label="Next follow-up date and time"></v-zoned-datetime></v-schedule-zone>
                                            </div>
                                        @elseif($application->follow_up_mode !== 'manual' && isset(\Webkul\Lead\Models\JobApplication::AUTOMATIC_FOLLOW_UP_INTERVALS[(int) $followUp->attempt_number + 1]))
                                            <p class="text-xs text-gray-600 dark:text-gray-300">Next follow-up will be scheduled in {{ \Webkul\Lead\Models\JobApplication::AUTOMATIC_FOLLOW_UP_INTERVALS[(int) $followUp->attempt_number + 1] }} days.</p>
                                        @else
                                            <p class="text-xs text-gray-600 dark:text-gray-300">Final attempt. The application will stay open.</p>
                                        @endif
                                        <div class="flex justify-end"><button type="submit" class="secondary-button">Mark Follow-up Done</button></div>
                                    </form>
                                @endif
                            </article>
                        @empty
                            <p class="p-6 text-sm text-gray-500">No follow-up attempts have been scheduled for this application.</p>
                        @endforelse
                    </div>
                    @if(isset($followUpNotifications) && $followUpNotifications->isNotEmpty())
                        <div class="border-t border-gray-200 p-4 dark:border-gray-800"><h3 class="mb-2 text-sm font-semibold text-gray-700 dark:text-gray-200">Follow-up Reminders</h3><div class="space-y-2">@foreach($followUpNotifications as $notification)<div class="rounded-md bg-blue-50 p-3 text-sm text-blue-900 dark:bg-blue-950/30 dark:text-blue-200">{{ data_get($notification->payload, 'type') === 'follow_up_due' ? 'Follow-up attempt '.data_get($notification->payload, 'attempt').' is due.' : 'Application reminder' }} <span class="text-xs opacity-70">{{ $notification->created_at?->format('d/m/Y g:i A') }}</span></div>@endforeach</div></div>
                    @endif
                </section>
                @endunless

                @unless($isDeveloperReadOnly ?? false)
                @if($application->bucket === 'won' || $application->bucket === 'lost')
                    <section class="overflow-hidden rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                        <h2 class="font-semibold text-gray-800 dark:text-white">{{ $application->bucket === 'won' ? 'Offer Details' : 'Lost Application Details' }}</h2>
                        @if($application->bucket === 'won')
                            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div><p class="text-xs text-gray-500">Offer Salary</p><p class="font-semibold text-gray-800 dark:text-white">{{ $application->offer_salary !== null ? number_format((float) $application->offer_salary, 2).' '.($application->offer_currency ?: '') : '--' }}</p></div>
                                <div><p class="text-xs text-gray-500">Offer Date</p><p class="font-semibold text-gray-800 dark:text-white">{{ $application->offer_date?->format('d/m/Y') ?: '--' }}</p></div>
                                <div><p class="text-xs text-gray-500">Expected Joining</p><p class="font-semibold text-gray-800 dark:text-white">{{ $application->expected_joining_date?->format('d/m/Y') ?: '--' }}</p></div>
                                <div><p class="text-xs text-gray-500">Closed At</p><p class="font-semibold text-gray-800 dark:text-white">{{ $application->closed_at?->format('d/m/Y g:i A') ?: '--' }}</p></div>
                            </div>
                        @else
                            <p class="mt-3 text-sm font-semibold text-gray-800 dark:text-white">{{ str($application->loss_reason)->replace('_', ' ')->title() }}</p>
                            @if($application->loss_notes)<p class="mt-1 whitespace-pre-wrap text-sm text-gray-600 dark:text-gray-300">{{ $application->loss_notes }}</p>@endif
                        @endif
                    </section>
                @endif
                @endunless

                <section class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-3 dark:border-gray-800"><div><h2 class="font-semibold text-gray-800 dark:text-white">Interviews & Assessments</h2><p class="mt-1 text-xs text-gray-500">Create and manage developer activities for this application.</p></div><span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $developerActivities->count() }} activities</span></div>
                    @if(bouncer()->hasPermission('job_applications.edit'))
                        <div class="border-b border-gray-200 p-4 dark:border-gray-800">
                            @php
                                $createActivityType = old('type') === 'assessment' && !old('_method') ? 'assessment' : 'interview';
                                $oldActivityInput = static fn (string $field): string => !old('_method') && in_array(old('type'), ['interview', 'assessment'], true) && is_string(old($field)) ? old($field) : '';
                                $newActivityDeveloperId = !old('_method') && in_array(old('type'), ['interview', 'assessment'], true)
                                    ? $oldActivityInput('assigned_developer_id')
                                    : $preferredDeveloperId;
                            @endphp
                            <v-job-activity-type :initial-type="@js($createActivityType)" v-slot="{ type, select }">
                                <form method="POST" action="{{ route('admin.job_applications.developer_activities.store', $application->id) }}" class="grid gap-3 md:grid-cols-2" data-job-activity-create>
                                    @csrf
                                    <label class="grid gap-1 text-sm font-medium">
                                        Activity type
                                        <select name="type" :value="type" @change="select($event.target.value)" class="h-10 rounded-md border border-gray-300 px-3 dark:border-gray-700 dark:bg-gray-800">
                                            <option value="interview">Interview</option>
                                            <option value="assessment">Assessment</option>
                                        </select>
                                    </label>
                                    <label class="grid gap-1 text-sm font-medium">
                                        Activity title
                                        <input name="title" required value="{{ $oldActivityInput('title') }}" class="h-10 rounded-md border border-gray-300 px-3 dark:border-gray-700 dark:bg-gray-800" :placeholder="type === 'interview' ? 'e.g. Technical Interview - Round 1' : 'e.g. Technical Assessment'">
                                    </label>
                                    <label class="grid gap-1 text-sm font-medium">
                                        Assign developer
                                        <select name="assigned_developer_id" required class="h-10 rounded-md border border-gray-300 px-3 dark:border-gray-700 dark:bg-gray-800">
                                            <option value="">Select developer</option>
                                            @foreach($developers as $developer)
                                                <option value="{{ $developer->id }}" @selected((string) $newActivityDeveloperId === (string) $developer->id)>{{ $developer->name }}</option>
                                            @endforeach
                                        </select>
                                    </label>

                                    @include('admin::job-applications._activity-schedule-fields', ['editingActivity' => null])

                                    <label class="grid gap-1 text-sm font-medium md:col-span-2">
                                        Instructions
                                        <textarea name="instructions" rows="3" class="rounded-md border border-gray-300 px-3 py-2 dark:border-gray-700 dark:bg-gray-800">{{ $oldActivityInput('instructions') }}</textarea>
                                    </label>
                                    <div class="flex justify-end md:col-span-2"><button class="primary-button">Create &amp; Assign Activity</button></div>
                                </form>
                            </v-job-activity-type>
                        </div>
                    @endif
                    <div class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($developerActivities as $activity)
                            <article id="job-activity-{{ $activity->id }}" class="scroll-mt-24 p-4">
                                <div class="flex flex-wrap items-start justify-between gap-3"><div class="min-w-0"><div class="mb-2 flex flex-wrap items-center gap-2"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $activity->type==='interview'?'bg-blue-50 text-blue-700':'bg-violet-50 text-violet-700' }}">{{ ucfirst($activity->type) }}</span><span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ str($activity->status)->replace('_',' ')->title() }}</span></div><h3 class="break-words font-semibold text-gray-800 dark:text-white">{{ $activity->title }}</h3><p class="mt-1 text-sm text-gray-500">Assigned to {{ $activity->developer?->name ?: '--' }} · Created by {{ $activity->creator?->name ?: '--' }}</p></div><div class="text-right text-sm text-gray-500">@if($activity->scheduled_start){{ $activity->scheduled_start->format('d/m/Y g:i A') }}@elseif($activity->deadline)Due {{ $activity->deadline->format('d/m/Y g:i A') }}@endif</div></div>
                                @if($activity->instructions)<p class="mt-3 whitespace-pre-wrap break-words text-sm text-gray-600 dark:text-gray-300">{{ $activity->instructions }}</p>@endif
                                @if($activity->notes)<div class="mt-3 rounded-md bg-gray-50 p-3 dark:bg-gray-800"><h4 class="text-xs font-semibold uppercase text-gray-500">Developer Notes</h4><p class="mt-1 whitespace-pre-wrap break-words text-sm">{{ $activity->notes }}</p></div>@endif
                                @if($activity->review)<div class="mt-2 rounded-md bg-gray-50 p-3 dark:bg-gray-800"><h4 class="text-xs font-semibold uppercase text-gray-500">Developer Review</h4><p class="mt-1 whitespace-pre-wrap break-words text-sm">{{ $activity->review }}</p></div>@endif
                                @if($activity->submission_url)<a class="mt-2 inline-block break-all text-sm text-brandColor hover:underline" href="{{ $activity->submission_url }}" target="_blank" rel="noopener noreferrer">View assessment submission</a>@endif
                                <details class="mt-3"><summary class="cursor-pointer text-sm font-medium text-brandColor">Activity audit history ({{ $activity->events->count() }})</summary><ol class="mt-3 space-y-2 border-l border-gray-200 pl-4 dark:border-gray-700">@foreach($activity->events as $event)<li class="text-xs text-gray-500"><span class="font-semibold text-gray-700 dark:text-gray-300">{{ str($event->event_type)->replace('_',' ')->title() }}</span> · {{ $event->actor?->name ?: 'System' }} · {{ $event->created_at?->format('d/m/Y g:i A') }}</li>@endforeach</ol></details>
                                @if(bouncer()->hasPermission('job_applications.edit') && !in_array($activity->status,['completed','cancelled'],true))
                                    <details class="mt-3 border-t border-gray-100 pt-3 dark:border-gray-800">
                                        <summary class="cursor-pointer text-sm font-medium text-gray-700 dark:text-gray-300">Reschedule, reassign or cancel</summary>
                                        <form method="POST" action="{{ route('admin.job_applications.developer_activities.update', [$application->id, $activity->id]) }}" class="mt-3 grid gap-3 md:grid-cols-2" data-job-activity-edit>
                                            @csrf
                                            @method('PUT')
                                            <label class="grid gap-1 text-sm font-medium">
                                                Activity title
                                                <input name="title" required value="{{ $activity->title }}" class="h-10 rounded-md border border-gray-300 px-3 dark:border-gray-700 dark:bg-gray-800">
                                            </label>
                                            <label class="grid gap-1 text-sm font-medium">
                                                Assign developer
                                                <select name="assigned_developer_id" required class="h-10 rounded-md border border-gray-300 px-3 dark:border-gray-700 dark:bg-gray-800">
                                                    @foreach($developers as $developer)
                                                        <option value="{{ $developer->id }}" @selected($developer->id === $activity->assigned_developer_id)>{{ $developer->name }}</option>
                                                    @endforeach
                                                </select>
                                            </label>

                                            @include('admin::job-applications._activity-schedule-fields', ['editingActivity' => $activity])

                                            <label class="grid gap-1 text-sm font-medium md:col-span-2">
                                                Instructions
                                                <textarea name="instructions" rows="2" class="rounded-md border border-gray-300 px-3 py-2 dark:border-gray-700 dark:bg-gray-800">{{ $activity->instructions }}</textarea>
                                            </label>
                                            <div class="flex flex-wrap justify-end gap-2 md:col-span-2"><button class="secondary-button">Save Activity</button></div>
                                        </form>
                                        <form method="POST" action="{{ route('admin.job_applications.developer_activities.cancel', [$application->id, $activity->id]) }}" class="mt-2">
                                            @csrf
                                            @method('DELETE')
                                            <button class="secondary-button">Cancel Activity</button>
                                        </form>
                                    </details>
                                @endif
                            </article>
                        @empty
                            <p class="p-8 text-center text-sm text-gray-500">No interviews or assessments have been assigned to this application yet.</p>
                        @endforelse
                    </div>
                </section>
                @include('admin::job-applications._history')
            </main>
        </div>
    </div>
    @pushOnce('scripts')
        <script type="module">
            app.component('v-job-activity-type', {
                props: {
                    initialType: { type: String, default: 'interview' },
                },
                data() {
                    return { type: this.initialType === 'assessment' ? 'assessment' : 'interview' };
                },
                methods: {
                    select(type) {
                        if (['interview', 'assessment'].includes(type)) {
                            this.type = type;
                        }
                    },
                },
                template: '<slot :type="type" :select="select"></slot>',
            });
        </script>
    @endPushOnce
</x-admin::layouts>
