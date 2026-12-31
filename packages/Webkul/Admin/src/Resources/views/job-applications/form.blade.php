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
                    @unless($application)<a href="#follow-up-setup" class="inline-block border-b-2 border-transparent px-3 py-2.5 text-sm font-medium text-gray-600 hover:border-gray-400 hover:text-gray-800 dark:text-gray-300">Follow-up Setup</a>@endunless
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
                            <x-admin::form.control-group>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <x-admin::form.control-group.label for="job-developer-profile">Developer Profile</x-admin::form.control-group.label>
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
                                <x-admin::form.control-group.control type="select" id="job-developer-profile" name="developer_profile_user_id" :value="$selectedProfile === null ? '' : (string) $selectedProfile">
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

                    @unless($application)
                        <section id="follow-up-setup" class="flex flex-col gap-4 border-t border-gray-200 pt-5 dark:border-gray-800">
                            <div class="flex flex-col gap-1"><p class="text-base font-semibold dark:text-white">Follow-up Setup</p><p class="text-sm text-gray-600 dark:text-gray-300">Every new application starts in Follow-up. Choose how the first follow-up is scheduled.</p></div>
                            <v-field name="follow_up_mode" :value="@js(old('follow_up_mode', 'auto'))" rules="required" v-slot="{ field, value }">
                                <div class="grid grid-cols-2 gap-x-6 max-md:grid-cols-1">
                                    <x-admin::form.control-group>
                                        <x-admin::form.control-group.label class="required" for="job-follow-up-mode">Follow-up Method</x-admin::form.control-group.label>
                                        <select id="job-follow-up-mode" v-bind="field" class="custom-select w-full rounded border border-gray-200 px-2.5 py-2 text-sm font-normal text-gray-800 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-gray-400">
                                            <option value="auto">Automatic — 3, 5 and 7 days</option>
                                            <option value="manual">Manual — choose first follow-up date</option>
                                        </select>
                                        <x-admin::form.control-group.error control-name="follow_up_mode" />
                                    </x-admin::form.control-group>
                                    <div v-if="value === 'manual'" id="manual-follow-up-date">
                                        <x-admin::form.control-group>
                                            <x-admin::form.control-group.label class="required" for="job-next-follow-up-at-wall">First Follow-up Date & Time</x-admin::form.control-group.label>
                                            <v-schedule-zone day-first>
                                                <x-admin::form.control-group.control type="zoned-datetime" name="next_follow_up_at" id="job-next-follow-up-at" :value="old('next_follow_up_at', '')" rules="required|zoned_datetime" label="First follow-up date and time" required />
                                            </v-schedule-zone>
                                            <x-admin::form.control-group.error control-name="next_follow_up_at" />
                                        </x-admin::form.control-group>
                                    </div>
                                </div>
                                <div v-if="value !== 'manual'" id="automatic-follow-up-info" class="rounded-lg border border-blue-100 bg-blue-50 p-4 dark:border-blue-900 dark:bg-blue-950/30"><p class="text-sm font-semibold text-blue-900 dark:text-blue-200">Automatic follow-up sequence</p><ol class="mt-2 list-inside list-decimal space-y-1 text-sm text-blue-800 dark:text-blue-300"><li>First follow-up: 3 days after application creation.</li><li>Second follow-up: 5 days after the first is completed.</li><li>Third follow-up: 7 days after the second is completed.</li></ol></div>
                            </v-field>
                        </section>
                    @endunless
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
<script type="module">
    window.defineRule('job_description_required', (value, [otherValue]) =>
        Boolean(String(value ?? '').trim() || String(otherValue ?? '').trim())
        || 'Enter a job description link or job description details.'
    );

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
