<?php

namespace Webkul\Admin\Http\Controllers\Activity;

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Activity\Repositories\FileRepository;
use Webkul\Admin\DataGrids\Activity\ActivityDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\MassDestroyRequest;
use Webkul\Admin\Http\Requests\MassUpdateRequest;
use Webkul\Admin\Http\Resources\ActivityResource;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Services\MeetingHandoffService;
use Webkul\Lead\Services\SourceAccessService;

class ActivityController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected ActivityRepository $activityRepository,
        protected FileRepository $fileRepository,
        protected AttributeRepository $attributeRepository,
        protected LeadRepository $leadRepository,
        protected MeetingHandoffService $meetingHandoffService,
        protected SourceAccessService $sourceAccessService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {
        return view('admin::activities.index');
    }

    /**
     * Returns a listing of the resource.
     */
    public function get(): JsonResponse
    {
        if (! request()->has('view_type')) {
            return datagrid(ActivityDataGrid::class)->process();
        }

        $startDate = request()->get('startDate')
            ? Carbon::createFromTimeString(request()->get('startDate').' 00:00:01')
            : Carbon::now()->startOfWeek()->format('Y-m-d H:i:s');

        $endDate = request()->get('endDate')
            ? Carbon::createFromTimeString(request()->get('endDate').' 23:59:59')
            : Carbon::now()->endOfWeek()->format('Y-m-d H:i:s');

        $activities = $this->activityRepository->getActivities([$startDate, $endDate])->toArray();

        return response()->json([
            'activities' => $activities,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(): RedirectResponse|JsonResponse
    {
        $this->ensureCurrentUserParticipant();

        if ($this->isCallingRoleStageMeetingRequest()) {
            $lead = Lead::query()->find((int) request('lead_id'));

            $this->validate(request(), [
                'assigned_user_id' => [
                    'required',
                    'integer',
                    function ($attribute, $value, $fail) use ($lead) {
                        if (! $lead) {
                            $fail('Lead not found.');

                            return;
                        }

                        if (! $this->meetingHandoffService->isEligibleMeetingOwnerForLead($lead, (int) $value)) {
                            $message = empty($this->meetingHandoffService->getLeadServiceIds($lead))
                                ? 'Please select a valid Admin or Lead user.'
                                : 'The selected owner is not assigned to handle this lead\'s services.';

                            $fail($message);
                        }
                    },
                ],
                'lead_pipeline_stage_id' => 'required|integer',
            ]);
        }

        $this->validate(request(), [
            'type'          => 'required',
            'comment'       => ['required_if:type,note', 'required_if:stage_meeting,1'],
            'schedule_from' => 'required_unless:type,note,file|nullable|date',
            'schedule_to'   => 'required_unless:type,note,file|nullable|date|after:schedule_from',
            'location'      => 'required_if:stage_meeting,1',
            'file'          => 'required_if:type,file',
        ], [
            'schedule_to.after' => 'Schedule To must be later than Schedule From.',
        ]);

        if (request('type') === 'meeting') {
            $this->validateMeetingDuration();

            /**
             * Check if meeting is overlapping with other meetings.
             */
            $isOverlapping = $this->activityRepository->isDurationOverlapping(
                request()->input('schedule_from'),
                request()->input('schedule_to'),
                $this->meetingConflictParticipants(),
                request()->input('id')
            );

            if ($isOverlapping) {
                if (request()->ajax()) {
                    return response()->json([
                        'message' => trans('admin::app.activities.overlapping-error'),
                    ], 400);
                }

                session()->flash('success', trans('admin::app.activities.overlapping-error'));

                return redirect()->back();
            }
        }

        Event::dispatch('activity.create.before');

        $data = $this->normalizeActivityStatusData(request()->all());

        if (! $this->canModifyRequestedLead($data['lead_id'] ?? null)) {
            abort(403);
        }

        $data = $this->prepareMeetingActivityData($data);

        if ($this->isCallingRoleStageMeetingRequest()) {
            try {
                $this->meetingHandoffService->completeHandoff(
                    auth()->guard('user')->user(),
                    (int) request('lead_id'),
                    (int) request('lead_pipeline_stage_id'),
                    (int) request('assigned_user_id'),
                    $data,
                );
            } catch (AuthorizationException $exception) {
                if (request()->ajax()) {
                    return response()->json([
                        'message' => $exception->getMessage(),
                    ], 403);
                }

                session()->flash('error', $exception->getMessage());

                return redirect()->back();
            }

            if (request()->ajax()) {
                return response()->json([
                    'message' => trans('admin::app.activities.create-success'),
                ]);
            }

            session()->flash('success', trans('admin::app.activities.create-success'));

            return redirect()->back();
        }

        $activityOwnerId = $this->activityOwnerIdForCreate();

        $activity = $this->activityRepository->create(array_merge($data, [
            'user_id' => $activityOwnerId,
        ]));

        if (isset($data['lead_id'])) {
            $activity->leads()->sync(
                ! empty($data['lead_id'])
                    ? [$data['lead_id']]
                    : []
            );
        }

        Event::dispatch('activity.create.after', $activity);

        if (request()->ajax()) {
            return response()->json([
                'data'    => new ActivityResource($activity),
                'message' => trans('admin::app.activities.create-success'),
            ]);
        }

        session()->flash('success', trans('admin::app.activities.create-success'));

        return redirect()->back();
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View
    {
        $activity = $this->activityRepository->findOrFail($id);

        abort_unless($this->canModifyActivity($activity), 403);

        $leadId = old('lead_id') ?? optional($activity->leads()->first())->id;

        $lookUpEntityData = $this->attributeRepository->getLookUpEntity('leads', $leadId);

        return view('admin::activities.edit', compact('activity', 'lookUpEntityData'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update($id): RedirectResponse|JsonResponse
    {
        $existingActivity = $this->activityRepository->findOrFail($id);

        abort_unless($this->canModifyActivity($existingActivity), 403);

        if (request('activity_status') === 'meeting_scheduled') {
            $this->prepareMeetingScheduleRequest($existingActivity);
        }

        $this->ensureCurrentUserParticipant();

        $this->validateActivityStatusRequest();

        $moveLeadToMeetingStage = request('activity_status') === 'meeting_scheduled';
        $markLinkedLeadsEnded = request('activity_status') === 'done';

        Event::dispatch('activity.update.before', $id);

        $data = $this->normalizeActivityStatusData(request()->all());

        if (! $this->canModifyRequestedLead($data['lead_id'] ?? null)) {
            abort(403);
        }

        $activity = $this->activityRepository->update($data, $id);

        /**
         * We will not use `empty` directly here because `lead_id` can be a blank string
         * from the activity form. However, on the activity view page, we are only updating the
         * `is_done` field, so `lead_id` will not be present in that case.
         */
        if (isset($data['lead_id'])) {
            $activity->leads()->sync(
                ! empty($data['lead_id'])
                    ? [$data['lead_id']]
                    : []
            );
        }

        if ($moveLeadToMeetingStage) {
            $this->moveLinkedLeadsToMeetingStage($activity->refresh());
        }

        if ($markLinkedLeadsEnded) {
            $this->markLinkedLeadsEnded($activity->refresh(), trim((string) $activity->comment));
        }

        Event::dispatch('activity.update.after', $activity);

        if (request()->ajax()) {
            return response()->json([
                'data'    => new ActivityResource($activity),
                'message' => trans('admin::app.activities.update-success'),
            ]);
        }

        session()->flash('success', trans('admin::app.activities.update-success'));

        return redirect()->route('admin.activities.index');
    }

    /**
     * Mass Update the specified resources.
     */
    public function massUpdate(MassUpdateRequest $massUpdateRequest): JsonResponse
    {
        $activities = $this->activityRepository->findWhereIn('id', $massUpdateRequest->input('indices'));

        foreach ($activities as $activity) {
            if (! $this->canModifyActivity($activity)) {
                abort(403);
            }

            Event::dispatch('activity.update.before', $activity->id);

            $activity = $this->activityRepository->update([
                'is_done'                => $massUpdateRequest->input('value'),
                'call_status'            => $massUpdateRequest->input('value') ? 'done' : 'scheduled',
                'call_status_updated_at' => now(),
            ], $activity->id);

            Event::dispatch('activity.update.after', $activity);
        }

        return response()->json([
            'message' => trans('admin::app.activities.mass-update-success'),
        ]);
    }

    /**
     * Normalize the edit form status dropdown into the legacy done flag.
     */
    protected function normalizeActivityStatusData(array $data): array
    {
        $status = $data['activity_status'] ?? null;
        $endLeadComment = trim($data['end_lead_comment'] ?? '');

        unset($data['activity_status'], $data['end_lead_comment']);

        if ($status === 'meeting_scheduled') {
            $data['type'] = 'meeting';
            $status = 'scheduled';
        }

        if ($status === 'done') {
            $data['comment'] = $endLeadComment !== ''
                ? $endLeadComment
                : trim($data['comment'] ?? '');
        }

        if (! in_array($status, ['scheduled', 'not_answered', 'done'], true)) {
            if (($data['type'] ?? null) === 'note') {
                $status = 'done';
            } elseif ((int) ($data['is_done'] ?? 0) === 1) {
                $status = 'done';
            } else {
                $status = $data['call_status'] ?? 'scheduled';
            }
        }

        $data['call_status'] = $status;
        $data['is_done'] = $status === 'done' ? 1 : 0;
        $data['call_status_updated_at'] = now();

        return $data;
    }

    /**
     * Validate status-specific fields from the activity edit form.
     */
    protected function validateActivityStatusRequest(): void
    {
        $status = request('activity_status');

        // Date fields can be omitted by status-only updates; when supplied,
        // reject malformed times before assigning them to the activity.
        request()->validate([
            'schedule_from' => ['sometimes', 'nullable', 'date'],
            'schedule_to'   => array_filter([
                'sometimes', 'nullable', 'date',
                request()->filled('schedule_from') ? 'after:schedule_from' : null,
            ]),
        ]);

        if ($status === 'done') {
            request()->validate([
                'comment'          => ['required_without:end_lead_comment', 'string', 'max:1000'],
                'end_lead_comment' => ['nullable', 'string', 'max:1000'],
            ], [
                'comment.required_without' => 'Please add a comment before ending the lead.',
            ]);
        }

        if ($status === 'meeting_scheduled') {
            request()->validate([
                'schedule_from' => ['required', 'date'],
                'schedule_to'   => ['required', 'date', 'after:schedule_from'],
                'lead_id'       => ['required'],
                'comment'       => ['required', 'string', 'max:1000'],
                'location'      => ['required', 'string', 'max:255'],
            ], [
                'comment.required'      => 'Please add meeting details before scheduling the meeting.',
                'schedule_to.after'     => 'Schedule To must be later than Schedule From.',
            ]);

        }
    }

    /**
     * Keep meeting conversion reliable when the edit screen submits an empty lookup component.
     */
    protected function prepareMeetingScheduleRequest($activity): void
    {
        $participants = (array) request('participants', []);

        if (! $this->hasActivityParticipants($participants)) {
            $participantUserId = $activity->user_id ?: auth()->guard('user')->id();

            if ($participantUserId) {
                $participants['users'] = [$participantUserId];
            }
        }

        if (! request()->filled('lead_id')) {
            $leadId = $activity->leads()->value('leads.id');

            if ($leadId) {
                request()->merge(['lead_id' => $leadId]);
            }
        }

        request()->merge([
            'participants' => $participants,
            'type'         => 'meeting',
        ]);

        $this->ensureCurrentUserParticipant();
    }

    /**
     * Move linked leads into the Meeting stage after a call becomes a meeting.
     */
    protected function moveLinkedLeadsToMeetingStage($activity): void
    {
        $activity->loadMissing(['leads.pipeline.stages', 'leads.stage']);

        foreach ($activity->leads as $lead) {
            abort_unless($this->sourceAccessService->canEditLead($lead), 403);

            $meetingStage = $lead->pipeline?->stages
                ->firstWhere('code', 'meeting');

            if (
                ! $meetingStage
                || (int) $lead->lead_pipeline_stage_id === (int) $meetingStage->id
            ) {
                continue;
            }

            Event::dispatch('lead.update.before', $lead->id);

            $updatedLead = $this->leadRepository->update([
                'entity_type'            => 'leads',
                'lead_pipeline_stage_id' => $meetingStage->id,
            ], $lead->id, ['lead_pipeline_stage_id']);

            Event::dispatch('lead.update.after', $updatedLead);
        }
    }

    /**
     * Move linked leads out of SDR queues for admin review after an SDR ends them.
     */
    protected function markLinkedLeadsEnded($activity, string $comment): void
    {
        if ($comment === '') {
            return;
        }

        $activity->loadMissing('leads');

        foreach ($activity->leads as $lead) {
            abort_unless($this->sourceAccessService->canEditLead($lead), 403);

            Event::dispatch('lead.update.before', $lead->id);

            $updatedLead = $this->leadRepository->update([
                'entity_type'                  => 'leads',
                'lead_disqualification_reason' => 'ended',
                'lead_disqualification_comment'=> $comment,
                'lead_disqualified_at'         => Carbon::now(),
                'next_followup_date'           => null,
                'followup_notes'               => $comment,
            ], $lead->id);

            Event::dispatch('lead.update.after', $updatedLead);
        }
    }

    /**
     * Fill backend-only meeting fields for stage movement flow.
     */
    protected function prepareMeetingActivityData(array $data): array
    {
        if (($data['type'] ?? null) !== 'meeting' || ! empty($data['title'])) {
            return $data;
        }

        $lead = ! empty($data['lead_id'])
            ? $this->leadRepository->find($data['lead_id'])
            : null;

        $data['title'] = 'Meeting'.($lead?->title ? ' - '.$lead->title : '');

        return $data;
    }

    /**
     * Check if at least one user or person participant was selected.
     */
    protected function hasActivityParticipants(array $participants): bool
    {
        foreach (['users', 'persons'] as $type) {
            foreach ($participants[$type] ?? [] as $participantId) {
                if (! empty($participantId)) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function meetingConflictParticipants(): array
    {
        $participants = (array) request('participants', []);

        $userIds = collect($participants['users'] ?? [])
            ->filter(fn ($id) => filled($id))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        if (request()->filled('assigned_user_id')) {
            $userIds->push((int) request('assigned_user_id'));
        }

        $personIds = collect($participants['persons'] ?? [])
            ->filter(fn ($id) => filled($id))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();

        return [
            'users'   => $userIds->unique()->values()->all(),
            'persons' => $personIds->unique()->values()->all(),
        ];
    }

    protected function validateMeetingDuration(): void
    {
        if (! request()->filled('schedule_from') || ! request()->filled('schedule_to')) {
            return;
        }

        $scheduleFrom = Carbon::parse(request('schedule_from'));
        $scheduleTo = Carbon::parse(request('schedule_to'));

        if ((int) $scheduleFrom->diffInMinutes($scheduleTo, true) <= 1440) {
            return;
        }

        throw ValidationException::withMessages([
            'schedule_to' => ['Meeting duration cannot exceed 24 hours.'],
        ]);
    }

    /**
     * Creator must always be part of a meeting so it appears on their side too.
     */
    protected function ensureCurrentUserParticipant(): void
    {
        if (! in_array(request('type'), ['meeting'], true) && ! request('stage_meeting')) {
            return;
        }

        if ($this->isCallingRoleStageMeetingRequest()) {
            return;
        }

        $participants = (array) request('participants', []);
        $participants['users'] = array_values(array_unique(array_filter([
            ...(array) ($participants['users'] ?? []),
            auth()->guard('user')->id(),
        ])));

        request()->merge(['participants' => $participants]);
    }

    protected function isCallingRoleStageMeetingRequest(): bool
    {
        $sourceAccessService = app(\Webkul\Lead\Services\SourceAccessService::class);

        return request('stage_meeting')
            && (
                $sourceAccessService->isBdeUser()
                || $sourceAccessService->isSdrUser()
                || $sourceAccessService->isLgeUser()
                || $sourceAccessService->isDeDataScraperUser()
            );
    }

    protected function activityOwnerIdForCreate(): int
    {
        if ($this->isCallingRoleStageMeetingRequest()) {
            return (int) request('assigned_user_id');
        }

        return (int) auth()->guard('user')->id();
    }

    protected function isActiveMeetingOwnerId(int $userId): bool
    {
        return app(\Webkul\Lead\Services\MeetingHandoffService::class)
            ->isActiveMeetingOwnerId($userId);
    }

    protected function canModifyActivity($activity): bool
    {
        $user = auth()->guard('user')->user();

        if (! $user) {
            return false;
        }

        if ($this->sourceAccessService->isAdmin($user)) {
            return true;
        }

        return (int) $activity->user_id === (int) $user->id;
    }

    protected function canModifyRequestedLead(mixed $leadId): bool
    {
        if (! filled($leadId)) {
            return true;
        }

        $lead = $this->leadRepository->find((int) $leadId);

        return $lead && $this->sourceAccessService->canEditLead($lead);
    }

    /**
     * Download file from storage.
     */
    public function download(int $id): StreamedResponse
    {
        try {
            $file = $this->fileRepository->findOrFail($id);

            $file->loadMissing('activity');

            abort_unless($file->activity && $this->canModifyActivity($file->activity), 403);

            return Storage::download($file->path);
        } catch (\Exception $exception) {
            abort(404);
        }
    }

    /*
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        $activity = $this->activityRepository->findOrFail($id);

        abort_unless($this->canModifyActivity($activity), 403);

        try {
            Event::dispatch('activity.delete.before', $id);

            $activity?->delete($id);

            Event::dispatch('activity.delete.after', $id);

            return response()->json([
                'message' => trans('admin::app.activities.destroy-success'),
            ], 200);
        } catch (\Exception $exception) {
            return response()->json([
                'message' => trans('admin::app.activities.destroy-failed'),
            ], 400);
        }
    }

    /**
     * Mass Delete the specified resources.
     */
    public function massDestroy(MassDestroyRequest $massDestroyRequest): JsonResponse
    {
        $activities = $this->activityRepository->findWhereIn('id', $massDestroyRequest->input('indices'));

        try {
            foreach ($activities as $activity) {
                if (! $this->canModifyActivity($activity)) {
                    abort(403);
                }

                Event::dispatch('activity.delete.before', $activity->id);

                $this->activityRepository->delete($activity->id);

                Event::dispatch('activity.delete.after', $activity->id);
            }

            return response()->json([
                'message' => trans('admin::app.activities.mass-destroy-success'),
            ]);
        } catch (\Exception $exception) {
            return response()->json([
                'message' => trans('admin::app.activities.mass-delete-failed'),
            ], 400);
        }
    }
}
