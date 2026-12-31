<?php

namespace Webkul\Lead\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Models\JobApplicationFollowUp;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\Lead\Repositories\JobApplicationRepository;
use Webkul\User\Models\User;

class JobApplicationService
{
    public function __construct(
        protected JobApplicationRepository $applications,
        protected ActivityRepository $activities,
        protected DeveloperJobActivityService $developerActivities,
    ) {}

    public function create(array $data, int $creatorId): JobApplication
    {
        return DB::transaction(function () use ($data, $creatorId) {
            $followUpMode = $data['follow_up_mode'] ?? 'auto';
            $manualFollowUpAt = $data['next_follow_up_at'] ?? null;
            unset($data['follow_up_mode'], $data['next_follow_up_at']);
            $application = $this->applications->create($data + [
                'creator_id' => $creatorId,
                'bucket' => 'follow_up',
                'follow_up_mode' => $followUpMode,
                'follow_up_attempt' => 0,
            ]);
            $firstFollowUpAt = $followUpMode === 'manual' ? $manualFollowUpAt : now()->addDays(JobApplication::AUTOMATIC_FOLLOW_UP_INTERVALS[1]);
            $this->scheduleFollowUp($application, 1, $firstFollowUpAt, $creatorId);
            $application->save();
            $this->audit($application, 'Job application created', ['bucket' => null], [
                'bucket' => 'follow_up',
                'follow_up_mode' => $followUpMode,
                'first_follow_up_at' => $firstFollowUpAt instanceof \DateTimeInterface ? $firstFollowUpAt->format(DATE_ATOM) : \Illuminate\Support\Carbon::parse($firstFollowUpAt)->toIso8601String(),
            ]);

            return $application;
        });
    }

    public function update(JobApplication $application, array $data): JobApplication
    {
        return DB::transaction(function () use ($application, $data) {
            $application = JobApplication::query()->lockForUpdate()->findOrFail($application->id);
            $oldBucket = $application->bucket;
            $oldAssigned = $application->assigned_user_id;
            $application->fill($data);
            $changedFields = [];
            foreach ($application->getDirty() as $field => $newValue) {
                if ($field === 'updated_at') {
                    continue;
                }
                $changedFields[$field] = ['old' => $application->getOriginal($field), 'new' => $newValue];
            }
            $application->save();

            if (array_diff_key($changedFields, array_flip(['bucket', 'assigned_user_id']))) {
                $this->audit($application, 'Job application details updated', ['fields' => array_map(fn ($change) => $change['old'], $changedFields)], ['fields' => array_map(fn ($change) => $change['new'], $changedFields)]);
            }

            if ($oldBucket !== $application->bucket) {
                $this->audit($application, 'Job application bucket changed', ['bucket' => $oldBucket], ['bucket' => $application->bucket]);
            }
            if ($oldAssigned !== $application->assigned_user_id) {
                $this->audit($application, 'Job application assignment changed', ['assigned_user_id' => $oldAssigned], ['assigned_user_id' => $application->assigned_user_id]);
            }

            return $application->fresh(['creator', 'assignedUser']);
        });
    }

