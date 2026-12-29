<?php

namespace Webkul\Lead\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Contracts\Lead;
use Webkul\Lead\Repositories\StageRepository;

class FollowupScheduleService
{
    protected ?int $cachedArchiveAfterAttempts = null;
    protected ?int $cachedArchiveAfterDays = null;
    protected ?int $cachedReintroductionAfterDays = null;
    protected ?bool $cachedReintroductionEnabled = null;
    public const DEFAULT_ARCHIVE_AFTER_ATTEMPTS = 5;

    public const DEFAULT_ARCHIVE_AFTER_DAYS = 30;

    public const DEFAULT_REINTRODUCTION_AFTER_DAYS = 30;

    public function automaticReintroductionEnabled(): bool
    {
        if ($this->cachedReintroductionEnabled !== null) {
            return $this->cachedReintroductionEnabled;
        }

        return $this->cachedReintroductionEnabled = filter_var(core()->getConfigData('general.settings.followup_schedule.automatic_reintroduction_enabled') ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public function reintroductionAfterDays(): int
    {
        if ($this->cachedReintroductionAfterDays !== null) {
            return $this->cachedReintroductionAfterDays;
        }

        $value = core()->getConfigData('general.settings.followup_schedule.reintroduction_after_days');
        return $this->cachedReintroductionAfterDays ??= max(1, is_numeric($value) ? (int) $value : self::DEFAULT_REINTRODUCTION_AFTER_DAYS);
    }

    public const UNITS = ['minutes', 'hours', 'days', 'weeks', 'months'];

    public const DEFAULT_STEPS = [
        ['value' => 4, 'unit' => 'hours', 'frequency' => 2],
        ['value' => 24, 'unit' => 'hours', 'frequency' => 7],
        ['value' => 7, 'unit' => 'days', 'frequency' => 4],
    ];

    public function __construct(
        protected StageRepository $stageRepository,
        protected FollowupRuleService $followupRuleService,
    ) {}

    public function isEnabled(): bool
    {
        $value = core()->getConfigData('general.settings.followup_schedule.enabled');

        if ($value === null || $value === '') {
            return true;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function archiveAfterAttempts(): int
    {
        if ($this->cachedArchiveAfterAttempts !== null) {
            return $this->cachedArchiveAfterAttempts;
        }

        $value = core()->getConfigData('general.settings.followup_schedule.archive_after_attempts');
        return $this->cachedArchiveAfterAttempts ??= max(1, is_numeric($value) ? (int) $value : self::DEFAULT_ARCHIVE_AFTER_ATTEMPTS);
    }

    public function archiveAfterDays(): int
    {
        if ($this->cachedArchiveAfterDays !== null) {
            return $this->cachedArchiveAfterDays;
        }

        $value = core()->getConfigData('general.settings.followup_schedule.archive_after_days');
        return $this->cachedArchiveAfterDays ??= max(1, is_numeric($value) ? (int) $value : self::DEFAULT_ARCHIVE_AFTER_DAYS);
    }

    public function currentCycleCompletedAttempts(Lead $lead): int
    {
        return max(0, (int) ($lead->followup_count ?? 0) - (int) ($lead->archive_attempt_baseline ?? 0));
    }

    public function currentCycleStartedAt(Lead $lead): Carbon
    {
        return Carbon::parse($lead->archive_days_baseline_at ?: $lead->created_at ?: now());
    }

    public function currentCycleAgeDays(Lead $lead, ?Carbon $at = null): int
    {
        return (int) $this->currentCycleStartedAt($lead)->diffInDays($at ?: Carbon::now(), false);
    }

    /** Resolve archive policy for a lead; null overrides inherit global limits. */
    public function effectiveArchiveLimits(Lead $lead): array
    {
        $attemptOverride = $lead->archive_after_attempts_override;
        $daysOverride = $lead->archive_after_days_override;

        return [
            'attempts' => $attemptOverride !== null ? (int) $attemptOverride : $this->archiveAfterAttempts(),
            'days' => $daysOverride !== null ? (int) $daysOverride : $this->archiveAfterDays(),
            'attempts_source' => $attemptOverride !== null ? 'custom' : 'default',
            'days_source' => $daysOverride !== null ? 'custom' : 'default',
            'custom' => $attemptOverride !== null || $daysOverride !== null,
        ];
    }

    public function hasCustomArchiveLimits(Lead $lead): bool
    {
        return $lead->archive_after_attempts_override !== null
            || $lead->archive_after_days_override !== null;
    }

    /** Archive when either the completed-attempt limit or the lead-age limit is reached. */
    public function archiveIfLimitReached(Lead $lead): bool
    {
        return DB::transaction(function () use ($lead): bool {
            $current = $lead->newQuery()->withoutGlobalScope('active')->whereKey($lead->getKey())->lockForUpdate()->first();
            if (! $current || $current->archived_at || $current->deleted_at || $current->closed_at || $current->lead_disqualification_reason) {
                return false;
            }

            $stageCode = DB::table('lead_pipeline_stages')->where('id', $current->lead_pipeline_stage_id)->value('code');
            if ($stageCode !== 'follow-up') {
                return false;
            }

            $limits = $this->effectiveArchiveLimits($current);
            if ($this->currentCycleCompletedAttempts($current) < $limits['attempts']
                && $this->currentCycleAgeDays($current) < $limits['days']) {
                return false;
            }

            $archivedAt = Carbon::now();
            $current->forceFill(['archived_at' => $archivedAt, 'next_followup_date' => null])->save();
            $this->syncAttributeValue($current, null);
            $lead->setAttribute('archived_at', $archivedAt);
            $lead->setAttribute('next_followup_date', null);

            return true;
        }, 3);
    }

    /**
     * Normalize and return follow-up steps.
     *
     * Each step:
     * - value: interval amount
     * - unit: minutes|hours|days|weeks|months
     * - frequency: how many times this step repeats
     */
    public function steps(): array
    {
        $raw = core()->getConfigData('general.settings.followup_schedule.intervals');

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);

            if (is_array($decoded) && ! empty($decoded)) {
                $steps = $this->normalizeSteps($decoded);

                if (! empty($steps)) {
                    return $steps;
                }
            }
        }

        return $this->legacySteps();
    }

    public function settings(?Lead $lead = null): array
    {
        $rule = null;

        if ($lead?->followup_rule_group_id) {
            $rule = $this->followupRuleService->findActiveRule(
                (int) $lead->followup_rule_group_id
            );
        }

        if (! $rule) {
            $rule = $lead
                ? $this->followupRuleService->resolve($lead)
                : $this->followupRuleService->defaultRule();
        }

        if ($rule && ! empty($rule['steps'])) {
            return [
                'rule_id'             => $rule['id'],
                'rule_name'           => $rule['name'],
                'steps'               => $rule['steps'],
                'max_days'            => $rule['max_days'],
                'exhaustion_behavior' => $rule['exhaustion_behavior'],
            ];
        }

        $steps = $this->steps();

        return [
            'rule_id'             => null,
            'rule_name'           => 'Legacy Global Schedule',
            'steps'               => $steps,
            'max_days'            => $this->calculateMaxDays($steps),
            'exhaustion_behavior' => 'stop',
        ];
    }

    public function scheduleSummary(): string
    {
        $settings = $this->settings();

        $steps = collect($settings['steps'])
            ->map(function (array $step, int $index) {
                return sprintf(
                    '%d) every %d %s × %d',
                    $index + 1,
                    $step['value'],
                    $step['unit'],
                    $step['frequency']
                );
            })
            ->implode(' → ');

        return sprintf(
            '%s. Ends after day %d or when all steps finish.',
            $steps,
            $settings['max_days']
        );
    }

    public function calculateNext(?Lead $lead = null, ?Carbon $from = null, ?int $cycleCompletedAttempts = null): ?Carbon
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $settings = $this->settings($lead);
        $from = ($from ?: Carbon::now())->copy();
        $cycleCompletedAttempts = $cycleCompletedAttempts ?? ($lead ? $this->currentCycleCompletedAttempts($lead) : 0);
        $createdAt = $lead ? $this->currentCycleStartedAt($lead) : $from->copy();

        if ((int) $createdAt->diffInDays($from, false) >= $settings['max_days']) {
            return null;
        }

        $step = $this->stepForCompletedCount(
            $cycleCompletedAttempts,
            $settings['steps'],
            $settings['exhaustion_behavior'] ?? 'stop'
        );

        if (! $step) {
            return null;
        }

        return $this->addInterval($from, $step['value'], $step['unit']);
    }

    public function describeNextPhase(?Lead $lead = null, ?int $cycleCompletedAttempts = null): string
    {
        if (! $this->isEnabled()) {
            return 'Auto follow-up is disabled.';
        }

        $settings = $this->settings($lead);
        $cycleCompletedAttempts = $cycleCompletedAttempts ?? ($lead ? $this->currentCycleCompletedAttempts($lead) : 0);
        $createdAt = $lead ? $this->currentCycleStartedAt($lead) : Carbon::now();

        if ((int) $createdAt->diffInDays(Carbon::now(), false) >= $settings['max_days']) {
            return 'Schedule ended — lead will be marked dead.';
        }

        $resolved = $this->resolveStepPosition(
            $cycleCompletedAttempts,
            $settings['steps'],
            $settings['exhaustion_behavior'] ?? 'stop'
        );

        if (! $resolved) {
            return 'Schedule ended — all follow-up steps completed.';
        }

        return sprintf(
            'Auto%s: step %d (%d of %d) — every %d %s',
            ! empty($settings['rule_name']) ? ' ['.$settings['rule_name'].']' : '',
            $resolved['index'] + 1,
            $resolved['occurrence'],
            $resolved['step']['frequency'],
            $resolved['step']['value'],
            $resolved['step']['unit']
        );
    }

    public function applyNextFollowup(Lead $lead, ?Carbon $manualNext = null, bool $allowAuto = true): Lead
    {
        if ($manualNext) {
            $this->persistNextFollowup($lead, $manualNext);

            return $lead->refresh();
        }

        if (! $allowAuto || ! $this->isEnabled()) {
            if ($allowAuto && ! $this->isEnabled() && $this->hasCustomArchiveLimits($lead)) {
                \Illuminate\Support\Facades\Log::warning('Custom archive override is active while follow-up scheduling is disabled.', [
                    'lead_id' => (int) $lead->getKey(),
                    'reason' => 'Follow-up scheduling is disabled; the lead remains governed by its custom archive limits.',
                ]);
            }

            $this->persistNextFollowup($lead, null);

            return $lead->refresh();
        }

        $next = $this->calculateNext($lead, Carbon::now(), $this->currentCycleCompletedAttempts($lead));

        if (! $next && $this->hasCustomArchiveLimits($lead)) {
            $limits = $this->effectiveArchiveLimits($lead);
            $attemptsReached = $this->currentCycleCompletedAttempts($lead) >= $limits['attempts'];
            $daysReached = $this->currentCycleAgeDays($lead) >= $limits['days'];

            if (! $attemptsReached && ! $daysReached) {
                $settings = $this->settings($lead);
                $steps = $this->normalizeSteps($settings['steps'] ?? []);
                $lastStep = $steps ? $steps[array_key_last($steps)] : null;

                if ($this->isEnabled() && $lastStep) {
                    $next = $this->addInterval(Carbon::now(), $lastStep['value'], $lastStep['unit']);
                } else {
                    $reason = ! $this->isEnabled()
                        ? 'Follow-up scheduling is disabled; custom archive limits remain active.'
                        : 'The selected follow-up group has no valid interval; custom archive limits remain active.';
                    \Illuminate\Support\Facades\Log::warning('Custom archive override has no usable follow-up interval.', [
                        'lead_id' => (int) $lead->getKey(),
                        'reason' => $reason,
                    ]);
                    $this->persistNextFollowup($lead, null);

                    return $lead->refresh();
                }
            }
        }

        if ($next) {
            $settings = $this->settings($lead);

            $lead->newQuery()
                ->whereKey($lead->getKey())
                ->update([
                    'followup_rule_group_id' => $settings['rule_id'] ?? null,
                ]);

            $this->persistNextFollowup($lead, $next);

            return $lead->refresh();
        }

        $this->markLeadDead($lead);

        return $lead->refresh();
    }

    /**
     * Schedule the first follow-up in a newly reintroduced cycle without
     * applying the ordinary exhausted-schedule transition to Lost.
     *
     * Returns null when scheduled, otherwise a stable reason for the audit.
     */
    public function scheduleReintroducedLead(Lead $lead): ?string
    {
        if (! $this->isEnabled()) {
            $this->persistNextFollowup($lead, null);

            return 'follow_up_disabled';
        }

        $settings = $this->settings($lead);
        $next = $this->calculateNext($lead, Carbon::now(), 0);

        if (! $next) {
            $this->persistNextFollowup($lead, null);

            return empty($settings['steps']) ? 'no_follow_up_rule' : 'follow_up_schedule_unavailable';
        }

        $lead->newQuery()->whereKey($lead->getKey())->update([
            'followup_rule_group_id' => $settings['rule_id'] ?? null,
        ]);
        $this->persistNextFollowup($lead, $next);

        return null;
    }

    public function persistNextFollowup(Lead $lead, ?Carbon $nextFollowupDate): void
    {
        $lead->newQuery()
            ->whereKey($lead->getKey())
            ->update([
                'next_followup_date' => $nextFollowupDate,
            ]);

        $this->syncAttributeValue($lead, $nextFollowupDate);
        app(\App\Services\CrmRealtime::class)->lead((int) $lead->id);
    }

    public function markLeadDead(Lead $lead, ?string $reason = null): void
    {
        $maxDays = $this->settings($lead)['max_days'];
        $reason = $reason ?: "Follow-up schedule ended after {$maxDays} days without conversion.";

        $lostStage = $this->stageRepository
            ->findWhere([
                'lead_pipeline_id' => $lead->lead_pipeline_id,
                'code'             => 'lost',
            ])
            ->first();

        $payload = [
            'next_followup_date' => null,
            'closed_at'          => Carbon::now(),
            'lost_reason'        => $lead->lost_reason ?: $reason,
        ];

        if ($lostStage) {
            $payload['lead_pipeline_stage_id'] = $lostStage->id;
        }

        $lead->newQuery()
            ->whereKey($lead->getKey())
            ->update($payload);

        $this->syncAttributeValue($lead, null);
        app(\App\Services\CrmRealtime::class)->lead((int) $lead->id);

        $lead->refresh();
    }

    public function normalizeSteps(array $steps): array
    {
        return collect($steps)
            ->map(function ($step) {
                if (is_numeric($step)) {
                    return [
                        'value'     => max(1, (int) $step),
                        'unit'      => 'hours',
                        'frequency' => 1,
                    ];
                }

                if (! is_array($step)) {
                    return null;
                }

                $unit = strtolower((string) ($step['unit'] ?? 'hours'));

                if (! in_array($unit, self::UNITS, true)) {
                    $unit = 'hours';
                }

                $value = max(1, (int) ($step['value'] ?? 1));
                $frequency = max(1, (int) ($step['frequency'] ?? 1));

                return [
                    'value'     => $value,
                    'unit'      => $unit,
                    'frequency' => $frequency,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function calculateMaxDays(array $steps): int
    {
        $minutes = collect($this->normalizeSteps($steps))->sum(function (array $step) {
            $factor = match ($step['unit']) {
                'minutes' => 1,
                'hours'   => 60,
                'days'    => 1440,
                'weeks'   => 10080,
                'months'  => 43200,
                default   => 60,
            };

            return $step['value'] * $step['frequency'] * $factor;
        });

        return max(1, (int) ceil($minutes / 1440));
    }

    protected function stepForCompletedCount(int $completedCount, array $steps, string $behavior = 'stop'): ?array
    {
        $resolved = $this->resolveStepPosition($completedCount, $steps, $behavior);

        return $resolved['step'] ?? null;
    }

    protected function resolveStepPosition(int $completedCount, array $steps, string $behavior = 'stop'): ?array
    {
        if (empty($steps)) {
            $steps = self::DEFAULT_STEPS;
        }

        $totalOccurrences = collect($steps)->sum(
            fn ($step) => max(1, (int) ($step['frequency'] ?? 1))
        );

        if ($totalOccurrences <= 0) {
            return null;
        }

        if ($completedCount >= $totalOccurrences) {
            if ($behavior === 'restart') {
                $completedCount %= $totalOccurrences;
            } elseif ($behavior === 'repeat_last') {
                $index = array_key_last($steps);
                $step = $steps[$index];

                return [
                    'index'      => $index,
                    'occurrence' => max(1, (int) $step['frequency']),
                    'step'       => $step,
                ];
            } else {
                return null;
            }
        }

        $cursor = 0;

        foreach ($steps as $index => $step) {
            $frequency = max(1, (int) $step['frequency']);

            if ($completedCount < $cursor + $frequency) {
                return [
                    'index'      => $index,
                    'occurrence' => ($completedCount - $cursor) + 1,
                    'step'       => $step,
                ];
            }

            $cursor += $frequency;
        }

        return null;
    }

    protected function addInterval(Carbon $from, int $value, string $unit): Carbon
    {
        $date = $from->copy();

        return match ($unit) {
            'minutes' => $date->addMinutes($value),
            'hours'   => $date->addHours($value),
            'days'    => $date->addDays($value),
            'weeks'   => $date->addWeeks($value),
            'months'  => $date->addMonthsNoOverflow($value),
            default   => $date->addHours($value),
        };
    }

    protected function legacySteps(): array
    {
        $rawIntervals = core()->getConfigData('general.settings.followup_schedule.intervals');

        if (is_string($rawIntervals) && $rawIntervals !== '') {
            $decoded = json_decode($rawIntervals, true);

            if (is_array($decoded) && ! empty($decoded) && is_numeric($decoded[0] ?? null)) {
                return $this->normalizeSteps($decoded);
            }
        }

        $first = $this->configInt('first_followup_hours', 0)
            ?: $this->configInt('first_interval_hours', 4);

        $frequencyHours = $this->configInt('frequency_hours', 0)
            ?: $this->configInt('daily_interval_hours', 24);

        $second = $this->configInt('second_interval_hours', $first);

        return [
            ['value' => max(1, $first), 'unit' => 'hours', 'frequency' => 1],
            ['value' => max(1, $second), 'unit' => 'hours', 'frequency' => 1],
            ['value' => max(1, $frequencyHours), 'unit' => 'hours', 'frequency' => 1],
        ];
    }

    protected function syncAttributeValue(Lead $lead, ?Carbon $nextFollowupDate): void
    {
        $followupAttribute = DB::table('attributes')
            ->where('entity_type', 'leads')
            ->where('code', 'next_followup_date')
            ->first();

        if (! $followupAttribute) {
            return;
        }

        DB::table('attribute_values')->updateOrInsert(
            [
                'entity_type'  => 'leads',
                'entity_id'    => $lead->getKey(),
                'attribute_id' => $followupAttribute->id,
            ],
            [
                'datetime_value' => $nextFollowupDate,
                'unique_id'      => $lead->getKey().'|'.$followupAttribute->id,
            ]
        );
    }

    protected function configInt(string $name, int $default): int
    {
        $value = core()->getConfigData('general.settings.followup_schedule.'.$name);

        if ($value === null || $value === '' || ! is_numeric($value)) {
            return $default;
        }

        return max(0, (int) $value);
    }
}
