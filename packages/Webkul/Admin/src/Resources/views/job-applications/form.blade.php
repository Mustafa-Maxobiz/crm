<x-admin::layouts>
    <x-slot:title>{{ $application ? 'Edit Job Application' : 'Create Job Application' }}</x-slot>

    <x-admin::form
        :action="$application ? route('admin.job_applications.update', $application->id) : route('admin.job_applications.store')"
        method="{{ $application ? 'PUT' : 'POST' }}"
    >
        <div class="flex flex-col gap-4">
            <div class="flex items-center justify-between rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
                <div class="flex flex-col gap-2">
                    <x-admin::breadcrumbs name="dashboard" />
                    <div class="text-xl font-bold dark:text-white">{{ $application ? 'Edit Job Application' : 'Create Job Application' }}</div>
                </div>
                <div class="flex items-center gap-x-2.5">
                    <a href="{{ $application ? route('admin.job_applications.show', $application->id) : route('admin.job_applications.index') }}" class="secondary-button">Cancel</a>
                    <button type="submit" class="primary-button">{{ $application ? 'Save Changes' : 'Create Application' }}</button>
                </div>
            </div>

            <div class="box-shadow flex flex-col gap-4 rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                <div class="flex w-full gap-2 overflow-x-auto border-b border-gray-200 dark:border-gray-800">
                    <a href="#application-details" class="inline-block border-b-2 border-brandColor px-3 py-2.5 text-sm font-medium text-brandColor">Application Details</a>
                    <a href="#job-description" class="inline-block border-b-2 border-transparent px-3 py-2.5 text-sm font-medium text-gray-600 hover:border-gray-400 hover:text-gray-800 dark:text-gray-300">Job Description</a>
                    <a href="#recruiter-assignment" class="inline-block border-b-2 border-transparent px-3 py-2.5 text-sm font-medium text-gray-600 hover:border-gray-400 hover:text-gray-800 dark:text-gray-300">Recruiter & Assignment</a>
                </div>

                <div class="flex flex-col gap-6 px-4 py-3">
                    <section id="application-details" class="flex flex-col gap-4">
                        <div class="flex flex-col gap-1"><p class="text-base font-semibold dark:text-white">Application Details</p><p class="text-sm text-gray-600 dark:text-gray-300">Enter the company and position this application relates to.</p></div>
                        <div class="grid grid-cols-2 gap-x-6 max-md:grid-cols-1">
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label class="required">Company Name</x-admin::form.control-group.label>
                                <x-admin::form.control-group.control type="text" name="company_name" rules="required|max:255" :value="old('company_name', $application?->company_name)" placeholder="Company name" />
                                <x-admin::form.control-group.error control-name="company_name" />
                            </x-admin::form.control-group>
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label class="required">Position / Job Title</x-admin::form.control-group.label>
                                <x-admin::form.control-group.control type="text" name="position" rules="required|max:255" :value="old('position', $application?->position)" placeholder="e.g. Senior Backend Engineer" />
                                <x-admin::form.control-group.error control-name="position" />
                            </x-admin::form.control-group>
                            <div class="col-span-2 max-md:col-span-1">
                                @unless($application)
                                    <v-field name="external_job_id" rules="required|max:80" :value="@js(old('external_job_id', ''))" v-slot="{ value, handleChange }">
                                @endunless
                                    <div class="grid grid-cols-2 gap-x-6 max-md:grid-cols-1" data-job-identifier-layout>
                                        <div class="min-w-0 flex flex-col">
                                        <x-admin::form.control-group>
                                            <x-admin::form.control-group.label :class="$application ? '' : 'required'">Job Source</x-admin::form.control-group.label>
                                            @php
                                                $selectedJobSourceId = old('job_source_id', $application?->job_source_id);
                                            @endphp
                                            <v-field name="job_source_id" :rules="@js($application ? '' : 'required')" :value="@js($selectedJobSourceId ? (int) $selectedJobSourceId : null)" v-slot="{ value, handleChange }">
                                                <v-job-source-select
                                                    :initial-options='@json($jobSources ?? [])'
                                                    :model-value="value"
                                                    store-url="{{ route('admin.job_applications.job_sources.store') }}"
                                                    @update:model-value="handleChange($event)"
                                                ></v-job-source-select>
                                                <input type="hidden" name="job_source_id" :value="value ?? ''" />
                                            </v-field>
                                            <x-admin::form.control-group.error control-name="job_source_id" />
                                        </x-admin::form.control-group>
                                        <x-admin::form.control-group>
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <x-admin::form.control-group.label for="job-developer-profile" :class="$application ? '' : 'required'">Developer Profile</x-admin::form.control-group.label>
                                                @unless($application)
                                                    <a href="{{ route('admin.job_applications.index') }}#default-developer" class="text-xs font-medium text-brandColor hover:underline">Manage default</a>
                                                @endunless
                                            </div>
                                            @php
                                                $savedProfile = $application?->developer_profile;
                                                $preserveSaved = $application && filled($savedProfile) && ! ($preferredDeveloperId ?? null);
                                                $selectedProfile = old('developer_profile_user_id', $application
                                                    ? ($preferredDeveloperId ?? ($preserveSaved ? 0 : null))
                                                    : ($defaultDeveloperId ?? null));
                                                $developerNameCounts = $developers->countBy('name');
                                            @endphp
                                            <x-admin::form.control-group.control type="select" id="job-developer-profile" name="developer_profile_user_id" :rules="$application ? '' : 'required'" :value="$selectedProfile === null ? '' : (string) $selectedProfile">
                                                <option value="">Select Developer</option>
                                                @foreach($developers as $developer)
                                                    <option value="{{ $developer->id }}" @selected((string) $developer->id === (string) $selectedProfile)>{{ $developer->name }}@if($developerNameCounts[$developer->name] > 1) (#{{ $developer->id }})@endif</option>
                                                @endforeach
                                                @if($preserveSaved)
                                                    <option value="0" @selected((string) $selectedProfile === '0')>{{ $savedProfile }} (saved profile)</option>
                                                @endif
                                            </x-admin::form.control-group.control>
                                            <x-admin::form.control-group.error control-name="developer_profile_user_id" />
                                            <x-admin::form.control-group.error control-name="developer_profile" />
                                        </x-admin::form.control-group>
                                            <x-admin::form.control-group>
                                                @if($application)
                                                    <x-admin::form.control-group.label>Job ID</x-admin::form.control-group.label>
                                                    <div class="rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white break-all">{{ $application->external_job_id }}</div>
                                                @else
                                                    <x-admin::form.control-group.label class="required" for="external-job-id">Job ID</x-admin::form.control-group.label>
                                                    <input id="external-job-id" name="external_job_id" type="text" maxlength="80" autocomplete="off" :value="value" @input="handleChange($event.target.value)" placeholder="e.g. 10245" class="w-full rounded-md border border-gray-200 px-3 py-2 text-sm uppercase dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                                                    <x-admin::form.control-group.error control-name="external_job_id" />
                                                @endif
                                            </x-admin::form.control-group>
                                        </div>
                                        <div class="min-w-0 mb-4" data-job-identifier-preview>
                                            @if($application)
                                                <div class="h-full flex flex-col justify-center rounded-md border border-gray-200 bg-gray-50 px-4 py-4 dark:border-gray-700 dark:bg-gray-800">
                                                    <p class="text-xs font-medium text-gray-700 dark:text-gray-200">Job ID (permanent)</p>
                                                    <p class="mt-1 break-all font-mono text-base font-semibold text-gray-900 dark:text-white">{{ $application->job_id }}</p>
                                                </div>
                                            @else
                                                <v-job-id-preview :raw-id="value" :initial-source="@js(collect($jobSources)->firstWhere('id', (int) $selectedJobSourceId)['prefix'] ?? '')" :initial-developer="@js($selectedProfile)" :developer-prefixes="@js($developers->mapWithKeys(fn ($developer) => [(string) $developer->id => app(\Webkul\Lead\Services\JobIdentifierService::class)->previewDeveloperPrefix($developer)]))"></v-job-id-preview>
                                            @endif
                                        </div>
                                    </div>
                                @unless($application)
                                    </v-field>
                                @endunless
                            </div>
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label>Country</x-admin::form.control-group.label>
                                @php
                                    $selectedCountry = old('country', $application?->country) ?? '';
                                    $countries = core()->countries()->pluck('name')->unique()->sort()->values();
                                    if (filled($selectedCountry) && ! $countries->contains($selectedCountry)) {
                                        $countries = $countries->push($selectedCountry)->sort()->values();
                                    }
                                @endphp
                                <v-field name="country" :value="@js($selectedCountry)" v-slot="{ value, handleChange }">
                                    <v-job-country-select :countries="@js($countries)" :model-value="value" @update:model-value="handleChange($event)"></v-job-country-select>
                                    <input type="hidden" name="country" :value="value ?? ''" />
                                </v-field>
                                <x-admin::form.control-group.error control-name="country" />
                            </x-admin::form.control-group>
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label class="required">Application Date</x-admin::form.control-group.label>
                                <x-admin::form.control-group.control type="date" name="application_date" rules="required" :value="old('application_date', $application?->application_date?->format('Y-m-d') ?? now()->toDateString())" />
                                <x-admin::form.control-group.error control-name="application_date" />
                            </x-admin::form.control-group>
                            @php
                                $formatBudgetInput = static function ($value): string {
                                    if ($value === null || $value === '') {
                                        return '';
                                    }

                                    $string = (string) $value;

                                    return str_contains($string, '.') ? rtrim(rtrim($string, '0'), '.') : $string;
                                };
                            @endphp
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label>Budget Range</x-admin::form.control-group.label>
                                <div class="flex items-center gap-2">
                                    <div class="min-w-0 flex-1">
                                        <x-admin::form.control-group.control
                                            type="number"
                                            name="budget_min"
                                            min="0"
                                            step="0.01"
                                            :value="old('budget_min', $formatBudgetInput($application?->budget_min))"
                                            placeholder="Min"
                                            aria-label="Minimum budget"
                                        />
                                    </div>
                                    <span class="shrink-0 text-sm text-gray-500 dark:text-gray-400">–</span>
                                    <div class="min-w-0 flex-1">
                                        <x-admin::form.control-group.control
                                            type="number"
                                            name="budget_max"
                                            min="0"
                                            step="0.01"
                                            :value="old('budget_max', $formatBudgetInput($application?->budget_max))"
                                            placeholder="Max"
                                            aria-label="Maximum budget"
                                        />
                                    </div>
                                    <div class="w-20 shrink-0">
                                        <x-admin::form.control-group.control
                                            type="text"
                                            name="budget_currency"
                                            maxlength="3"
                                            :value="old('budget_currency', $application?->budget_currency)"
                                            placeholder="USD"
                                            aria-label="Budget currency"
                                            class="uppercase"
                                        />
                                    </div>
                                </div>
                                <x-admin::form.control-group.error control-name="budget_min" />
                                <x-admin::form.control-group.error control-name="budget_max" />
                                <x-admin::form.control-group.error control-name="budget_currency" />
                            </x-admin::form.control-group>
                        </div>
                    </section>

                    <section id="job-description" class="flex flex-col gap-4 border-t border-gray-200 pt-5 dark:border-gray-800">
                        <div class="flex flex-col gap-1"><p class="text-base font-semibold dark:text-white">Job Description & Links</p><p class="text-sm text-gray-600 dark:text-gray-300">Required: provide a job description link or paste the job description below. You can also provide both.</p></div>
                        <div class="grid grid-cols-2 gap-x-6 max-md:grid-cols-1">
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label>Job Description URL</x-admin::form.control-group.label>
                                <x-admin::form.control-group.control type="text" name="job_description_url" rules="job_description_required:@job_description" :value="old('job_description_url', $application?->job_description_url)" placeholder="https://..." />
                                <x-admin::form.control-group.error control-name="job_description_url" />
                            </x-admin::form.control-group>
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label>Company Application URL</x-admin::form.control-group.label>
                                <x-admin::form.control-group.control type="text" name="application_url" :value="old('application_url', $application?->application_url)" placeholder="https://..." />
                                <x-admin::form.control-group.error control-name="application_url" />
                            </x-admin::form.control-group>
                            <div class="col-span-2 max-md:col-span-1">
                                <x-admin::form.control-group>
                                    <x-admin::form.control-group.label>Job Description</x-admin::form.control-group.label>
                                    <x-admin::form.control-group.control type="textarea" name="job_description" rules="job_description_required:@job_description_url" :value="old('job_description', $application?->job_description)" rows="6" placeholder="Paste the job description here..." />
                                    <x-admin::form.control-group.error control-name="job_description" />
                                </x-admin::form.control-group>
                            </div>
                        </div>
                    </section>

                    <section id="recruiter-assignment" class="flex flex-col gap-4 border-t border-gray-200 pt-5 dark:border-gray-800">
                        <div class="flex flex-col gap-1"><p class="text-base font-semibold dark:text-white">Recruiter & Assignment</p><p class="text-sm text-gray-600 dark:text-gray-300">Record the recruiter contact and assign an LGE Jobs owner.</p></div>
                        <div class="grid grid-cols-2 gap-x-6 max-md:grid-cols-1">
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label>Recruiter Name</x-admin::form.control-group.label>
                                <x-admin::form.control-group.control type="text" name="recruiter_name" :value="old('recruiter_name', $application?->recruiter_name)" />
                                <x-admin::form.control-group.error control-name="recruiter_name" />
                            </x-admin::form.control-group>
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label>Recruiter Email</x-admin::form.control-group.label>
                                <x-admin::form.control-group.control type="text" name="recruiter_email" :value="old('recruiter_email', $application?->recruiter_email)" />
                                <x-admin::form.control-group.error control-name="recruiter_email" />
                            </x-admin::form.control-group>
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label>Recruiter Phone</x-admin::form.control-group.label>
                                <x-admin::form.control-group.control type="text" name="recruiter_phone" :value="old('recruiter_phone', $application?->recruiter_phone)" />
                                <x-admin::form.control-group.error control-name="recruiter_phone" />
                            </x-admin::form.control-group>
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label>Assigned LGE Jobs User</x-admin::form.control-group.label>
                                @php
                                    $currentUserId = auth()->guard('user')->id();
                                    $defaultAssignedUserId = $application
                                        ? $application->assigned_user_id
                                        : ($users->contains('id', $currentUserId) ? $currentUserId : null);
                                    $selectedAssignedUserId = old('assigned_user_id', $defaultAssignedUserId);
                                @endphp
                                <x-admin::form.control-group.control type="select" name="assigned_user_id" :value="$selectedAssignedUserId">
                                    <option value="">Select LGE Jobs user</option>
                                    @foreach($users as $user)
                                        <option value="{{ $user->id }}" @selected((string) $selectedAssignedUserId === (string) $user->id)>{{ $user->name }}</option>
                                    @endforeach
                                </x-admin::form.control-group.control>
                                <x-admin::form.control-group.error control-name="assigned_user_id" />
                            </x-admin::form.control-group>
                            <div class="col-span-2 max-md:col-span-1">
                                <x-admin::form.control-group>
                                    <x-admin::form.control-group.label>Internal Remarks</x-admin::form.control-group.label>
                                    <x-admin::form.control-group.control type="textarea" name="remarks" :value="old('remarks', $application?->remarks)" rows="3" />
                                    <x-admin::form.control-group.error control-name="remarks" />
                                </x-admin::form.control-group>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <div class="flex items-center justify-end gap-x-2.5">
                <a href="{{ $application ? route('admin.job_applications.show', $application->id) : route('admin.job_applications.index') }}" class="secondary-button">Cancel</a>
                <button type="submit" class="primary-button">{{ $application ? 'Save Changes' : 'Create Application' }}</button>
            </div>
        </div>
    </x-admin::form>

@pushOnce('scripts')
<script type="text/x-template" id="v-job-country-select-template">
    <div class="relative" ref="root" @focusout="onFocusOut" @keydown.esc.stop.prevent="close(true)">
        <button ref="trigger" type="button" class="flex h-10 w-full items-center justify-between gap-2 rounded border border-gray-200 px-2.5 text-left text-sm text-gray-800 hover:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300" :aria-expanded="open" aria-controls="job-country-options" aria-label="Country" @click="open ? close() : show()">
            <span class="truncate" :class="{ 'text-gray-500': !modelValue }">@{{ modelValue || 'Select Country' }}</span>
            <span class="icon-down-arrow shrink-0 text-xl" aria-hidden="true"></span>
        </button>
        <div v-if="open" class="absolute left-0 right-0 top-full z-50 mt-1 rounded-md border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900">
            <div class="border-b border-gray-200 p-2 dark:border-gray-700">
                <input ref="search" v-model="query" type="search" autocomplete="off" placeholder="Search countries..." aria-label="Search countries" class="h-9 w-full rounded border border-gray-200 px-2.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300" @keydown.enter.prevent="chooseFirst" @keydown.down.prevent="focusFirst" />
            </div>
            <div id="job-country-options" ref="options" class="max-h-60 overflow-y-auto overscroll-contain p-1" style="max-height: 240px; overflow-y: auto;" role="group" aria-label="Country options" @keydown.down.prevent="moveFocus(1, $event)" @keydown.up.prevent="moveFocus(-1, $event)">
                <button v-if="!query && modelValue" type="button" class="block w-full rounded px-3 py-2 text-left text-sm text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800" @click="select('')">Clear selection</button>
                <button v-for="country in filteredCountries" :key="country" type="button" class="block w-full rounded px-3 py-2 text-left text-sm text-gray-800 hover:bg-gray-100 focus:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800 dark:focus:bg-gray-800" :class="{ 'font-semibold bg-gray-100 dark:bg-gray-800': country === modelValue }" :aria-pressed="country === modelValue" @click="select(country)">@{{ country }}</button>
                <p v-if="!filteredCountries.length" class="px-3 py-3 text-sm text-gray-500">No countries found.</p>
            </div>
        </div>
    </div>
</script>
<script type="text/x-template" id="v-job-id-preview-template">
    <div class="h-full flex flex-col justify-center rounded-md border border-blue-200 bg-blue-50 px-4 py-4 dark:border-blue-800 dark:bg-gray-800">
        <p class="text-xs font-medium text-gray-700 dark:text-gray-200">Permanent Job ID preview</p>
        <p class="mt-1 break-all font-mono text-base font-semibold text-blue-800 dark:text-blue-200" aria-live="polite">@{{ completeId }}</p>
        <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">Enter the original job reference. The source and developer prefixes are added automatically.</p>
    </div>
</script>
<script type="text/x-template" id="v-job-source-select-template">
    <div class="relative" ref="root" @focusout="onFocusOut" @keydown.esc.stop.prevent="close(true)">
        <button ref="trigger" type="button" class="flex h-10 w-full items-center justify-between gap-2 rounded border border-gray-200 px-2.5 text-left text-sm text-gray-800 hover:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300" :aria-expanded="open" aria-controls="job-source-options" aria-label="Job Source" @click="open ? close() : show()">
            <span class="truncate" :class="{ 'text-gray-500': !selectedLabel }">@{{ selectedLabel || 'Select Job Source' }}</span>
            <span class="icon-down-arrow shrink-0 text-xl" aria-hidden="true"></span>
        </button>
        <div v-if="open" class="absolute left-0 right-0 top-full z-50 mt-1 rounded-md border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900">
            <div class="border-b border-gray-200 p-2 dark:border-gray-700">
                <input ref="search" v-model="query" type="search" autocomplete="off" placeholder="Search job sources..." aria-label="Search job sources" class="h-9 w-full rounded border border-gray-200 px-2.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300" @keydown.enter.prevent="chooseFirst" />
            </div>
            <div id="job-source-options" class="max-h-60 overflow-y-auto overscroll-contain p-1" style="max-height: 240px; overflow-y: auto;" role="group" aria-label="Job source options">
                <button v-if="!query && modelValue" type="button" class="block w-full rounded px-3 py-2 text-left text-sm text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800" @click="select(null)">Clear selection</button>
                <button v-for="option in filteredOptions" :key="option.id" type="button" class="block w-full rounded px-3 py-2 text-left text-sm text-gray-800 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800" :class="{ 'font-semibold bg-gray-100 dark:bg-gray-800': Number(option.id) === Number(modelValue) }" @click="select(option.id)">@{{ option.name }} (@{{ option.prefix }})</button>
                <p v-if="!filteredOptions.length" class="px-3 py-2 text-sm text-gray-500">No job sources found.</p>
                <button type="button" class="mt-1 block w-full rounded border-t border-gray-100 px-3 py-2 text-left text-sm font-medium text-brandColor hover:bg-gray-100 dark:border-gray-800 dark:hover:bg-gray-800" @click="startOther">Other (register new source)</button>
            </div>
        </div>
        <div v-if="addingOther" class="mt-2 flex flex-col gap-1.5 rounded-md border border-gray-200 bg-white p-2 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap gap-2">
                <input ref="newSourceInput" v-model="newSourceName" type="text" maxlength="255" placeholder="Enter new job source name..." class="min-w-0 flex-1 rounded border border-gray-200 px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-300" @keydown.enter.prevent="createSource" />
                <input v-model="newSourcePrefix" type="text" maxlength="12" placeholder="Prefix (e.g. LI)" aria-label="Source prefix" class="w-36 rounded border border-gray-200 px-2.5 py-1.5 text-sm uppercase dark:border-gray-700 dark:bg-gray-950 dark:text-white" @keydown.enter.prevent="createSource" />
                <button type="button" class="rounded bg-brandColor px-3 py-1.5 text-sm font-semibold text-white" :disabled="creating || !newSourceName.trim() || !newSourcePrefix.trim()" @click="createSource">@{{ creating ? 'Adding...' : 'Add' }}</button>
                <button type="button" class="rounded border border-gray-300 px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300" @click="cancelOther">Cancel</button>
            </div>
            <p v-if="createError" class="text-xs text-red-600 dark:text-red-400">@{{ createError }}</p>
        </div>
    </div>
</script>
<script type="module">
    window.defineRule('job_description_required', (value, [otherValue]) =>
        Boolean(String(value ?? '').trim() || String(otherValue ?? '').trim())
        || 'Enter a job description link or job description details.'
    );

    app.component('v-job-id-preview', {
        template: '#v-job-id-preview-template',
        props: ['rawId', 'initialSource', 'initialDeveloper', 'developerPrefixes'],
        data() { return { source: this.initialSource || '', developer: this.initialDeveloper }; },
        computed: {
            completeId() {
                return [this.source || 'SOURCE', this.developerPrefixes?.[this.developer] || 'DEV', String(this.rawId || '').trim().toUpperCase() || 'ID'].join('_');
            },
        },
        mounted() {
            window.addEventListener('crm-job-source-prefix', this.sourceChanged);
            document.addEventListener('change', this.developerChanged);
        },
        beforeUnmount() {
            window.removeEventListener('crm-job-source-prefix', this.sourceChanged);
            document.removeEventListener('change', this.developerChanged);
        },
        methods: {
            sourceChanged(event) { this.source = event.detail; },
            developerChanged(event) { if (event.target.name === 'developer_profile_user_id') this.developer = event.target.value; },
        },
    });

    app.component('v-job-source-select', {
        template: '#v-job-source-select-template',
        props: {
            initialOptions: { type: Array, default: () => [] },
            modelValue: { type: [Number, String, null], default: null },
            storeUrl: { type: String, required: true },
        },
        emits: ['update:modelValue'],
        data() {
            return {
                open: false,
                query: '',
                options: [...this.initialOptions],
                addingOther: false,
                newSourceName: '',
                newSourcePrefix: '',
                creating: false,
                createError: '',
            };
        },
        computed: {
            filteredOptions() {
                const query = this.query.trim().toLowerCase();
                return this.options.filter(option => String((option.name || '') + ' ' + (option.prefix || '')).toLowerCase().includes(query));
            },
            selectedLabel() {
                if (!this.modelValue) return '';
                const match = this.options.find(option => Number(option.id) === Number(this.modelValue));
                return match ? match.name + ' (' + match.prefix + ')' : '';
            },
        },
        mounted() { document.addEventListener('pointerdown', this.onOutside); },
        beforeUnmount() { document.removeEventListener('pointerdown', this.onOutside); },
        methods: {
            show() { this.query = ''; this.open = true; this.$nextTick(() => this.$refs.search?.focus()); },
            close(restoreFocus = false) { this.open = false; this.query = ''; if (restoreFocus) this.$refs.trigger?.focus(); },
            select(id) { this.$emit('update:modelValue', id ? Number(id) : null); window.dispatchEvent(new CustomEvent('crm-job-source-prefix', { detail: this.options.find(option => Number(option.id) === Number(id))?.prefix || '' })); this.close(true); },
            chooseFirst() { if (this.filteredOptions.length) this.select(this.filteredOptions[0].id); },
            startOther() { this.open = false; this.addingOther = true; this.newSourceName = ''; this.newSourcePrefix = ''; this.createError = ''; this.$nextTick(() => this.$refs.newSourceInput?.focus()); },
            cancelOther() { this.addingOther = false; this.newSourceName = ''; this.newSourcePrefix = ''; this.createError = ''; },
            async createSource() {
                const name = this.newSourceName.trim();
                const prefix = this.newSourcePrefix.trim().toUpperCase();
                if (!name || !prefix || this.creating) return;
                this.creating = true;
                this.createError = '';
                try {
                    const response = await this.$axios.post(this.storeUrl, { name, prefix });
                    const created = response.data.data;
                    if (created && created.id) {
                        this.options.push({ id: Number(created.id), name: created.name, prefix: created.prefix, is_show: Boolean(created.is_show) });
                        this.select(Number(created.id));
                    }
                    this.addingOther = false;
                    this.newSourceName = '';
                    this.newSourcePrefix = '';
                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.message || 'Job source registered.' });
                } catch (error) {
                    const errors = error.response?.data?.errors;
                    this.createError = errors ? Object.values(errors).flat().join(' ') : (error.response?.data?.message || 'Could not register job source.');
                } finally {
                    this.creating = false;
                }
            },
            onOutside(event) { if (this.open && !this.$refs.root.contains(event.target)) this.close(); },
            onFocusOut(event) { if (event.relatedTarget && !this.$refs.root.contains(event.relatedTarget)) this.close(); },
        },
    });

    app.component('v-job-country-select', {
        template: '#v-job-country-select-template',
        props: { countries: { type: Array, required: true }, modelValue: { type: String, default: '' } },
        emits: ['update:modelValue'],
        data() { return { open: false, query: '' }; },
        computed: {
            filteredCountries() {
                const query = this.query.trim().toLowerCase();
                return this.countries.filter(country => country.toLowerCase().includes(query));
            },
        },
        mounted() { document.addEventListener('pointerdown', this.onOutside); },
        beforeUnmount() { document.removeEventListener('pointerdown', this.onOutside); },
        methods: {
            show() { this.query = ''; this.open = true; this.$nextTick(() => this.$refs.search?.focus()); },
            close(restoreFocus = false) { this.open = false; this.query = ''; if (restoreFocus) this.$refs.trigger?.focus(); },
            select(country) { this.$emit('update:modelValue', country); this.close(true); },
            chooseFirst() { if (this.filteredCountries.length) this.select(this.filteredCountries[0]); },
            focusFirst() { this.$refs.options?.querySelector('button')?.focus(); },
            moveFocus(direction, event) {
                const buttons = Array.from(this.$refs.options.querySelectorAll('button'));
                const next = buttons.indexOf(event.target) + direction;
                if (next < 0) this.$refs.search?.focus();
                else buttons[next]?.focus();
            },
            onOutside(event) { if (this.open && !this.$refs.root.contains(event.target)) this.close(); },
            onFocusOut(event) { if (event.relatedTarget && !this.$refs.root.contains(event.relatedTarget)) this.close(); },
        },
    });
</script>

@endPushOnce

</x-admin::layouts>