    /**
     * Apply a hiring-bucket transition and its bucket-specific data atomically.
     * Follow-up intervals are independent of Sales Lead automation.
     */
    public function transition(JobApplication $application, string $bucket, array $data, User $actor): JobApplication
    {
        return DB::transaction(function () use ($application, $bucket, $data, $actor) {
            $application = JobApplication::query()->lockForUpdate()->findOrFail($application->id);
            $oldBucket = $application->bucket;

            if ($oldBucket === $bucket && $bucket !== 'follow_up') {
                throw ValidationException::withMessages(['bucket' => 'This application is already in that bucket.']);
            }

            $activity = null;

            if ($bucket === 'interview' || $bucket === 'assessment') {
                $activityData = [
                    'type' => $bucket,
                    'title' => $data['activity_title'],
                    'assigned_developer_id' => (int) $data['assigned_developer_id'],
                    'instructions' => $data['instructions'] ?? null,
                ];

                if ($bucket === 'interview') {
                    $activityData += [
                        'scheduled_start' => $data['scheduled_start'],
                        'scheduled_end' => $data['scheduled_end'],
                        'meeting_location' => $data['meeting_location'] ?? null,
                        'meeting_url' => $data['meeting_url'] ?? null,
                    ];
                } else {
                    $activityData += [
                        'assessment_url' => $data['assessment_url'],
                        'deadline' => $data['deadline'],
                    ];
                }

                $activity = $this->developerActivities->create($application, $activityData, $actor);
            }

            $old = ['bucket' => $oldBucket];
            $application->bucket = $bucket;

            if ($bucket === 'follow_up') {
                $mode = $data['follow_up_mode'] ?? 'auto';
                $application->follow_up_mode = $mode;
                $application->follow_up_attempt = 0;
                $application->next_follow_up_at = null;
                $application->closed_at = null;

                JobApplicationFollowUp::query()
                    ->where('job_application_id', $application->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled', 'updated_at' => now()]);

                if ($mode === 'auto') {
                    $this->scheduleFollowUp($application, 1, now()->addDays(JobApplication::AUTOMATIC_FOLLOW_UP_INTERVALS[1]), $actor->id);
                } elseif ($mode === 'manual') {
                    $this->scheduleFollowUp($application, 1, $data['next_follow_up_at'], $actor->id);
                }
            } elseif ($bucket === 'won') {
                $application->offer_salary = $data['offer_salary'] ?? null;
                $application->offer_currency = $data['offer_currency'] ?? null;
                $application->offer_date = $data['offer_date'] ?? null;
                $application->expected_joining_date = $data['expected_joining_date'] ?? null;
                $application->closed_at = now();
                $application->next_follow_up_at = null;
            } elseif ($bucket === 'lost') {
                $application->loss_reason = $data['loss_reason'];
                $application->loss_notes = $data['loss_notes'] ?? null;
                $application->closed_at = now();
                $application->next_follow_up_at = null;
            } else {
                $application->closed_at = null;
                $application->next_follow_up_at = null;
            }

            if ($bucket !== 'follow_up') {
                JobApplicationFollowUp::query()
                    ->where('job_application_id', $application->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled', 'updated_at' => now()]);
            }

            $application->save();
            $this->audit(
                $application,
                'Job application bucket changed',
                $old,
                ['bucket' => $bucket, 'details' => $this->transitionAuditDetails($bucket, $data, $activity)]
            );

            return $application->fresh(['creator', 'assignedUser', 'followUps', 'developerActivities.developer']);
        });
    }

    public function completeFollowUp(JobApplicationFollowUp $followUp, array $data, User $actor): JobApplicationFollowUp
    {
        return DB::transaction(function () use ($followUp, $data, $actor) {
            // Lock in the same order as bucket transitions and recheck visibility
            // after acquiring the application lock.
            $application = $this->applications->query($actor)->lockForUpdate()->findOrFail($followUp->job_application_id);
            $followUp = $application->followUps()->lockForUpdate()->findOrFail($followUp->id);

            abort_unless(
                $application->bucket === 'follow_up'
                && $followUp->status === 'pending'
                && (int) $followUp->attempt_number === (int) $application->follow_up_attempt + 1,
                409,
                'This follow-up is no longer pending.'
            );

            $manualNext = $data['next_follow_up_at'] ?? null;
            if ($manualNext && $application->follow_up_mode !== 'manual') {
                throw ValidationException::withMessages(['next_follow_up_at' => 'A custom next date is only available in manual follow-up mode.']);
            }
            if ($manualNext && (int) $followUp->attempt_number >= JobApplication::MAX_FOLLOW_UP_ATTEMPTS) {
                throw ValidationException::withMessages(['next_follow_up_at' => 'The maximum number of follow-up attempts has been reached.']);
            }

            $followUp->status = 'completed';
            $followUp->notes = $data['notes'] ?? null;
            $followUp->completed_by = $actor->id;
            $followUp->completed_at = now();
            $followUp->save();

            $application->follow_up_attempt = (int) $followUp->attempt_number;

            $intervals = JobApplication::AUTOMATIC_FOLLOW_UP_INTERVALS;
            $nextAttempt = (int) $followUp->attempt_number + 1;

            if ($application->follow_up_mode === 'auto' && isset($intervals[$nextAttempt])) {
                $this->scheduleFollowUp($application, $nextAttempt, now()->addDays($intervals[$nextAttempt]), $actor->id);
            } elseif ($application->follow_up_mode === 'manual' && $manualNext) {
                $this->scheduleFollowUp($application, $nextAttempt, $manualNext, $actor->id);
            } else {
                $application->next_follow_up_at = null;
            }

            $application->save();
            $this->audit($application, 'Job application follow-up completed', [
                'attempt' => $followUp->attempt_number,
                'scheduled_at' => $followUp->scheduled_at?->toIso8601String(),
            ], [
                'notes' => $followUp->notes,
                'next_follow_up_at' => $application->next_follow_up_at?->toIso8601String(),
            ]);

            return $followUp->fresh(['creator', 'completer', 'application' => fn ($query) => $query->withPendingFollowUpId()]);
        });
    }

    protected function scheduleFollowUp(JobApplication $application, int $attempt, $scheduledAt, int $actorId): JobApplicationFollowUp
    {
        $followUp = JobApplicationFollowUp::query()->create([
            'job_application_id' => $application->id,
            'attempt_number' => $attempt,
            'scheduled_at' => $scheduledAt,
            'status' => 'pending',
            'created_by' => $actorId,
        ]);

        $application->next_follow_up_at = $scheduledAt;

        return $followUp;
    }

    protected function transitionAuditDetails(string $bucket, array $data, ?DeveloperJobActivity $activity): array
    {
        return match ($bucket) {
            'follow_up' => [
                'mode' => $data['follow_up_mode'] ?? 'auto',
                'first_due_at' => $data['next_follow_up_at'] ?? now()->addDays(JobApplication::AUTOMATIC_FOLLOW_UP_INTERVALS[1])->toIso8601String(),
            ],
            'interview', 'assessment' => [
                'developer_activity_id' => $activity?->id,
                'activity_type' => $bucket,
                'assigned_developer_id' => $activity?->assigned_developer_id,
            ],
            'won' => [
                'offer_salary' => $data['offer_salary'] ?? null,
                'offer_currency' => $data['offer_currency'] ?? null,
                'offer_date' => $data['offer_date'] ?? null,
                'expected_joining_date' => $data['expected_joining_date'] ?? null,
            ],
            'lost' => [
                'loss_reason' => $data['loss_reason'] ?? null,
                'loss_notes' => $data['loss_notes'] ?? null,
            ],
            default => [],
        };
    }

    protected function audit(JobApplication $application, string $title, array $old, array $new): void
    {
        $activity = $this->activities->create([
            'type' => 'system',
            'title' => $title,
            'additional' => json_encode(['old' => $old, 'new' => $new]),
            'is_done' => true,
            'user_id' => auth()->id(),
        ]);
        $application->activities()->attach($activity->id);
    }
}
