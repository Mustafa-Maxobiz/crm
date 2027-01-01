<x-admin::layouts>
    <x-slot:title>
        Job Sources
    </x-slot>

    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
            <div class="flex flex-col gap-1">
                <x-admin::breadcrumbs name="settings.job_sources" />

                <div class="text-xl font-bold dark:text-gray-300">
                    Job Sources
                </div>

                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Control which job sources appear in the Job Application Source dropdown. Newly registered sources from "Other" stay hidden until marked Active here.
                </p>
            </div>

            <div class="flex items-center gap-x-2.5">
                @if ($canCreate ?? false)
                    <button
                        type="button"
                        class="primary-button"
                        @click="$refs.jobSourceSettings.openModal()"
                    >
                        Add Job Source
                    </button>
                @endif
            </div>
        </div>

        <v-job-source-settings
            ref="jobSourceSettings"
            index-route="{{ route('admin.settings.job_sources.index') }}"
            store-route="{{ route('admin.settings.job_sources.store') }}"
            update-route-template="{{ route('admin.settings.job_sources.update', ['id' => '__ID__']) }}"
            toggle-route-template="{{ route('admin.settings.job_sources.toggle_visibility', ['id' => '__ID__']) }}"
        >
            <x-admin::shimmer.datagrid />
        </v-job-source-settings>
    </div>

    @pushOnce('scripts')
        <script type="text/x-template" id="v-job-source-settings-template">
            <div>
                <x-admin::datagrid
                    ::src="indexRoute"
                    ref="datagrid"
                >
                    <template #body="{
                        isLoading,
                        available,
                        performAction,
                        gridRowStyle
                    }">
                        <template v-if="isLoading">
                            <x-admin::shimmer.datagrid.table.body />
                        </template>

                        <template v-else>
                            <div
                                v-for="record in available.records"
                                :key="'desktop-' + record.id"
                                class="row grid items-center gap-2.5 border-b px-4 py-4 text-gray-600 transition-all hover:bg-gray-50 dark:border-gray-800 dark:text-gray-300 dark:hover:bg-gray-950 max-lg:hidden"
                                :style="gridRowStyle"
                            >
                                <template
                                    v-for="column in available.columns"
                                    :key="'col-' + record.id + '-' + column.index"
                                >
                                    <div v-if="column.visibility && column.index === 'is_show'" class="min-w-0 text-left">
                                        <button
                                            type="button"
                                            class="inline-flex cursor-pointer items-center justify-center rounded-full px-3 py-1 text-center text-xs font-semibold transition-all"
                                            style="width: 5.5rem; min-width: 5.5rem;"
                                            :class="(record.is_show == 1 || record.is_show === true) ? 'bg-green-100 text-green-700 hover:bg-green-200' : 'bg-red-100 text-red-600 hover:bg-red-200'"
                                            @disabled(! ($canApprove ?? false))
                                            @click="toggleVisibility(record)"
                                        >
                                            @{{ (record.is_show == 1 || record.is_show === true) ? 'Active' : 'Inactive' }}
                                        </button>
                                    </div>

                                    <p
                                        v-else-if="column.visibility"
                                        class="min-w-0 break-words text-left"
                                        v-text="record[column.index] ?? '--'"
                                    ></p>
                                </template>

                                <div
                                    class="flex h-full items-center justify-end place-self-end"
                                    v-if="available.actions.length"
                                >
                                    <a
                                        v-if="getAction(record, 'edit')"
                                        @click="editModal(getAction(record, 'edit').url)"
                                    >
                                        <span
                                            :class="getAction(record, 'edit').icon"
                                            class="cursor-pointer rounded-md p-1.5 text-2xl transition-all hover:bg-gray-200 dark:hover:bg-gray-800"
                                        ></span>
                                    </a>

                                    <a
                                        v-if="getAction(record, 'delete')"
                                        @click="performAction(getAction(record, 'delete'))"
                                    >
                                        <span
                                            :class="getAction(record, 'delete').icon"
                                            class="cursor-pointer rounded-md p-1.5 text-2xl transition-all hover:bg-gray-200 dark:hover:bg-gray-800"
                                        ></span>
                                    </a>
                                </div>
                            </div>

                            <div
                                v-for="record in available.records"
                                :key="'mobile-' + record.id"
                                class="border-b px-4 py-4 text-gray-600 dark:border-gray-800 dark:text-gray-300 lg:hidden"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <div><div class="font-semibold text-gray-800 dark:text-white">@{{ record.name }}</div><div class="font-mono text-xs text-gray-700 dark:text-gray-200">@{{ record.prefix }}</div></div>
                                    <button
                                        type="button"
                                        class="inline-flex cursor-pointer items-center justify-center rounded-full px-3 py-1 text-center text-xs font-semibold"
                                        :class="(record.is_show == 1 || record.is_show === true) ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-600'"
                                        @disabled(! ($canApprove ?? false))
                                        @click="toggleVisibility(record)"
                                    >
                                        @{{ (record.is_show == 1 || record.is_show === true) ? 'Active' : 'Inactive' }}
                                    </button>
                                </div>
                            </div>
                        </template>
                    </template>
                </x-admin::datagrid>

                <div
                    v-if="isModalOpen"
                    class="fixed inset-0 z-[10020] flex items-center justify-center bg-black/50 p-4"
                    @click.self="closeModal"
                >
                    <section class="w-full max-w-md rounded-xl bg-white shadow-xl dark:bg-gray-900">
                        <header class="flex items-center justify-between border-b border-gray-200 px-5 py-4 dark:border-gray-800">
                            <h2 class="text-lg font-bold text-gray-800 dark:text-white">
                                @{{ form.id ? 'Edit Job Source' : 'Add Job Source' }}
                            </h2>
                            <button type="button" class="text-gray-500 hover:text-gray-700" @click="closeModal">✕</button>
                        </header>

                        <form class="flex flex-col gap-4 p-5" @submit.prevent="save">
                            <label class="grid gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                                <span>Name <span class="text-red-500">*</span></span>
                                <input
                                    v-model="form.name"
                                    type="text"
                                    required
                                    maxlength="255"
                                    placeholder="e.g. LinkedIn, Wellfound"
                                    class="h-10 rounded-md border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-800"
                                />
                            </label>

                            <label class="grid gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                                <span>Source Prefix <span class="text-red-500">*</span></span>
                                <input v-model="form.prefix" type="text" maxlength="12" required pattern="[A-Za-z][A-Za-z0-9]*" :readonly="Boolean(form.id)" placeholder="e.g. LI" class="h-10 rounded-md border border-gray-300 px-3 text-sm uppercase dark:border-gray-700 dark:bg-gray-800" />
                                <span class="text-xs text-gray-600 dark:text-gray-300">Permanent prefix used in application Job IDs.</span>
                            </label>
                            <label class="grid gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                                <span>Sort Order</span>
                                <input
                                    v-model.number="form.sort_order"
                                    type="number"
                                    min="0"
                                    class="h-10 rounded-md border border-gray-300 px-3 text-sm dark:border-gray-700 dark:bg-gray-800"
                                />
                            </label>

                            <label class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-200">
                                <input v-model="form.is_show" type="checkbox" @disabled(! ($canApprove ?? false)) class="rounded border-gray-300" />
                                <span>Show in Job Source dropdown</span>
                            </label>

                            <p v-if="errorMessage" class="rounded-md bg-red-50 p-2.5 text-sm text-red-700 dark:bg-red-950/30 dark:text-red-300">
                                @{{ errorMessage }}
                            </p>

                            <footer class="flex justify-end gap-2 border-t border-gray-200 pt-4 dark:border-gray-800">
                                <button type="button" class="secondary-button" :disabled="isSaving" @click="closeModal">Cancel</button>
                                <button type="submit" class="primary-button" :disabled="isSaving">
                                    @{{ isSaving ? 'Saving...' : 'Save Job Source' }}
                                </button>
                            </footer>
                        </form>
                    </section>
                </div>
            </div>
        </script>

        <script type="module">
            app.component('v-job-source-settings', {
                template: '#v-job-source-settings-template',

                props: {
                    indexRoute: { type: String, required: true },
                    storeRoute: { type: String, required: true },
                    updateRouteTemplate: { type: String, required: true },
                    toggleRouteTemplate: { type: String, required: true },
                },

                data() {
                    return {
                        isModalOpen: false,
                        isSaving: false,
                        errorMessage: '',
                        form: { id: null, name: '', prefix: '', sort_order: 0, is_show: @json($canApprove ?? false) },
                    };
                },

                methods: {
                    getAction(record, index) {
                        return record.actions?.find((action) => action.index === index);
                    },

                    openModal() {
                        this.errorMessage = '';
                        this.form = { id: null, name: '', prefix: '', sort_order: 0, is_show: @json($canApprove ?? false) };
                        this.isModalOpen = true;
                    },

                    closeModal() {
                        this.isModalOpen = false;
                        this.errorMessage = '';
                    },

                    async editModal(url) {
                        this.errorMessage = '';
                        try {
                            const response = await this.$axios.get(url);
                            const data = response.data.data || {};
                            this.form = {
                                id: data.id,
                                name: data.name || '',
                                prefix: data.prefix || '',
                                sort_order: Number(data.sort_order ?? 0),
                                is_show: Boolean(data.is_show),
                            };
                            this.isModalOpen = true;
                        } catch (error) {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: error.response?.data?.message || 'Failed to load job source.',
                            });
                        }
                    },

                    async save() {
                        if (this.isSaving) return;
                        this.isSaving = true;
                        this.errorMessage = '';
                        try {
                            const payload = {
                                name: this.form.name,
                                prefix: this.form.prefix.trim().toUpperCase(),
                                sort_order: this.form.sort_order || 0,
                                is_show: this.form.is_show ? 1 : 0,
                            };

                            const response = this.form.id
                                ? await this.$axios.put(this.updateRouteTemplate.replace('__ID__', this.form.id), payload)
                                : await this.$axios.post(this.storeRoute, payload);

                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                            this.closeModal();
                            this.$refs.datagrid.get();
                        } catch (error) {
                            const errors = error.response?.data?.errors;
                            this.errorMessage = errors
                                ? Object.values(errors).flat().join(' ')
                                : (error.response?.data?.message || 'Could not save job source.');
                        } finally {
                            this.isSaving = false;
                        }
                    },

                    async toggleVisibility(record) {
                        try {
                            const url = this.toggleRouteTemplate.replace('__ID__', record.id);
                            const response = await this.$axios.post(url);
                            record.is_show = response.data.is_show;
                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        } catch (error) {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: error.response?.data?.message || 'Failed to update visibility.',
                            });
                        }
                    },
                },
            });
        </script>
    @endPushOnce
</x-admin::layouts>
