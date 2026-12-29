{!! view_render_event('admin.leads.view.followup.before', ['lead' => $lead]) !!}

@php
    $currentFollowupDate = $lead->next_followup_date
        ? \Carbon\Carbon::parse($lead->next_followup_date)->format('Y-m-d H:i:s')
        : null;

    $followupScheduleService = app(\Webkul\Lead\Services\FollowupScheduleService::class);
    $usStateTimezoneService = app(\Webkul\Lead\Services\UsStateTimezoneService::class);
    $prospectTimezone = $usStateTimezoneService->timezoneFromPerson($lead->person);
    $nextFollowupDual = $usStateTimezoneService->formatDual($lead->next_followup_date, $prospectTimezone);
    $lastFollowupDual = $usStateTimezoneService->formatDual($lead->last_followup_date, $prospectTimezone);
    $autoNextPreview = $followupScheduleService->calculateNext($lead);
    $autoNextDual = $usStateTimezoneService->formatDual($autoNextPreview, $prospectTimezone);
    $autoPhaseLabel = $followupScheduleService->describeNextPhase($lead);
    $archiveLimits = $followupScheduleService->effectiveArchiveLimits($lead);
    $inheritedArchiveAttempts = $followupScheduleService->archiveAfterAttempts();
    $inheritedArchiveDays = $followupScheduleService->archiveAfterDays();
@endphp

