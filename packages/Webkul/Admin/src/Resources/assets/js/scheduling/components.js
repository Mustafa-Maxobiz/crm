import { computed } from 'vue';
import {
    PAKISTAN_ZONE, US_ZONES, DEFAULT_US_ZONE, INVALID_SCHEDULE, isUsZone,
    possibleInstants, inputTime, wallTime, formatSchedule, formatScheduleCard, canonicalInstant,
    isCanonicalSchedule,
} from './timezones.js';

const selectClass = 'w-full rounded-md border border-gray-200 bg-white px-2.5 py-2 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200';

const ScheduleZone = {
    props: {
        prospectZone: { type: String, default: null },
        defaultMode: { type: String, default: 'pkt' },
        dayFirst: { type: Boolean, default: false },
    },
    data() {
        const hasProspect = isUsZone(this.prospectZone);
        return {
            mode: this.defaultMode === 'us' && hasProspect ? 'us' : 'pkt',
            usZone: hasProspect ? this.prospectZone : DEFAULT_US_ZONE,
            modeChanged: false,
            usZoneChanged: false,
            zones: US_ZONES,
            selectClass,
        };
    },
    provide() {
        return {
            crmScheduleZone: {
                inputZone: computed(() => this.mode === 'us' ? this.usZone : PAKISTAN_ZONE),
                usZone: computed(() => this.usZone),
                dayFirst: computed(() => this.dayFirst),
            },
        };
    },
    watch: {
        prospectZone(value) {
            if (!this.usZoneChanged) this.usZone = isUsZone(value) ? value : DEFAULT_US_ZONE;
            if (!this.modeChanged) this.mode = this.defaultMode === 'us' && isUsZone(value) ? 'us' : 'pkt';
        },
    },
    template: `
        <div class="grid min-w-0 gap-3" data-scheduling-zone>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,13rem),1fr))] gap-3">
                <label class="grid gap-1 text-xs font-medium text-gray-600 dark:text-gray-300">
                    Enter time in
                    <select v-model="mode" @change="modeChanged = true" :class="selectClass" data-scheduling-mode>
                        <option value="pkt">Pakistan (PKT)</option>
                        <option value="us">US time zone</option>
                    </select>
                </label>
                <label class="grid gap-1 text-xs font-medium text-gray-600 dark:text-gray-300">
                    US time zone
                    <select v-model="usZone" @change="usZoneChanged = true" :class="selectClass" data-scheduling-us-zone>
                        <option v-for="(label, zone) in zones" :key="zone" :value="zone">{{ label }}</option>
                    </select>
                </label>
            </div>
            <slot></slot>
        </div>
    `,
};

