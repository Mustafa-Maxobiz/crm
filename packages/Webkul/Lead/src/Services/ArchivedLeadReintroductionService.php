<?php

namespace Webkul\Lead\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Services\SourceAccessService;

class ArchivedLeadReintroductionService
{
    /** @var array<string, bool> */
    protected array $ownerStageAccess = [];
    public function __construct(
        protected FollowupScheduleService $scheduleService,
        protected ActivityRepository $activityRepository,
        protected SourceAccessService $sourceAccessService,
    ) {}

    public function eligibleQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $cutoff = now()->subDays($this->scheduleService->reintroductionAfterDays());

        return Lead::query()->withoutGlobalScope('active')
            ->whereNull('leads.deleted_at')
            ->whereNull('leads.closed_at')
            ->whereNull('leads.lead_disqualification_reason')
            ->whereNotNull('leads.archived_at')
            ->where('leads.archived_at', '<=', $cutoff)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('lead_pipeline_stages as current_stage')
                    ->whereColumn('current_stage.id', 'leads.lead_pipeline_stage_id')
                    ->whereIn('current_stage.code', ['won', 'lost']);
            })
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('lead_pipeline_stages as reintro_stage')
                    ->whereColumn('reintro_stage.lead_pipeline_id', 'leads.lead_pipeline_id')
                    ->where('reintro_stage.code', 'new');
            });
    }

    /** Returns reintroduced, skipped, or dry_run. */
    public function reintroduce(int $leadId, bool $dryRun = false): string
    {
        if (! $this->scheduleService->automaticReintroductionEnabled()) {
            return 'skipped';
        }

        if ($dryRun) {
            return $this->eligibleQuery()->whereKey($leadId)->exists() ? 'dry_run' : 'skipped';
        }

        return DB::transaction(function () use ($leadId) {
            $lead = Lead::query()->withoutGlobalScope('active')->whereKey($leadId)->lockForUpdate()->first();
            if (! $lead || $lead->deleted_at || $lead->closed_at || $lead->lead_disqualification_reason || ! $lead->archived_at) {
                return 'skipped';
            }

            $previousArchive = $lead->archived_at;
            if ($previousArchive->gt(now()->subDays($this->scheduleService->reintroductionAfterDays()))) {
                return 'skipped';
            }

            $previousStageRecord = DB::table('lead_pipeline_stages')
                ->where('id', $lead->lead_pipeline_stage_id)
                ->first(['code', 'name']);
            if (in_array($previousStageRecord?->code, ['won', 'lost'], true)) {
                return 'skipped';
            }

            $stage = DB::table('lead_pipeline_stages')
                ->where('lead_pipeline_id', $lead->lead_pipeline_id)->where('code', 'new')->first();
            if (! $stage) {
                return 'skipped';
            }

            $previousStage = $lead->lead_pipeline_stage_id;
            $now = now();
            $lead->forceFill([
                'archived_at' => null,
                'lead_pipeline_stage_id' => $stage->id,
                'archive_attempt_baseline' => (int) ($lead->followup_count ?? 0),
                'archive_days_baseline_at' => $now,
                'next_followup_date' => null,
                'followup_rule_group_id' => null,
            ])->save();

            $followupUnavailableReason = $this->scheduleService->scheduleReintroducedLead($lead);
            $operation = 'automatic_reintroduction';
            $activity = $this->activityRepository->create([
                'type' => 'system',
                'title' => trans('admin::app.activities.updated', ['attribute' => 'Automatic Lead Reintroduction']),
                'is_done' => 1,
                'user_id' => null,
                'additional' => json_encode([
                    'attribute' => 'Automatic Lead Reintroduction',
                    'operation' => $operation,
                    'old' => ['value' => (int) $previousStage, 'label' => $previousStageRecord?->name ?: 'Stage '.$previousStage],
                    'new' => ['value' => (int) $stage->id, 'label' => $stage->name ?: 'New'],
                    'previous_stage_id' => (int) $previousStage,
                    'new_stage_id' => (int) $stage->id,
                    'previous_archived_at' => $previousArchive->toDateTimeString(),
                    'reintroduced_at' => $now->toDateTimeString(),
                    'follow_up_schedule' => $followupUnavailableReason
                        ? ['status' => 'unavailable', 'reason' => $followupUnavailableReason]
                        : ['status' => 'scheduled'],
                ], JSON_THROW_ON_ERROR),
            ]);
            $lead->activities()->attach($activity->id);

            $context = [
                'operation' => 'automatic_reintroduction', 'lead_id' => (int) $lead->id,
                'previous_archived_at' => $previousArchive->toDateTimeString(),
                'previous_stage_id' => (int) $previousStage, 'target_stage_id' => (int) $stage->id,
                'reintroduced_at' => $now->toDateTimeString(),
            ];
            DB::afterCommit(fn () => Log::info('Lead automatically reintroduced from archive.', $context));

            $accessKey = $lead->user_id.':'.$stage->id;
            $ownerCanAccessNew = $this->ownerStageAccess[$accessKey]
                ??= $this->sourceAccessService->ownerCanAccessStage((int) $lead->user_id, (int) $stage->id);
            $ownerActive = DB::table('users')->where('id', $lead->user_id)->where('status', 1)->exists();
            if (! $ownerCanAccessNew || ! $ownerActive) {
                DB::afterCommit(fn () => Log::warning('Reintroduced lead owner may not have access to the target stage.', [
                    'operation' => $operation, 'lead_id' => (int) $lead->id,
                    'owner_id' => (int) $lead->user_id, 'target_stage_id' => (int) $stage->id,
                    'owner_active' => $ownerActive,
                ]));
            }

            return 'reintroduced';
        }, 3);
    }

}
