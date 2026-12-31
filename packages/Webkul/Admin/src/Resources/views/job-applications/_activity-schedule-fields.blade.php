{{-- Create forms use the selected type; edit forms use the persisted immutable type. --}}
@if(!$editingActivity || $editingActivity->type === 'interview')
    <div @if(!$editingActivity) v-if="type === 'interview'" @endif class="grid gap-3 md:col-span-2 md:grid-cols-2" data-activity-fields="interview">
        <v-schedule-zone day-first class="md:col-span-2">
            <div class="grid items-start gap-3 md:grid-cols-2">
                <div class="grid min-w-0 gap-1 text-sm font-medium">
                    Interview start
                    <v-zoned-datetime name="scheduled_start" :model-value="@js($editingActivity ? $editingActivity->scheduled_start?->format('Y-m-d H:i:s') ?? '' : ($createActivityType === 'interview' ? $oldActivityInput('scheduled_start') : ''))" label="Interview start" required></v-zoned-datetime>
                </div>
                <div class="grid min-w-0 gap-1 text-sm font-medium">
                    Interview end
                    <v-zoned-datetime name="scheduled_end" :model-value="@js($editingActivity ? $editingActivity->scheduled_end?->format('Y-m-d H:i:s') ?? '' : ($createActivityType === 'interview' ? $oldActivityInput('scheduled_end') : ''))" label="Interview end" required></v-zoned-datetime>
                </div>
            </div>
        </v-schedule-zone>
        <label class="grid gap-1 text-sm font-medium">
            Meeting location
            <input name="meeting_location" value="{{ $editingActivity ? $editingActivity->meeting_location : ($createActivityType === 'interview' ? $oldActivityInput('meeting_location') : '') }}" class="h-10 rounded-md border border-gray-300 px-3 dark:border-gray-700 dark:bg-gray-800">
        </label>
        <label class="grid gap-1 text-sm font-medium">
            Meeting URL
            <input type="url" name="meeting_url" value="{{ $editingActivity ? $editingActivity->meeting_url : ($createActivityType === 'interview' ? $oldActivityInput('meeting_url') : '') }}" class="h-10 rounded-md border border-gray-300 px-3 dark:border-gray-700 dark:bg-gray-800">
        </label>
    </div>
@endif

@if(!$editingActivity || $editingActivity->type === 'assessment')
    <div @if(!$editingActivity) v-if="type === 'assessment'" @endif class="grid gap-3 md:col-span-2" data-activity-fields="assessment">
        <label class="grid gap-1 text-sm font-medium">
            Assessment URL
            <input type="url" name="assessment_url" required value="{{ $editingActivity ? $editingActivity->assessment_url : ($createActivityType === 'assessment' ? $oldActivityInput('assessment_url') : '') }}" class="h-10 rounded-md border border-gray-300 px-3 dark:border-gray-700 dark:bg-gray-800">
        </label>
        <v-schedule-zone day-first>
            <div class="grid gap-1 text-sm font-medium">
                Assessment deadline
                <v-zoned-datetime name="deadline" :model-value="@js($editingActivity ? $editingActivity->deadline?->format('Y-m-d H:i:s') ?? '' : ($createActivityType === 'assessment' ? $oldActivityInput('deadline') : ''))" label="Assessment deadline" required></v-zoned-datetime>
            </div>
        </v-schedule-zone>
    </div>
@endif
