<x-admin::layouts>
    <x-slot:title>Job Applications</x-slot>

    <div class="flex flex-col gap-4">
        {!! view_render_event('admin.job_applications.index.header.before') !!}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-900">
            <div class="flex flex-col gap-1">
                <x-admin::breadcrumbs name="dashboard" />
                <h1 class="text-xl font-bold text-gray-800 dark:text-white">Job Applications</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400">Manage company applications, hiring stages, interviews and assessments.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.job_applications.index', array_merge(request()->query(), ['view_type' => 'table'])) }}" class="{{ $viewType === 'table' ? 'primary-button' : 'secondary-button' }}">Table View</a>
                <a href="{{ route('admin.job_applications.index', array_merge(request()->query(), ['view_type' => 'kanban'])) }}" class="{{ $viewType === 'kanban' ? 'primary-button' : 'secondary-button' }}">Pipeline View</a>
                @if($canViewTeamPerformance ?? false)
                    <a href="{{ route('admin.job_applications.team_performance.index') }}" class="secondary-button">Team Performance</a>
                @endif
                @if($canManageJobSources ?? false)
                    <a href="{{ route('admin.settings.job_sources.index') }}" class="secondary-button">Manage Job Sources</a>
                @endif
                @if(bouncer()->hasPermission('job_applications.create'))
                    <a class="primary-button" href="{{ route('admin.job_applications.create') }}"><span class="icon-add text-base"></span> New Application</a>
                @endif
            </div>
        </div>
        {!! view_render_event('admin.job_applications.index.header.after') !!}

        @if(($canViewTeamPerformance ?? false) || bouncer()->hasPermission('job_applications.create'))
            <div class="flex flex-wrap items-end justify-between gap-4 rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
                @if($canViewTeamPerformance ?? false)
                    <form method="GET" action="{{ route('admin.job_applications.index') }}" class="flex flex-wrap items-end gap-3">
                        <input type="hidden" name="view_type" value="{{ $viewType }}">
                        @if(request()->filled('search'))<input type="hidden" name="search" value="{{ request('search') }}">@endif
                        <label class="grid gap-1 text-sm font-medium dark:text-white">
                            Responsibility
                            <select name="team_scope" class="custom-select h-10 min-w-48 rounded-md border border-gray-200 bg-white px-3 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                                <option value="all" @selected(request('team_scope','all') === 'all')>All visible applications</option>
                                <option value="mine" @selected(request('team_scope') === 'mine')>My applications</option>
                                <option value="team" @selected(request('team_scope') === 'team')>Team member applications</option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm font-medium dark:text-white">
                            Team Member
                            <select name="team_member_id" class="custom-select h-10 min-w-48 rounded-md border border-gray-200 bg-white px-3 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                                <option value="">All members</option>
                                @foreach($teamPerformanceMembers as $member)
                                    <option value="{{ $member->id }}" @selected((string) request('team_member_id') === (string) $member->id)>{{ $member->name }}{{ $member->status ? '' : ' (Inactive)' }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="primary-button">Apply Filters</button>
                        <a href="{{ route('admin.job_applications.index', ['view_type' => $viewType]) }}" class="secondary-button">Reset</a>
                    </form>
                @endif

                @if(bouncer()->hasPermission('job_applications.create'))
                    <form id="default-developer" method="POST" action="{{ route('admin.job_applications.default_developer.update') }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="view_type" value="{{ $viewType }}">
                        <div class="flex min-w-0 flex-col gap-1">
                            <label for="default-developer-select" class="text-sm font-medium text-gray-800 dark:text-white">My Default Developer Profile</label>
                            <p class="text-xs text-gray-600 dark:text-gray-300">Preselected for your new applications. You can change it for each application.</p>
                            <select id="default-developer-select" name="default_developer_id" class="custom-select h-10 w-full rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                                <option value="">No default</option>
                                @foreach($developers as $developer)
                                    <option value="{{ $developer->id }}" @selected((string) old('default_developer_id', $defaultDeveloperId) === (string) $developer->id)>{{ $developer->name }}</option>
                                @endforeach
                            </select>
                            @error('default_developer_id')
                                <p class="text-xs text-red-600 dark:text-red-300">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit" class="secondary-button">Save Default</button>
                    </form>
                @endif
            </div>
        @endif

        @if($viewType === 'kanban')
            <div class="min-w-0 max-w-full rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <form method="GET" action="{{ route('admin.job_applications.index') }}" class="flex min-w-0 flex-1 flex-wrap gap-2">
                        <input type="hidden" name="view_type" value="kanban">
                        @if($canViewTeamPerformance ?? false)
                            @if(request()->filled('team_scope'))<input type="hidden" name="team_scope" value="{{ request('team_scope') }}">@endif
                            @if(request()->filled('team_member_id'))<input type="hidden" name="team_member_id" value="{{ request('team_member_id') }}">@endif
                        @endif
                        <input name="search" value="{{ request('search') }}" placeholder="Search by Job ID, company or position..." class="h-10 min-w-[220px] flex-1 rounded-md border border-gray-300 px-3 dark:border-gray-700 dark:bg-gray-800">
                        <button class="primary-button">Filter</button>
                    </form>
                </div>

                <v-job-applications-pipeline
                    :initial-buckets='@json($kanbanApplications)'
                    :bucket-order='@json($buckets)'
                    :bucket-labels='@json(collect($buckets)->mapWithKeys(fn ($bucket) => [$bucket => str($bucket)->replace("_", " ")->title()]))'
                    :has-more='@json($kanbanHasMore)'
                    transition-url-template="{{ route('admin.job_applications.transition', ['id' => '__APPLICATION_ID__']) }}"
                    complete-follow-up-url-template="{{ route('admin.job_applications.follow_ups.complete', ['id' => '__APPLICATION_ID__', 'followUpId' => '__FOLLOW_UP_ID__']) }}"
                    :developers='@json($developers)'
                    show-url-template="{{ route('admin.job_applications.show', ['id' => '__APPLICATION_ID__']) }}"
                    create-url="{{ route('admin.job_applications.create') }}"
                    :can-edit='@json(bouncer()->hasPermission("job_applications.edit"))'
                    :can-create='@json(bouncer()->hasPermission("job_applications.create"))'
                ></v-job-applications-pipeline>
                @if(collect($kanbanHasMore)->contains(true))<p class="mt-2 text-xs text-gray-500">Showing up to 250 applications per bucket. Use Table View to access the complete list.</p>@endif
            </div>
        @else
            <x-admin::datagrid :src="route('admin.job_applications.index')" :realtime="true" fixed-height>
                <x-admin::shimmer.datagrid />
            </x-admin::datagrid>
        @endif
    </div>

@pushOnce('scripts')
    <script type="text/x-template" id="v-job-applications-pipeline-template">
        <div class="flex w-full min-w-0 flex-col gap-3">
            <div class="flex w-full min-w-0 gap-2.5 overflow-x-auto pb-3" style="overflow-x: auto;">
                <section v-for="bucket in bucketOrder" :key="bucket" :data-job-bucket="bucket" class="flex shrink-0 flex-col gap-1 rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900" style="flex: 0 0 295px; min-width: 295px; max-width: 295px;">
                    <div class="flex flex-col gap-1 px-2 py-3">
                        <div class="flex items-center justify-between"><span class="text-xs font-medium dark:text-white">@{{ bucketLabels[bucket] }} (@{{ buckets[bucket].length }}@{{ bucketHasMore[bucket] ? '+' : '' }})</span><a v-if="bucket === 'new_application' && canCreate" :href="createUrl" class="icon-add rounded p-1 text-lg text-gray-600 hover:bg-gray-200 dark:text-gray-400 dark:hover:bg-gray-800" title="Create application"></a></div>
                        <div class="h-1 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-800"><div class="h-1 bg-green-500" style="width:100%"></div></div>
                    </div>
                    <draggable class="flex h-[calc(100vh-317px)] flex-col gap-2 overflow-y-auto p-2" :class="{ 'justify-center': !buckets[bucket].length }" ghost-class="draggable-ghost" handle=".job-application-card" :animation="200" :list="buckets[bucket]" item-key="id" group="job-applications" :disabled="!canEdit" @start="isDragging = true" @end="finishDragging" @change="onBucketChange(bucket, $event)">
                        <template #header>
                            <div v-if="!buckets[bucket].length" class="flex min-h-40 flex-col items-center justify-center rounded-md border border-dashed border-gray-200 px-3 py-6 text-center dark:border-gray-700">
                                <img class="mb-2 h-16 opacity-60 dark:invert" src="{{ vite()->asset('images/empty-placeholders/pipedrive.svg') }}" alt="">
                                <p class="text-sm font-semibold text-gray-700 dark:text-gray-200">Your Applications List is Empty</p><p class="mt-1 text-xs text-gray-400">Drag an application here.</p>
                            </div>
                        </template>
                        <template #item="{ element }">
                            <article
                                class="job-application-card flex cursor-pointer flex-col gap-4 rounded-md border border-gray-100 bg-gray-50 p-2 transition-all duration-150 hover:-translate-y-0.5 hover:border-gray-300 hover:shadow-md active:cursor-grabbing dark:border-gray-700 dark:bg-gray-800"
                                role="link" tabindex="0"
                                :aria-label="'Open application: ' + element.company_name + ' — ' + element.position"
                                @click="openApplication(element, $event)"
                                @keydown.enter.prevent="openApplication(element, $event)"
                                @keydown.space.prevent="openApplication(element, $event)"
                            >
                                <div class="flex items-start justify-between gap-2"><div class="flex min-w-0 items-center gap-1.5"><div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-semibold text-blue-700">@{{ (element.company_name || '?').charAt(0).toUpperCase() }}</div><div class="flex min-w-0 flex-col gap-0.5"><span class="truncate text-xs font-medium text-gray-800 dark:text-white">@{{ element.company_name }}</span><span class="truncate text-[10px] text-gray-500">@{{ element.position }}</span></div></div><span class="shrink-0 rounded-full border border-amber-300 bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-amber-800">@{{ element.assigned_user?.name ? 'Assigned' : 'Unassigned' }}</span></div>
                                <p v-if="element.job_id" class="break-all font-mono text-xs font-semibold text-gray-700 dark:text-gray-200">@{{ element.job_id }}</p>
                                <p class="text-xs font-medium text-gray-800 dark:text-gray-200">@{{ element.position }}</p>
                                <div class="flex flex-col gap-1"><span class="text-[10px] font-semibold uppercase text-gray-500 dark:text-gray-300">Application</span><div class="flex flex-wrap gap-1"><span class="rounded-xl bg-gray-200 px-2 py-1 text-xs dark:bg-gray-700 dark:text-white">@{{ element.developer_profile || 'Profile not set' }}</span><span v-if="element.country" class="rounded-xl bg-gray-200 px-2 py-1 text-xs dark:bg-gray-700 dark:text-white">@{{ element.country }}</span><span v-if="element.job_source?.name" class="rounded-xl bg-gray-200 px-2 py-1 text-xs dark:bg-gray-700 dark:text-white">@{{ element.job_source.name }}</span><span class="rounded-xl bg-gray-200 px-2 py-1 text-xs dark:bg-gray-700 dark:text-white">@{{ formatDate(element.application_date) }}</span><span v-if="bucket === 'follow_up' && element.next_follow_up_at" class="rounded-xl px-2 py-1 text-xs font-semibold" :class="isFollowUpOverdue(element) ? 'border border-red-200 bg-red-100 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300' : 'bg-blue-100 text-blue-800 dark:bg-blue-950/40 dark:text-blue-300'">@{{ isFollowUpOverdue(element) ? 'Overdue · ' : 'Next · ' }}@{{ formatDateTime(element.next_follow_up_at) }}</span></div></div>
                                <div v-if="bucket === 'follow_up'" class="flex flex-col gap-2 rounded-md border border-gray-200 p-2 text-xs dark:border-gray-700" data-job-follow-up-summary>
                                    <div class="flex flex-wrap items-center justify-between gap-1">
                                        <span class="font-medium text-gray-700 dark:text-gray-200">Completed attempts</span>
                                        <span class="font-semibold tabular-nums text-gray-900 dark:text-white">@{{ Number(element.follow_up_attempt || 0) }}<template v-if="element.follow_up_mode !== 'manual'"> / @{{ Object.keys(automaticFollowUpIntervals).length }}</template></span>
                                    </div>
                                    <button v-if="canEdit && element.pending_follow_up_id && element.next_follow_up_at" type="button" class="secondary-button justify-center text-xs" @pointerdown.stop @mousedown.stop @click.stop="openFollowUpCompletion(element)" @keydown.stop>Mark Follow-up Done</button>
                                    <span v-else-if="!element.next_follow_up_at" class="text-gray-600 dark:text-gray-300">No next follow-up scheduled</span>
                                </div>
                                <div v-if="['interview', 'assessment'].includes(bucket) && latestActivity(element)" class="rounded-md border p-2 text-xs transition-colors" :class="activityStatusClass(latestActivity(element))">
                                    <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-semibold">@{{ latestActivity(element).title }}</span>
                                        <span class="rounded-full bg-white/70 px-2 py-0.5 text-[10px] font-bold uppercase dark:bg-black/20">@{{ activityStatusLabel(latestActivity(element)) }}</span>
                                    </div>
                                    <p>@{{ latestActivity(element).developer?.name || 'Developer not assigned' }}</p>
                                    <p class="mt-1">@{{ bucket === 'interview' ? 'Interview' : 'Deadline' }} · @{{ formatDateTime(latestActivity(element).scheduled_start || latestActivity(element).deadline) }}</p>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 pt-2 dark:border-gray-700"><span class="truncate text-[10px] text-gray-500">@{{ element.assigned_user?.name || 'Unassigned' }}</span><a :href="showUrlTemplate.replace('__APPLICATION_ID__', element.id)" class="text-xs font-medium text-brandColor hover:underline" @click.stop>View Application</a></div>
                            </article>
                        </template>
                    </draggable>
                    <p v-if="bucketHasMore[bucket]" class="px-2 pb-2 text-[10px] text-gray-500">Showing latest 250. Use Table View for all applications.</p>
                </section>
            </div>

            <div v-if="pendingFollowUpCompletion" class="fixed inset-0 z-[10020] flex items-center justify-center bg-black/50 p-4" @click.self="cancelFollowUpCompletion">
                <section role="dialog" aria-modal="true" aria-label="Complete Follow-up" class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white shadow-xl dark:bg-gray-900">
                    <header class="border-b border-gray-200 px-5 py-4 dark:border-gray-800">
                        <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Complete Follow-up</h2>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">@{{ pendingFollowUpCompletion.company_name }} · @{{ pendingFollowUpCompletion.position }}</p>
                    </header>
                    <form class="flex flex-col gap-4 p-5" @submit.prevent="saveFollowUpCompletion">
                        <p class="text-sm font-medium text-gray-800 dark:text-white">Mark attempt @{{ Number(pendingFollowUpCompletion.follow_up_attempt || 0) + 1 }} as done?</p>
                        <p v-if="pendingFollowUpCompletion.follow_up_mode !== 'manual'" class="text-sm text-gray-600 dark:text-gray-300">
                            @{{ automaticFollowUpIntervals[Number(pendingFollowUpCompletion.follow_up_attempt || 0) + 2] ? 'The next follow-up will be scheduled automatically in ' + automaticFollowUpIntervals[Number(pendingFollowUpCompletion.follow_up_attempt || 0) + 2] + ' days.' : 'This is the final automatic attempt. The application will stay open.' }}
                        </p>
                        <label class="grid gap-1 text-sm font-medium">Follow-up outcome / notes (optional)
                            <textarea v-model="followUpCompletionForm.notes" rows="3" maxlength="10000" class="rounded-md border border-gray-300 px-3 py-2 dark:border-gray-700 dark:bg-gray-800"></textarea>
                        </label>
                        <div v-if="pendingFollowUpCompletion.follow_up_mode === 'manual' && Number(pendingFollowUpCompletion.follow_up_attempt || 0) + 1 < maxFollowUpAttempts" class="grid gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <p class="font-medium">Next follow-up (optional)</p>
                            <v-schedule-zone day-first><v-zoned-datetime v-model="followUpCompletionForm.next_follow_up_at" label="Next follow-up date and time"></v-zoned-datetime></v-schedule-zone>
                            <p class="text-xs text-gray-600 dark:text-gray-300">Leave blank if you do not want to schedule another follow-up.</p>
                        </div>
                        <p v-if="followUpCompletionError" role="alert" class="rounded-md bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/30 dark:text-red-300">@{{ followUpCompletionError }}</p>
                        <footer class="flex justify-end gap-2 border-t border-gray-200 pt-4 dark:border-gray-800">
                            <button type="button" class="secondary-button" :disabled="savingFollowUpCompletion" @click="cancelFollowUpCompletion">Cancel</button>
                            <button type="submit" class="primary-button" :disabled="savingFollowUpCompletion">@{{ savingFollowUpCompletion ? 'Completing...' : 'Confirm & Complete' }}</button>
                        </footer>
                    </form>
                </section>
            </div>

            <div v-if="pendingTransition" class="fixed inset-0 z-[10020] flex items-center justify-center bg-black/50 p-4" @click.self="cancelTransition">
                <section class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white shadow-xl dark:bg-gray-900">
                    <header class="sticky top-0 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900"><div><h2 class="text-lg font-semibold dark:text-white">Move to @{{ bucketLabels[pendingTransition.bucket] }}</h2><p class="mt-1 text-sm text-gray-500">@{{ pendingTransition.application.company_name }} · @{{ pendingTransition.application.position }}</p></div><button type="button" class="rounded p-2 text-gray-500" @click="cancelTransition">✕</button></header>
                    <form class="flex flex-col gap-4 p-5" @submit.prevent="saveTransition">
                        <template v-if="pendingTransition.bucket === 'new_application'">
                            <div class="rounded-lg bg-blue-50 p-3 text-sm text-blue-900 dark:bg-blue-950/30 dark:text-blue-200">Move this application to New Application. Any pending follow-up schedule will be cancelled.</div>
                        </template>
                        <template v-else-if="pendingTransition.bucket === 'follow_up'">
                            <div class="rounded-lg bg-blue-50 p-3 text-sm text-blue-900 dark:bg-blue-950/30 dark:text-blue-200">Independent LGE Jobs follow-ups: 3 days, then 5 days, then 7 days between attempts. The application is not automatically closed after the third attempt.</div>
                            <label class="grid gap-1 text-sm font-medium">Follow-up method<select v-model="transitionForm.follow_up_mode" class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"><option value="auto">Automatic — 3, 5, 7 day intervals</option><option value="manual">Manual — choose next date</option></select></label>
                            <div v-if="transitionForm.follow_up_mode === 'manual'" class="grid gap-1 text-sm font-medium">Next follow-up date and time<v-schedule-zone day-first><v-zoned-datetime v-model="transitionForm.next_follow_up_at" label="Next follow-up date and time" required></v-zoned-datetime></v-schedule-zone></div>
                        </template>
                        <template v-else-if="pendingTransition.bucket === 'interview'">
                            <div class="grid gap-3 md:grid-cols-2">
                                <label class="grid gap-1 text-sm font-medium md:col-span-2">Interview round / title<input v-model="transitionForm.activity_title" required placeholder="Technical Interview — Round 1" class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"></label>
                                <label class="grid gap-1 text-sm font-medium md:col-span-2">Assign Developer<select v-model="transitionForm.assigned_developer_id" required class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"><option value="">Select developer</option><option v-for="developer in developers" :key="developer.id" :value="String(developer.id)">@{{ developer.name }}</option></select></label>
                                <v-schedule-zone day-first class="md:col-span-2"><div class="grid items-start gap-3 md:grid-cols-2"><div class="grid min-w-0 gap-1 text-sm font-medium">Interview start<v-zoned-datetime v-model="transitionForm.scheduled_start" label="Interview start" required></v-zoned-datetime></div>
                                <div class="grid min-w-0 gap-1 text-sm font-medium">Interview end<v-zoned-datetime v-model="transitionForm.scheduled_end" label="Interview end" required></v-zoned-datetime></div></div></v-schedule-zone>
                                <label class="grid gap-1 text-sm font-medium">Meeting link<input v-model="transitionForm.meeting_url" type="url" placeholder="https://meet..." class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"></label>
                                <label class="grid gap-1 text-sm font-medium">Meeting location<input v-model="transitionForm.meeting_location" placeholder="Online / Office" class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"></label>
                                <label class="grid gap-1 text-sm font-medium md:col-span-2">Instructions<textarea v-model="transitionForm.instructions" rows="3" class="rounded-md border px-3 py-2 dark:border-gray-700 dark:bg-gray-800"></textarea></label>
                            </div>
                        </template>
                        <template v-else-if="pendingTransition.bucket === 'assessment'">
                            <div class="grid gap-3 md:grid-cols-2">
                                <label class="grid gap-1 text-sm font-medium md:col-span-2">Assessment round / title<input v-model="transitionForm.activity_title" required placeholder="Take-home Assessment — Round 1" class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"></label>
                                <label class="grid gap-1 text-sm font-medium md:col-span-2">Assign Developer<select v-model="transitionForm.assigned_developer_id" required class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"><option value="">Select developer</option><option v-for="developer in developers" :key="developer.id" :value="String(developer.id)">@{{ developer.name }}</option></select></label>
                                <label class="grid gap-1 text-sm font-medium md:col-span-2">Assessment URL<input v-model="transitionForm.assessment_url" type="url" required class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"></label>
                                <div class="grid gap-1 text-sm font-medium md:col-span-2">Deadline<v-schedule-zone day-first><v-zoned-datetime v-model="transitionForm.deadline" label="Deadline" required></v-zoned-datetime></v-schedule-zone></div>
                                <label class="grid gap-1 text-sm font-medium md:col-span-2">Instructions<textarea v-model="transitionForm.instructions" rows="3" class="rounded-md border px-3 py-2 dark:border-gray-700 dark:bg-gray-800"></textarea></label>
                            </div>
                        </template>
                        <template v-else-if="pendingTransition.bucket === 'won'">
                            <div class="grid gap-3 md:grid-cols-2">
                                <label class="grid gap-1 text-sm font-medium">Offer salary<input name="offer_salary" v-model="transitionForm.offer_salary" type="number" min="0" step="0.01" class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"></label>
                                <label class="grid gap-1 text-sm font-medium">Currency<input name="offer_currency" v-model="transitionForm.offer_currency" type="text" maxlength="3" placeholder="USD" class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"></label>
                                <label class="grid gap-1 text-sm font-medium">Offer date<input v-model="transitionForm.offer_date" type="date" class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"></label>
                                <label class="grid gap-1 text-sm font-medium">Expected joining date<input v-model="transitionForm.expected_joining_date" type="date" class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"></label>
                            </div>
                        </template>
                        <template v-else-if="pendingTransition.bucket === 'lost'">
                            <label class="grid gap-1 text-sm font-medium">Reason for loss<select v-model="transitionForm.loss_reason" required class="h-10 rounded-md border px-3 dark:border-gray-700 dark:bg-gray-800"><option value="">Select reason</option><option value="company_rejected">Company rejected</option><option value="candidate_rejected">Candidate rejected</option><option value="position_filled">Position filled</option><option value="budget_cancelled">Budget cancelled</option><option value="better_offer">Candidate accepted another offer</option><option value="no_response">No response</option><option value="other">Other</option></select></label>
                            <label class="grid gap-1 text-sm font-medium">Additional notes<textarea v-model="transitionForm.loss_notes" rows="4" class="rounded-md border px-3 py-2 dark:border-gray-700 dark:bg-gray-800"></textarea></label>
                        </template>
                        <div v-if="transitionError" class="rounded-md bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/30 dark:text-red-300">@{{ transitionError }}</div>
                        <footer class="flex justify-end gap-2 border-t border-gray-200 pt-4 dark:border-gray-800"><button type="button" class="secondary-button" :disabled="savingTransition" @click="cancelTransition">Cancel</button><button type="submit" class="primary-button" :disabled="savingTransition">@{{ savingTransition ? 'Saving...' : 'Confirm & Move Application' }}</button></footer>
                    </form>
                </section>
            </div>
        </div>
    </script>
    <script type="module">
        app.component('v-job-applications-pipeline', {
            template: '#v-job-applications-pipeline-template',
            props: {
                initialBuckets: { type: Object, required: true }, bucketOrder: { type: Array, required: true },
                bucketLabels: { type: Object, required: true }, hasMore: { type: Object, default: () => ({}) },
                moveUrlTemplate: { type: String, required: true }, transitionUrlTemplate: { type: String, required: true },
                completeFollowUpUrlTemplate: { type: String, required: true },
                showUrlTemplate: { type: String, required: true }, createUrl: { type: String, required: true },
                developers: { type: Array, default: () => [] }, canEdit: { type: Boolean, default: false }, canCreate: { type: Boolean, default: false },
            },
            data() {
                return {
                    automaticFollowUpIntervals: @json(\Webkul\Lead\Models\JobApplication::AUTOMATIC_FOLLOW_UP_INTERVALS),
                    maxFollowUpAttempts: @json(\Webkul\Lead\Models\JobApplication::MAX_FOLLOW_UP_ATTEMPTS),
                    buckets: Object.fromEntries(Object.entries(this.initialBuckets).map(([key, records]) => [key, [...records]])),
                    bucketHasMore: { ...this.hasMore },
                    refreshVersion: 0,
                    pendingTransition: null, transitionForm: {}, savingTransition: false, transitionError: '', isDragging: false, lastDragEndedAt: 0,
                    pendingFollowUpCompletion: null, followUpCompletionForm: {}, savingFollowUpCompletion: false, followUpCompletionError: '',
                };
            },
            mounted() {
                this.unsubscribeRecordSync = window.crmLeadsSync?.subscribe(message => {
                    if (!message.url || /\/admin\/(?:job-applications|developer\/activities)(?:\/|$|\?)/i.test(message.url)) {
                        this.queueBucketRefresh();
                    }
                });
                document.addEventListener('visibilitychange', this.handleBucketVisibility);
                window.addEventListener('focus', this.handleBucketVisibility);
            },
            beforeUnmount() {
                this.unsubscribeRecordSync?.();
                document.removeEventListener('visibilitychange', this.handleBucketVisibility);
                window.removeEventListener('focus', this.handleBucketVisibility);
                clearTimeout(this._bucketRefreshTimer);
                this.refreshVersion++;
            },
            methods: {
                handleBucketVisibility() {
                    if (document.visibilityState === 'visible') this.queueBucketRefresh();
                },
                queueBucketRefresh() {
                    clearTimeout(this._bucketRefreshTimer);
                    this._bucketRefreshTimer = setTimeout(() => this.refreshBuckets(), 250);
                },
                async refreshBuckets(force = false) {
                    if (!force && (this.isDragging || this.pendingTransition || this.savingTransition || this.pendingFollowUpCompletion || this.savingFollowUpCompletion)) return;
                    const version = ++this.refreshVersion;
                    try {
                        const params = Object.fromEntries(new URLSearchParams(window.location.search));
                        const response = await this.$axios.get("{{ route('admin.job_applications.index') }}", {
                            params: { ...params, view_type: 'kanban', pipeline_data: 1 },
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        });
                        // An older response must never undo a newer drag or transition.
                        if (version !== this.refreshVersion || this.isDragging || this.pendingTransition || this.pendingFollowUpCompletion) return;
                        this.buckets = response.data.buckets;
                        this.bucketHasMore = response.data.has_more;
                    } catch (error) {
                        // Keep the current cards on a transient background refresh failure.
                    }
                },
                formatDate(value) {
                    if (!value) return '--';
                    return this.$admin.formatDate(String(value).slice(0, 10), 'DD/MM/yyyy') || value;
                },
                formatDateTime(value) {
                    if (!value) return '--';
                    const date = new Date(value);
                    if (Number.isNaN(date.getTime())) return value;
                    return date.toLocaleDateString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric' })
                        + ', ' + date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true });
                },
                openApplication(application, event) {
                    if (event?.target?.closest('a, button, input, select, textarea')) return;
                    if (this.isDragging || Date.now() - this.lastDragEndedAt < 350) return;
                    window.location.href = this.showUrlTemplate.replace('__APPLICATION_ID__', application.id);
                },
                finishDragging() {
                    this.isDragging = false;
                    this.lastDragEndedAt = Date.now();
                },
                isFollowUpOverdue(application) {
                    if (!application.next_follow_up_at) return false;
                    const due = new Date(application.next_follow_up_at);
                    return !Number.isNaN(due.getTime()) && due.getTime() < Date.now();
                },
                latestActivity(application) {
                    const activities = application.developer_activities || [];
                    if (!activities.length) return null;
                    return [...activities].sort((a, b) => b.id - a.id)[0];
                },
                isActivityOverdue(activity) {
                    if (!activity || ['completed', 'cancelled'].includes(activity.status)) return false;
                    const dueValue = activity.type === 'interview'
                        ? (activity.scheduled_end || activity.scheduled_start)
                        : activity.deadline;
                    if (!dueValue) return false;
                    const due = new Date(dueValue);
                    return !Number.isNaN(due.getTime()) && due.getTime() < Date.now();
                },
                activityStatusLabel(activity) {
                    if (activity.status === 'completed') return 'Completed';
                    if (activity.status === 'in_progress') return 'In Progress';
                    if (activity.status === 'cancelled') return 'Cancelled';
                    if (this.isActivityOverdue(activity)) return 'Overdue';
                    return 'Scheduled';
                },
                activityStatusClass(activity) {
                    if (activity.status === 'completed') return 'border-green-200 bg-green-100 text-green-900 dark:border-green-900 dark:bg-green-950/40 dark:text-green-200';
                    if (activity.status === 'in_progress') return 'border-blue-200 bg-blue-100 text-blue-900 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-200';
                    if (activity.status === 'cancelled') return 'border-gray-200 bg-gray-100 text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300';
                    if (this.isActivityOverdue(activity)) return 'border-red-200 bg-red-100 text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200';
                    return 'border-gray-200 bg-gray-100 text-gray-800 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200';
                },

                onBucketChange(bucket, event) {
                    if (event.moved) {
                        this.queueBucketRefresh();
                        return;
                    }
                    if (!event.added?.element) return;
                    const application = event.added.element;
                    const previousBucket = application.bucket;
                    if (previousBucket === bucket) return;
                    if (!this.canEdit) { window.location.reload(); return; }
                    this.buckets[bucket].splice(event.added.newIndex ?? (this.buckets[bucket].length - 1), 1);
                    this.buckets[previousBucket].push(application);
                    this.transitionError = '';
                    const preferredId = application.preferred_developer_id;
                    const selectedDeveloper = ['interview', 'assessment'].includes(bucket)
                        && preferredId != null
                        && this.developers.some(developer => String(developer.id) === String(preferredId))
                        ? String(preferredId) : '';
                    this.transitionForm = {
                        follow_up_mode: 'auto', activity_title: bucket === 'interview' ? 'Interview Round' : 'Assessment Round',
                        assigned_developer_id: selectedDeveloper, scheduled_start: '', scheduled_end: '', meeting_url: '', meeting_location: '',
                        assessment_url: '', deadline: '', instructions: '', next_follow_up_at: '', offer_salary: '', offer_currency: '',
                        offer_date: '', expected_joining_date: '', loss_reason: '', loss_notes: '',
                    };
                    this.refreshVersion++;
                    this.pendingTransition = { application, bucket, previousBucket };
                },
                cancelTransition() {
                    this.pendingTransition = null;
                    this.transitionError = '';
                    this.queueBucketRefresh();
                },
                openFollowUpCompletion(application) {
                    if (!this.canEdit || application.bucket !== 'follow_up' || !application.pending_follow_up_id) return;
                    this.refreshVersion++;
                    this.pendingFollowUpCompletion = application;
                    this.followUpCompletionForm = { notes: '', next_follow_up_at: '' };
                    this.followUpCompletionError = '';
                },
                cancelFollowUpCompletion() {
                    if (this.savingFollowUpCompletion) return;
                    this.pendingFollowUpCompletion = null;
                    this.queueBucketRefresh();
                },
                async saveFollowUpCompletion() {
                    if (!this.pendingFollowUpCompletion || this.savingFollowUpCompletion) return;
                    const application = this.pendingFollowUpCompletion;
                    this.savingFollowUpCompletion = true;
                    this.followUpCompletionError = '';
                    try {
                        const url = this.completeFollowUpUrlTemplate.replace('__APPLICATION_ID__', application.id).replace('__FOLLOW_UP_ID__', application.pending_follow_up_id);
                        const response = await this.$axios.post(url, this.followUpCompletionForm, {
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        });
                        Object.assign(application, response.data.application);
                        this.buckets.follow_up = [application, ...this.buckets.follow_up.filter(record => record.id !== application.id)];
                        this.pendingFollowUpCompletion = null;
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        await this.refreshBuckets(true);
                    } catch (error) {
                        const errors = error.response?.data?.errors;
                        this.followUpCompletionError = errors ? Object.values(errors).flat().join(' ') : (error.response?.data?.message || 'Could not complete this follow-up. Please try again.');
                    } finally {
                        this.savingFollowUpCompletion = false;
                    }
                },
                async saveTransition() {
                    if (!this.pendingTransition || this.savingTransition) return;
                    this.savingTransition = true;
                    this.transitionError = '';
                    try {
                        const url = this.transitionUrlTemplate.replace('__APPLICATION_ID__', this.pendingTransition.application.id);
                        const response = await this.$axios.post(url, { bucket: this.pendingTransition.bucket, ...this.transitionForm }, {
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        });
                        const application = this.pendingTransition.application;
                        Object.assign(application, response.data.application);
                        const targetBucket = this.pendingTransition.bucket;
                        // Remove the temporary drag copy, then put the saved card first.
                        for (const bucket of this.bucketOrder) {
                            this.buckets[bucket] = this.buckets[bucket].filter(record => record.id !== application.id);
                        }
                        this.buckets[targetBucket].unshift(application);
                        this.pendingTransition = null;
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message || 'Application moved successfully.' });
                        await this.refreshBuckets(true);
                    } catch (error) {
                        const errors = error.response?.data?.errors;
                        this.transitionError = errors ? Object.values(errors).flat().join(' ') : (error.response?.data?.message || 'Could not move this application. Check the required fields.');
                    } finally {
                        this.savingTransition = false;
                    }
                },
            },
        });
    </script>
@endPushOnce

</x-admin::layouts>
