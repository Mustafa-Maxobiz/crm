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
            unset($data['follow_up_mode'], $data['next_follow_up_at']);
            $this->assertSelectableJobSource($data, $creatorId);
            $data = app(JobIdentifierService::class)->forNewApplication($data);
            try {
                $application = $this->applications->create($data + [
                    'creator_id' => $creatorId,
                    'bucket' => 'new_application',
                    'follow_up_mode' => null,
                    'follow_up_attempt' => 0,
                    'next_follow_up_at' => null,
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
                if (! str_contains($exception->getMessage(), 'job_applications_job_id_unique')) {
                    throw $exception;
                }
                throw ValidationException::withMessages(['external_job_id' => 'This Job ID already exists for this source and developer.']);
            }
            $this->audit($application, 'Job application created', ['bucket' => null], [
                'bucket' => 'new_application',
            ]);

            return $application;
        });
    }

    public function archiveExpiredNewApplications(int $months = 1, bool $dryRun = false): int
    {
        $cutoff = now()->subMonthsNoOverflow(max(1, $months));
        $archived = 0;

        JobApplication::query()
            ->where('bucket', 'new_application')
            ->whereNull('archived_at')
            ->whereNull('closed_at')
            ->where('updated_at', '<=', $cutoff)
            ->chunkById(200, function ($applications) use (&$archived, $months, $cutoff, $dryRun) {
                foreach ($applications as $application) {
                    $eligible = DB::transaction(function () use ($application, $months, $cutoff, $dryRun) {
                        $locked = JobApplication::query()->lockForUpdate()->find($application->id);
                        if (! $locked || $locked->bucket !== 'new_application' || $locked->archived_at || $locked->closed_at
                            || $locked->updated_at?->gt($cutoff)) {
                            return false;
                        }
                        // All job writers lock the parent first. Recheck related
                        // activity and pending work under that same lock.
                        if (JobApplication::query()->whereKey($locked->id)
                            ->whereRaw(RecordRecency::jobs().' > ?', [$cutoff->toDateTimeString()])->exists()
                            || $locked->followUps()->where('status', 'pending')->exists()
                            || $locked->developerActivities()->whereIn('status', ['scheduled', 'in_progress'])->exists()) {
                            return false;
                        }
                        if (! $dryRun) {
                            $locked->forceFill(['archived_at' => now()])->save();
                            $this->audit(
                                $locked,
                                'Job application archived after '.$months.' month(s) of inactivity in New Application',
                                ['archived_at' => null],
                                ['archived_at' => $locked->archived_at?->toIso8601String()]
                            );
                        }
                        return true;
                    }, 3);
                    $archived += (int) $eligible;
                }
            });

        return $archived;
    }

    public function restoreArchivedApplication(int $id, User $actor): bool
    {
        return DB::transaction(function () use ($id, $actor) {
            $application = $this->applications->archivedQuery($actor)->lockForUpdate()->find($id);
            if (! $application) {
                return false;
            }
            $old = $application->archived_at?->toIso8601String();
            $application->forceFill(['archived_at' => null, 'updated_at' => now()])->save();
            $this->audit($application, 'Job application restored from archive', ['archived_at' => $old], ['archived_at' => null]);
            return true;
        }, 3);
    }

    public function update(JobApplication $application, array $data, ?User $actor = null): JobApplication
    {
        return DB::transaction(function () use ($application, $data, $actor) {
            $application = ($actor ? $this->applications->query($actor) : JobApplication::query()->active())->lockForUpdate()->findOrFail($application->id);
            if ($actor) {
                $this->assertSelectableJobSource($data, (int) $actor->id, $application->job_source_id);
                if (isset($data['assigned_user_id'])) {
                    abort_unless(app(JobApplicationAccessService::class)->canAssignTo((int) $data['assigned_user_id'], $actor)
                        && User::query()->whereKey($data['assigned_user_id'])->where('status', 1)->exists(), 403);
                }
            }
            $oldBucket = $application->bucket;
            $oldAssigned = $application->assigned_user_id;
            unset($data['job_id'], $data['external_job_id']);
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
            $application = $this->applications->query($actor)->lockForUpdate()->findOrFail($application->id);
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
            } elseif ($bucket === 'new_application') {
                $application->follow_up_mode = null;
                $application->closed_at = null;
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

    protected function assertSelectableJobSource(array $data, int $actorId, ?int $selectedId = null): void
    {
        if (empty($data['job_source_id'])) {
            return;
        }

        $source = app(\Webkul\Lead\Repositories\JobSourceRepository::class)
            ->applySelectable(\Webkul\Lead\Models\JobSource::query(), $actorId, $selectedId)
            ->lockForUpdate()->find($data['job_source_id']);
        if (! $source) {
            throw ValidationException::withMessages(['job_source_id' => 'Select an available job source.']);
        }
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