function createZonedDateTime(appZone) {
    return {
        inject: { context: { from: 'crmScheduleZone' } },
        props: {
            modelValue: { type: String, default: '' },
            name: { type: String, default: null },
            id: { type: String, default: null },
            form: { type: String, default: null },
            label: { type: String, default: 'Scheduled date and time' },
            required: { type: Boolean, default: false },
            disabled: { type: Boolean, default: false },
            invalid: { type: Boolean, default: false },
        },
        emits: ['update:modelValue', 'blur'],
        data() {
            return {
                canonical: '', wall: '', instant: null, candidates: [], issue: '',
                selectClass,
            };
        },
        computed: {
            inputZone() { return this.context.inputZone.value; },
            usZone() { return this.context.usZone.value; },
            preview() {
                if (this.instant === null) return null;
                return [PAKISTAN_ZONE, this.usZone].map(zone => ({
                    ...formatScheduleCard(this.instant, zone),
                    selected: zone === this.inputZone,
                }));
            },
        },
        watch: {
            modelValue(value) {
                if ((value || '') !== this.canonical) this.loadCanonical(value);
            },
            inputZone() {
                // A zone toggle changes representation, not the scheduled instant.
                if (this.instant !== null) {
                    this.wall = inputTime(this.instant, this.inputZone);
                    this.candidates = possibleInstants(this.wall, this.inputZone);
                    this.issue = '';
                    this.updateValidity();
                } else if (this.wall) {
                    this.resolveWall(this.wall);
                }
            },
        },
        mounted() { this.loadCanonical(this.modelValue); },
        methods: {
            loadCanonical(value) {
                this.instant = value && value !== INVALID_SCHEDULE ? canonicalInstant(value, appZone) : null;
                this.canonical = this.instant === null ? (value ? INVALID_SCHEDULE : '') : wallTime(this.instant, appZone);
                this.wall = this.instant === null ? '' : inputTime(this.instant, this.inputZone);
                this.candidates = this.wall ? possibleInstants(this.wall, this.inputZone) : [];
                this.issue = value && this.instant === null
                    ? 'Invalid scheduled time. Please choose the date and time again.' : '';
                this.updateValidity();
                if ((value || '') !== this.canonical) this.$emit('update:modelValue', this.canonical);
            },
            changeCanonical(event) {
                if (event.target.value !== this.canonical) {
                    this.loadCanonical(event.target.value);
                    this.$emit('update:modelValue', this.canonical);
                }
            },
            updateValidity() {
                this.$nextTick(() => this.$refs.wallInput?.setCustomValidity(this.issue));
            },
            publish(value) {
                this.canonical = value;
                this.$emit('update:modelValue', value);
                if (this.$refs.canonicalInput) {
                    this.$refs.canonicalInput.value = value;
                    this.$refs.canonicalInput.dispatchEvent(new Event('change', { bubbles: true }));
                }
                this.updateValidity();
            },
            resolveWall(value) {
                this.wall = value;
                this.instant = null;
                this.candidates = value ? possibleInstants(value, this.inputZone) : [];
                if (!value) {
                    this.issue = '';
                    this.publish('');
                } else if (this.candidates.length === 1) {
                    this.chooseInstant(this.candidates[0]);
                } else {
                    this.issue = this.candidates.length > 1
                        ? 'This time occurs twice because daylight saving ends. Select the correct occurrence below.'
                        : 'This time does not exist in the selected zone (daylight saving or invalid date). Choose another time.';
                    this.publish(INVALID_SCHEDULE);
                }
            },
            chooseInstant(instant) {
                this.instant = instant;
                this.issue = '';
                this.publish(wallTime(instant, appZone));
            },
            candidateLabel(instant) { return formatSchedule(instant, this.inputZone, this.context.dayFirst.value); },
        },
        template: `
            <div class="grid min-w-0 gap-1" data-zoned-datetime :data-field="name">
                <input v-if="name || id" ref="canonicalInput" type="hidden" :name="name" :id="id"
                    :form="form" :value="canonical" :disabled="disabled" @input="changeCanonical" @change="changeCanonical">
                <input ref="wallInput" type="datetime-local" step="1" lang="en-GB"
                    :id="id ? id + '-wall' : null" :form="form" :aria-label="label" :value="wall"
                    :required="required" :disabled="disabled" :aria-invalid="Boolean(issue || invalid)"
                    :class="[selectClass, issue || invalid ? '!border-red-500' : '']"
                    @input="resolveWall($event.target.value)" @blur="$emit('blur')">
                <p v-if="issue" role="alert" class="text-xs text-red-600 dark:text-red-400">{{ issue }}</p>
                <label v-if="candidates.length > 1" class="grid gap-1 text-xs font-medium text-gray-600 dark:text-gray-300">
                    Daylight saving occurrence
                    <select :value="instant === null ? '' : String(instant)" :class="selectClass"
                        @change="chooseInstant(Number($event.target.value))">
                        <option disabled value="">Select occurrence</option>
                        <option v-for="candidate in candidates" :key="candidate" :value="String(candidate)">{{ candidateLabel(candidate) }}</option>
                    </select>
                </label>
                <div v-if="preview" class="mt-2 grid gap-2" aria-live="polite" aria-atomic="true" data-timezone-preview>
                    <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,13rem),1fr))] gap-3">
                        <div v-for="card in preview" :key="card.zone"
                            :data-timezone-card="card.zone" :data-selected="String(card.selected)"
                            class="min-w-0 rounded-lg border p-4"
                            :class="card.selected
                                ? 'border-blue-500 bg-blue-50 text-gray-900 dark:border-blue-400 dark:bg-blue-950 dark:text-gray-100'
                                : 'border-gray-300 bg-gray-50 text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100'">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="text-sm font-semibold sm:text-base">{{ card.title }}</span>
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="card.selected
                                        ? 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200'
                                        : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200'">
                                    {{ card.selected ? 'Selected' : 'Converted' }}
                                </span>
                            </div>
                            <div class="mt-2 text-2xl font-bold leading-tight tabular-nums sm:text-3xl"
                                :class="card.selected ? 'text-blue-700 dark:text-blue-300' : ''" data-timezone-time>{{ card.time }}</div>
                            <div class="mt-1 text-base font-medium" data-timezone-date>{{ card.date }}</div>
                            <div class="mt-1 text-xs text-gray-600 dark:text-gray-300" data-timezone-offset>
                                {{ card.location ? card.location + ' · ' : '' }}{{ card.offset }}
                            </div>
                        </div>
                    </div>
                    <p class="flex items-center gap-2 text-xs font-medium text-gray-600 dark:text-gray-300">
                        <span aria-hidden="true" class="text-lg leading-none">↻</span> Automatically synchronized
                    </p>
                </div>
            </div>
        `,
    };
}

export default {
    install(app) {
        const appZone = document.querySelector('meta[name="crm-scheduling-timezone"]')?.content || PAKISTAN_ZONE;
        app.component('v-schedule-zone', ScheduleZone);
        app.component('v-zoned-datetime', createZonedDateTime(appZone));
        window.crmScheduling = { isCanonicalSchedule };
    },
};