<div class="flex w-full flex-col gap-4 border-b border-gray-200 p-4 dark:border-gray-800">
    <x-admin::accordion class="select-none !border-none">
        <x-slot:header class="!p-0">
            <div class="flex w-full items-center justify-between gap-4 font-semibold dark:text-white">
                <div class="flex items-center gap-2">
                    <h4>@lang('admin::app.leads.view.followup.title')</h4>
                    @if ($lead->followup_count > 0)
                        <span class="rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800 dark:bg-blue-900 dark:text-blue-200">
                            {{ $lead->followup_count }} {{ $lead->followup_count === 1 ? 'attempt' : 'attempts' }}
                        </span>
                    @endif
                    @if ($lead->isFollowupDue())
                        <span class="rounded-full bg-red-100 px-2 py-1 text-xs font-semibold text-red-800 dark:bg-red-900 dark:text-red-200">
                            @lang('admin::app.leads.view.followup.overdue')
                        </span>
                    @elseif ($lead->isFollowupToday())
                        <span class="rounded-full bg-yellow-100 px-2 py-1 text-xs font-semibold text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200">
                            @lang('admin::app.leads.view.followup.due-today')
                        </span>
                    @endif
                </div>
            </div>
        </x-slot>

        <x-slot:content class="mt-4 !px-0 !pb-0">
            <div class="flex flex-col gap-4">
                <div class="rounded-lg border border-dashed border-gray-200 bg-gray-50 p-3 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-300">
                    <p class="font-medium text-gray-800 dark:text-gray-100">
                        @lang('admin::app.leads.view.followup.auto-title')
                    </p>
                    <p class="mt-1">
                        @lang('admin::app.leads.view.followup.auto-description')
                    </p>
                    <p class="mt-1 text-gray-700 dark:text-gray-200">
                        {{ $followupScheduleService->scheduleSummary() }}
                    </p>
                    @if ($autoNextPreview)
                        <p class="mt-2">
                            <span class="font-medium">{{ $autoPhaseLabel }}</span>
                            —
                            @lang('admin::app.leads.view.followup.auto-next'):
                            {{ $autoNextDual['local'] }}
                            @if ($autoNextDual['us'])
                                <span class="mt-0.5 block text-gray-500 dark:text-gray-400">{{ $autoNextDual['us'] }}</span>
                            @endif
                        </p>
                    @else
                        <p class="mt-2 font-medium text-red-600 dark:text-red-400">
                            {{ $autoPhaseLabel }}
                        </p>
                    @endif
                </div>

                <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-800">
                    <div class="mb-3 flex items-start justify-between gap-3">
                        <div>
                            <h5 class="font-semibold text-gray-800 dark:text-white">@lang('admin::app.leads.view.followup.archive-settings-title')</h5>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">@lang('admin::app.leads.view.followup.archive-settings-description')</p>
                        </div>
                        <span class="rounded-full px-2 py-1 text-xs font-medium {{ $archiveLimits['custom'] ? 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">
                            {{ $archiveLimits['custom'] ? __('admin::app.leads.view.followup.custom-limits') : __('admin::app.leads.view.followup.default-limits') }}
                        </span>
                    </div>

                    <div class="mb-4 grid grid-cols-2 gap-3 text-sm">
                        <p>@lang('admin::app.leads.view.followup.archive-attempts-inherited'): <strong>{{ $inheritedArchiveAttempts }}</strong><br>@lang('admin::app.leads.view.followup.archive-attempts-effective'): <strong>{{ $archiveLimits['attempts'] }}</strong></p>
                        <p>@lang('admin::app.leads.view.followup.archive-days-inherited'): <strong>{{ $inheritedArchiveDays }}</strong><br>@lang('admin::app.leads.view.followup.archive-days-effective'): <strong>{{ $archiveLimits['days'] }}</strong></p>
                    </div>

                    @if (! $readOnlyForCurrentUser && bouncer()->hasPermission(lead_permission('edit')))
                        <form method="POST" action="{{ lead_route('followup.archive_settings', $lead->id) }}" class="flex flex-col gap-3 border-t border-gray-200 pt-4 dark:border-gray-800">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="enable_custom_archive_settings" value="0">
                            <label class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                                <input type="checkbox" name="enable_custom_archive_settings" value="1" @checked($archiveLimits['custom'])>
                                @lang('admin::app.leads.view.followup.enable-custom-archive-settings')
                            </label>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label class="text-sm text-gray-700 dark:text-gray-300">
                                    @lang('admin::app.leads.view.followup.archive-after-attempts')
                                    <input class="mt-1 w-full rounded border-gray-300 dark:border-gray-700 dark:bg-gray-900" type="number" min="1" max="1000" name="archive_after_attempts_override" value="{{ $lead->archive_after_attempts_override }}" placeholder="{{ $inheritedArchiveAttempts }}">
                                </label>
                                <label class="text-sm text-gray-700 dark:text-gray-300">
                                    @lang('admin::app.leads.view.followup.archive-after-days')
                                    <input class="mt-1 w-full rounded border-gray-300 dark:border-gray-700 dark:bg-gray-900" type="number" min="1" max="3650" name="archive_after_days_override" value="{{ $lead->archive_after_days_override }}" placeholder="{{ $inheritedArchiveDays }}">
                                </label>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button class="primary-button" type="submit">@lang('admin::app.leads.view.followup.save-archive-settings')</button>
                                <button class="secondary-button" type="submit" name="reset_to_defaults" value="1" formnovalidate>@lang('admin::app.leads.view.followup.reset-archive-settings')</button>
                            </div>
                        </form>
                    @endif
                </div>

                <!-- Follow-up Stats -->
                <div class="grid grid-cols-3 gap-4">
                    <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-800">
                        <p class="text-sm text-gray-600 dark:text-gray-400">@lang('admin::app.leads.view.followup.total-attempts')</p>
                        <p class="text-2xl font-bold dark:text-white">{{ $lead->followup_count }}</p>
                    </div>
                    
                    <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-800">
                        <p class="text-sm text-gray-600 dark:text-gray-400">@lang('admin::app.leads.view.followup.next')</p>
                        <p class="text-lg font-semibold dark:text-white">
                            @if ($lead->next_followup_date)
                                <span class="block">{{ $nextFollowupDual['local'] }}</span>
                                @if ($nextFollowupDual['us'])
                                    <span class="mt-1 block text-sm font-medium text-gray-500 dark:text-gray-400">{{ $nextFollowupDual['us'] }}</span>
                                @endif
                            @else
                                <span class="text-gray-400">@lang('admin::app.leads.view.followup.not-set')</span>
                            @endif
                        </p>
                    </div>
                    
                    <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-800">
                        <p class="text-sm text-gray-600 dark:text-gray-400">@lang('admin::app.leads.view.followup.last')</p>
                        <p class="text-lg font-semibold dark:text-white">
                            @if ($lead->last_followup_date)
                                {{ \Carbon\Carbon::parse($lead->last_followup_date)->diffForHumans() }}
                            @else
                                <span class="text-gray-400">@lang('admin::app.leads.view.followup.never')</span>
                            @endif
                        </p>
                    </div>
                </div>

                <!-- Follow-up Notes -->
                @if ($lead->followup_notes)
                    <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-800">
                        <p class="mb-2 text-sm font-semibold text-gray-600 dark:text-gray-400">@lang('admin::app.leads.view.followup.notes')</p>
                        <p class="text-gray-800 dark:text-gray-200">{{ $lead->followup_notes }}</p>
                    </div>
                @endif

                <!-- Mark Follow-up Complete Button -->
                @if ($lead->next_followup_date && bouncer()->hasPermission(lead_permission('edit')))
                    <form
                        id="followup-complete-form-{{ $lead->id }}"
                        method="POST"
                        action="{{ lead_route('followup.complete', $lead->id) }}"
                        onsubmit="const submitButton = document.querySelector('[data-followup-submit=&quot;{{ $lead->id }}&quot;]'); const triggerButton = document.querySelector('[data-followup-trigger=&quot;{{ $lead->id }}&quot;]'); if (submitButton) { submitButton.disabled = true; submitButton.textContent = 'Completing...'; } if (triggerButton) { triggerButton.classList.add('hidden'); }"
                    >
                        @csrf

                        <input
                            type="hidden"
                            name="current_followup_date"
                            value="{{ $currentFollowupDate }}"
                        />

                        <input
                            type="hidden"
                            name="schedule_next_followup"
                            value="0"
                            data-followup-schedule-input
                        />

                        <input
                            type="hidden"
                            name="close_followup"
                            value="0"
                            data-followup-close-input
                        />

                        <button
                            type="button"
                            class="secondary-button disabled:cursor-not-allowed disabled:opacity-60"
                            data-followup-trigger="{{ $lead->id }}"
                            onclick="const modal = document.getElementById('followup-complete-modal-{{ $lead->id }}'); if (! modal.open && modal.showModal) { modal.showModal(); } else { modal.setAttribute('open', 'open'); } document.body.classList.add('overflow-hidden');"
                        >
                            <span class="icon-tick text-lg"></span>
                            <span data-followup-label>@lang('admin::app.leads.view.followup.mark-complete')</span>
                        </button>
                    </form>
                @endif
            </div>
        </x-slot>
    </x-admin::accordion>
