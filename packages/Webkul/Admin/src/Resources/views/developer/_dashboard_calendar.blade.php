@pushOnce('scripts')
        <script
            type="text/x-template"
            id="v-sdr-dashboard-calendar-template"
        >
            <div class="rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                <div class="flex items-center justify-between gap-3 border-b border-gray-200 p-3 dark:border-gray-800 max-lg:flex-wrap">
                    <div class="grid gap-1">
                        <p class="text-lg font-semibold text-gray-800 dark:text-white">
                            Calendar
                        </p>

                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            @{{ calendarSubtitle }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2 max-lg:flex-wrap">
                        <div class="flex overflow-hidden rounded-md border border-gray-200 dark:border-gray-800">
                            <button
                                v-for="option in viewOptions"
                                :key="option.value"
                                type="button"
                                class="px-3 py-2 text-sm font-semibold transition-all"
                                :class="viewType === option.value
                                    ? 'bg-brandColor text-white'
                                    : 'bg-white text-gray-600 hover:bg-brandColor hover:text-white dark:bg-gray-900 dark:text-gray-300'"
                                @click="setViewType(option.value)"
                            >
                                @{{ option.label }}
                            </button>
                        </div>

                        <button
                            type="button"
                            class="secondary-button !min-h-[37px] !min-w-[37px] !px-2"
                            title="Previous"
                            @click="movePeriod(-1)"
                        >
                            &lt;
                        </button>

                        <button
                            type="button"
                            class="secondary-button !min-h-[37px] !px-3"
                            :title="periodLabel"
                            @click="resetToday"
                        >
                            <span class="icon-calendar text-xl"></span>
                            <span>@{{ periodLabel }}</span>
                        </button>

                        <button
                            type="button"
                            class="secondary-button !min-h-[37px] !min-w-[37px] !px-2"
                            title="Next"
                            @click="movePeriod(1)"
                        >
                            &gt;
                        </button>
                    </div>
                </div>

                <div class="p-3">
                    <div
                        v-if="events.length || isLoading"
                        class="sdr-dashboard-calendar-scroll"
                    >
                        <div class="sdr-dashboard-calendar-board">
                            <div
                                v-if="viewType === 'month'"
                                class="sdr-dashboard-calendar-weekday-row"
                            >
                                <div
                                    v-for="weekday in weekdays"
                                    :key="weekday"
                                    class="sdr-dashboard-calendar-weekday"
                                >
                                    @{{ weekday }}
                                </div>
                            </div>

                            <div class="sdr-dashboard-calendar-grid" :class="{ 'sdr-dashboard-calendar-grid-day': viewType === 'day' }">
                                <div
                                    v-for="day in calendarDays"
                                    :key="day.key"
                                    class="sdr-dashboard-calendar-day"
                                    :class="{
                                        'sdr-dashboard-calendar-day-week': viewType === 'week',
                                        'sdr-dashboard-calendar-day-month': viewType === 'month',
                                        'sdr-dashboard-calendar-day-muted': ! day.inPeriod,
                                        'bg-white dark:bg-gray-900': day.inPeriod,
                                    }"
                                >
                                    <div class="sdr-dashboard-calendar-day-header">
                                        <div class="flex min-w-0 items-center gap-2">
                                            <span
                                                v-if="viewType === 'week'"
                                                class="truncate text-xs font-semibold uppercase text-gray-500 dark:text-gray-400"
                                            >
                                                @{{ day.weekday }}
                                            </span>

                                            <span
                                                class="flex h-7 w-7 items-center justify-center rounded-full text-sm font-semibold"
                                                :class="day.isToday ? 'bg-brandColor text-white' : 'text-gray-700 dark:text-gray-300'"
                                            >
                                                @{{ day.dayNumber }}
                                            </span>
                                        </div>

                                        <span
                                            v-if="eventsByDate[day.date]?.length"
                                            class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                                            v-tooltip="{
                                                content: tooltipForDay(day),
                                                html: true,
                                                placement: 'top',
                                                trigger: 'hover',
                                                delay: { show: 200, hide: 100 }
                                            }"
                                        >
                                            @{{ eventsByDate[day.date].length }}
                                        </span>
                                    </div>

                                    <div class="sdr-dashboard-calendar-events">
                                        <button
                                            v-for="event in visibleEvents(day)"
                                            :key="event.id"
                                            type="button"
                                            class="sdr-dashboard-calendar-event"
                                            :class="['Meeting', 'Interview'].includes(event.type)
                                                ? (event.is_done && event.meeting_attended ? 'meeting-attended' : 'meeting')
                                                : (event.type === 'Assessment' ? 'assessment' : 'followup')"
                                            v-tooltip="{
                                                content: tooltipForEvent(event),
                                                html: true,
                                                placement: 'top',
                                                trigger: 'hover',
                                                delay: { show: 200, hide: 100 }
                                            }"
                                            @click="openEvent(event)"
                                        >
                                            <span class="event-time-type">
                                                @{{ event.time_label }} @{{ event.type }}
                                            </span>

                                            <span
                                                class="event-title cursor-pointer hover:underline"
                                                :title="event.lead_title || event.title"
                                                @click.stop="openLeadEvent(event)"
                                            >
                                                @{{ event.lead_title || event.title }}
                                            </span>
                                        </button>

                                        <button
                                            v-if="hiddenEventCount(day) > 0"
                                            type="button"
                                            class="rounded-md bg-gray-100 px-2 py-1 text-left text-xs font-semibold text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                                            v-tooltip="{
                                                content: tooltipForDay(day),
                                                html: true,
                                                placement: 'top',
                                                trigger: 'hover',
                                                interactive: true,
                                                delay: { show: 160, hide: 240 }
                                            }"
                                        >
                                            +@{{ hiddenEventCount(day) }} more
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="! events.length && ! isLoading"
                        class="rounded-md border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400"
                    >
                        No interviews or assessments found for this period.
                    </div>
                </div>
            </div>
        </script>

        <script type="module">
            app.component('v-sdr-dashboard-calendar', {
                template: '#v-sdr-dashboard-calendar-template',

                props: {
                    calendarUrl: {
                        type: String,
                        required: true,
                    },
                    dashboardVariant: {
                        type: String,
                        default: 'sdr',
                    },
                    defaultView: {
                        type: String,
                        default: 'week',
                    },
                },

                data() {
                    return {
                        viewType: this.defaultView,
                        currentDate: this.formatDateForInput(new Date()),
                        events: [],
                        period: {
                            start: '',
                            end: '',
                        },
                        isLoading: false,
                        viewOptions: [
                            { label: 'Day', value: 'day' },
                            { label: 'Week', value: 'week' },
                            { label: 'Month', value: 'month' },
                        ],
                        weekdays: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                    };
                },

                computed: {
                    eventsByDate() {
                        return this.events.reduce((grouped, event) => {
                            if (! grouped[event.date]) {
                                grouped[event.date] = [];
                            }

                            grouped[event.date].push(event);

                            return grouped;
                        }, {});
                    },

                    calendarDays() {
                        if (! this.period.start || ! this.period.end) {
                            return [];
                        }

                        const start = new Date(`${this.period.start}T00:00:00`);
                        const end = new Date(`${this.period.end}T00:00:00`);
                        const cursor = new Date(start);
                        const days = [];

                        if (this.viewType === 'month') {
                            const startDay = start.getDay() || 7;
                            cursor.setDate(start.getDate() - startDay + 1);
                        }

                        const today = this.formatDateForInput(new Date());
                        const finalDate = new Date(end);

                        if (this.viewType === 'month') {
                            const endDay = finalDate.getDay() || 7;
                            finalDate.setDate(end.getDate() + (7 - endDay));
                        }

                        while (cursor <= finalDate) {
                            const date = this.formatDateForInput(cursor);

                            days.push({
                                key: date,
                                date,
                                weekday: this.weekdays[(cursor.getDay() + 6) % 7],
                                dayNumber: cursor.getDate(),
                                inPeriod: cursor >= start && cursor <= end,
                                isToday: date === today,
                            });

                            cursor.setDate(cursor.getDate() + 1);
                        }

                        return days;
                    },

                    periodLabel() {
                        if (! this.period.start || ! this.period.end) {
                            return 'Calendar';
                        }

                        if (this.viewType === 'day') {
                            return this.shortDate(this.period.start);
                        }

                        if (this.viewType === 'month') {
                            return new Intl.DateTimeFormat('en-US', {
                                month: 'long',
                                year: 'numeric',
                            }).format(new Date(`${this.period.start}T00:00:00`));
                        }

                        return `${this.shortDate(this.period.start)} - ${this.shortDate(this.period.end)}`;
                    },

                    calendarSubtitle() {
                        return this.dashboardVariant === 'developer'
                            ? 'Interviews and assessments'
                            : 'Meetings and follow-ups';
                    },
                },

                mounted() {
                    this.getEvents();
                    this.unsubscribeRealtime = window.crmRealtime?.subscribe(() => this.getEvents());
                },
                beforeUnmount() { this.unsubscribeRealtime?.(); },

                methods: {
                    setViewType(viewType) {
                        if (this.viewType === viewType) {
                            return;
                        }

                        this.viewType = viewType;
                        this.getEvents();
                    },

                    movePeriod(direction) {
                        const date = new Date(`${this.currentDate}T00:00:00`);

                        if (this.viewType === 'month') {
                            date.setMonth(date.getMonth() + direction);
                        } else if (this.viewType === 'day') {
                            date.setDate(date.getDate() + direction);
                        } else {
                            date.setDate(date.getDate() + (direction * 7));
                        }

                        this.currentDate = this.formatDateForInput(date);
                        this.getEvents();
                    },

                    resetToday() {
                        this.currentDate = this.formatDateForInput(new Date());
                        this.getEvents();
                    },

                    getEvents() {
                        this.isLoading = true;

                        this.$axios.get(this.calendarUrl, {
                            params: {
                                view_type: this.viewType,
                                date: this.currentDate,
                            },
                        })
                            .then(response => {
                                this.events = (response.data.events || []).sort((a, b) => (a.sort_at || 0) - (b.sort_at || 0));
                                this.period = response.data.period || { start: '', end: '' };
                            })
                            .catch(error => {
                                console.log(error);

                                this.events = [];
                            })
                            .finally(() => {
                                this.isLoading = false;
                            });
                    },

                    visibleEvents(day) {
                        return (this.eventsByDate[day.date] || []).slice(0, this.visibleEventLimit());
                    },

                    hiddenEventCount(day) {
                        return Math.max(0, (this.eventsByDate[day.date] || []).length - this.visibleEventLimit());
                    },

                    visibleEventLimit() {
                        return this.viewType === 'week' ? 4 : 2;
                    },

                    tooltipForDay(day) {
                        const events = this.eventsByDate[day.date] || [];

                        if (! events.length) {
                            return 'No meetings or follow-ups';
                        }

                        return `
                            <div class="grid gap-1 text-left">
                                ${events.map((event) => `
                                    <a href="${this.escapeHtml(event.url || '#')}" class="block rounded-md px-1.5 py-1 text-left text-white no-underline transition-colors hover:bg-white/10 hover:text-white focus:bg-white/10 focus:outline-none focus:ring-1 focus:ring-white/60" ${event.url ? '' : 'aria-disabled="true"'}>
                                        <div class="font-semibold">${this.escapeHtml(event.type)} · ${this.escapeHtml(event.time_label || '')}</div>
                                        <div class="text-xs text-gray-200">${this.escapeHtml(event.lead_title || event.title || '')}</div>
                                        ${event.description ? `<div class="text-xs text-gray-300">${this.escapeHtml(event.description)}</div>` : ''}
                                        <div class="mt-1 text-[11px] font-semibold text-blue-200">Open activity →</div>
                                    </a>
                                `).join('')}
                            </div>
                        `;
                    },

                    tooltipForEvent(event) {
                        return `
                            <div class="text-left">
                                <div class="mb-1 font-semibold text-white">${this.escapeHtml(event.type)} · ${this.escapeHtml(event.time_label || '')}</div>
                                <div class="mb-1 text-xs text-gray-200">${this.escapeHtml(event.lead_title || event.title || '')}</div>
                                ${event.description ? `<div class="text-xs text-gray-300">${this.escapeHtml(event.description)}</div>` : ''}
                            </div>
                        `;
                    },

                    openEvent(event) {
                        if (event.url) {
                            window.location.href = event.url;
                        }
                    },

                    openLeadEvent(event) {
                        if (event.lead_url) {
                            window.location.href = event.lead_url;
                        }
                    },

                    formatDateForInput(date) {
                        const value = new Date(date);
                        const year = value.getFullYear();
                        const month = `${value.getMonth() + 1}`.padStart(2, '0');
                        const day = `${value.getDate()}`.padStart(2, '0');

                        return `${year}-${month}-${day}`;
                    },

                    shortDate(date) {
                        return this.$admin.formatDate(date, 'DD/MM/yyyy');
                    },

                    escapeHtml(value) {
                        return String(value || '')
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#039;');
                    },
                },
            });
        </script>
@endPushOnce