</div>

@if ($lead->next_followup_date && bouncer()->hasPermission(lead_permission('edit')))
    <dialog
        id="followup-complete-modal-{{ $lead->id }}"
        class="m-0 h-screen max-h-none w-screen max-w-none bg-transparent p-0 backdrop:bg-black/50"
        style="z-index: 2147483647;"
        aria-modal="true"
        role="alertdialog"
        onclose="document.body.classList.remove('overflow-hidden')"
    >
        <form
            method="dialog"
            class="absolute inset-0"
            onclick="document.getElementById('followup-complete-modal-{{ $lead->id }}').close();"
        ></form>

        <div
            class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 rounded-lg bg-white shadow-xl dark:bg-gray-900"
            style="z-index: 1; width: min(92vw, 560px);"
        >
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4 dark:border-gray-800">
                <p class="text-base font-semibold text-gray-800 dark:text-white">
                    Complete Follow-up
                </p>

                <button
                    type="button"
                    class="icon-cross-large rounded-md p-1.5 text-xl hover:bg-gray-100 dark:hover:bg-gray-800"
                    onclick="document.getElementById('followup-complete-modal-{{ $lead->id }}').close();"
                ></button>
            </div>

            <div class="flex flex-col gap-4 px-5 py-4">
                <p class="text-sm font-medium text-gray-800 dark:text-white">
                    @lang('admin::app.leads.view.followup.schedule-question')
                </p>

                <p class="text-xs text-gray-500 dark:text-gray-400">
                    @lang('admin::app.leads.view.followup.schedule-help')
                    @if ($autoNextPreview)
                        —
                        <span class="font-medium text-gray-700 dark:text-gray-200">
                            {{ $autoNextPreview->format('M d, Y h:i A') }}
                        </span>
                    @endif
                </p>

                <div class="grid grid-cols-3 gap-3 max-sm:grid-cols-1">
                    <div class="rounded border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs text-gray-500 dark:text-gray-400">Total Attempts</p>
                        <p class="text-lg font-semibold text-gray-800 dark:text-white">{{ $lead->followup_count }}</p>
                    </div>

                    <div class="rounded border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs text-gray-500 dark:text-gray-400">Current Follow-up</p>
                        <p class="text-sm font-semibold text-gray-800 dark:text-white">
                            {{ \Carbon\Carbon::parse($lead->next_followup_date)->format('M d, Y h:i A') }}
                        </p>
                    </div>

                    <div class="rounded border border-gray-200 p-3 dark:border-gray-800">
                        <p class="text-xs text-gray-500 dark:text-gray-400">Last Follow-up</p>
                        <p class="text-sm font-semibold text-gray-800 dark:text-white">
                            @if ($lead->last_followup_date)
                                {{ \Carbon\Carbon::parse($lead->last_followup_date)->diffForHumans() }}
                            @else
                                Never
                            @endif
                        </p>
                    </div>
                </div>

                @if ($lead->followup_notes)
                    <div class="rounded border border-gray-200 p-3 dark:border-gray-800">
                        <p class="mb-1 text-xs font-semibold text-gray-500 dark:text-gray-400">Notes</p>
                        <p class="text-sm text-gray-800 dark:text-gray-200">{{ $lead->followup_notes }}</p>
                    </div>
                @endif

                <div
                    id="next-followup-field-{{ $lead->id }}"
                    class="hidden flex-col gap-2"
                >
                    <label
                        class="text-sm font-medium text-gray-800 dark:text-white"
                        for="next-followup-date-{{ $lead->id }}-wall"
                    >
                        Next follow-up date/time
                    </label>

                    <v-schedule-zone prospect-zone="{{ $prospectTimezone }}">
                        <v-zoned-datetime
                            id="next-followup-date-{{ $lead->id }}"
                            form="followup-complete-form-{{ $lead->id }}"
                            name="next_followup_date"
                            label="Next follow-up date and time"
                        ></v-zoned-datetime>
                    </v-schedule-zone>
                </div>
            </div>

            <div class="flex flex-nowrap justify-end gap-1.5 border-t border-gray-200 px-5 py-4 dark:border-gray-800 max-sm:flex-wrap max-sm:justify-start">
                <button
                    type="button"
                    class="secondary-button !px-2.5 !py-1.5 !text-xs"
                    onclick="document.getElementById('followup-complete-modal-{{ $lead->id }}').close();"
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    form="followup-complete-form-{{ $lead->id }}"
                    class="secondary-button !px-2.5 !py-1.5 !text-xs"
                    data-followup-submit="{{ $lead->id }}"
                    onclick="const form = document.getElementById('followup-complete-form-{{ $lead->id }}'); const field = document.getElementById('next-followup-field-{{ $lead->id }}'); const input = document.getElementById('next-followup-date-{{ $lead->id }}'); form.querySelector('[data-followup-schedule-input]').value = '0'; form.querySelector('[data-followup-close-input]').value = '1'; document.getElementById(input.id + '-wall').required = false; document.getElementById(input.id + '-wall').setCustomValidity(''); input.value = ''; input.dispatchEvent(new Event('change', { bubbles: true })); field.classList.add('hidden'); field.classList.remove('flex');"
                >
                    @lang('admin::app.leads.view.followup.close-followup')
                </button>

                <button
                    type="submit"
                    form="followup-complete-form-{{ $lead->id }}"
                    class="secondary-button !px-2.5 !py-1.5 !text-xs"
                    data-followup-submit="{{ $lead->id }}"
                    onclick="const form = document.getElementById('followup-complete-form-{{ $lead->id }}'); const field = document.getElementById('next-followup-field-{{ $lead->id }}'); const input = document.getElementById('next-followup-date-{{ $lead->id }}'); form.querySelector('[data-followup-schedule-input]').value = '0'; form.querySelector('[data-followup-close-input]').value = '0'; document.getElementById(input.id + '-wall').required = false; document.getElementById(input.id + '-wall').setCustomValidity(''); input.value = ''; input.dispatchEvent(new Event('change', { bubbles: true })); field.classList.add('hidden'); field.classList.remove('flex');"
                >
                    @lang('admin::app.leads.view.followup.use-auto')
                </button>

                <button
                    type="button"
                    class="primary-button !px-2.5 !py-1.5 !text-xs"
                    onclick="const form = document.getElementById('followup-complete-form-{{ $lead->id }}'); const field = document.getElementById('next-followup-field-{{ $lead->id }}'); const input = document.getElementById('next-followup-date-{{ $lead->id }}'); form.querySelector('[data-followup-close-input]').value = '0'; if (field.classList.contains('hidden')) { field.classList.remove('hidden'); field.classList.add('flex'); document.getElementById(input.id + '-wall').required = true; document.getElementById(input.id + '-wall').focus(); return; } if (! document.getElementById(input.id + '-wall').reportValidity() || ! window.crmScheduling.isCanonicalSchedule(input.value)) return; form.querySelector('[data-followup-schedule-input]').value = '1'; form.requestSubmit();"
                >
                    @lang('admin::app.leads.view.followup.use-manual')
                </button>
            </div>
        </div>
    </dialog>
@endif

{!! view_render_event('admin.leads.view.followup.after', ['lead' => $lead]) !!}
