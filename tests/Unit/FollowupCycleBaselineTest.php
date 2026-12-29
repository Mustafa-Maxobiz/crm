<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Tests\TestCase;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\StageRepository;
use Webkul\Lead\Services\FollowupRuleService;
use Webkul\Lead\Services\FollowupScheduleService;
use Webkul\Lead\Services\ArchivedLeadReintroductionService;
use Webkul\Lead\Services\SourceAccessService;
use Webkul\User\Models\Role;

class FollowupCycleBaselineTest extends TestCase
{
    public function test_lifetime_followup_count_is_converted_to_current_cycle_attempts(): void
    {
        $service = new FollowupScheduleService(
            $this->createMock(StageRepository::class),
            $this->createMock(FollowupRuleService::class),
        );
        $lead = (new Lead)->forceFill(['followup_count' => 12, 'archive_attempt_baseline' => 9]);

        $this->assertSame(3, $service->currentCycleCompletedAttempts($lead));
    }

    public function test_reintroduced_cycle_uses_its_baseline_date_and_age(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 12:00:00'));
        try {
            $service = new FollowupScheduleService(
                $this->createMock(StageRepository::class),
                $this->createMock(FollowupRuleService::class),
            );
            $lead = (new Lead)->forceFill([
                'created_at' => Carbon::parse('2026-01-01 12:00:00'),
                'archive_days_baseline_at' => Carbon::parse('2026-12-20 12:00:00'),
            ]);

            $this->assertSame('2026-12-20 12:00:00', $service->currentCycleStartedAt($lead)->toDateTimeString());
            $this->assertSame(2, $service->currentCycleAgeDays($lead));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_lead_activity_trait_lifecycle_callbacks_remain_registered_with_archive_scope(): void
    {
        $dispatcher = Lead::getEventDispatcher();

        $this->assertNotEmpty($dispatcher->getListeners('eloquent.created: '.Lead::class));
        $this->assertNotEmpty($dispatcher->getListeners('eloquent.updated: '.Lead::class));
        $this->assertNotEmpty($dispatcher->getListeners('eloquent.deleting: '.Lead::class));
        $this->assertStringContainsString('archived_at', Lead::query()->toSql());
    }

    public function test_create_and_update_each_write_one_activity(): void
    {
        $activityRepository = \Mockery::mock(ActivityRepository::class);
        $activityRepository->shouldReceive('create')->twice()->andReturn(
            (object) ['id' => 501],
            (object) ['id' => 502],
        );
        $attributeRepository = \Mockery::mock(AttributeRepository::class);
        $attributeRepository->shouldReceive('findOneWhere')->once()->andReturn(null);
        $this->app->instance(ActivityRepository::class, $activityRepository);
        $this->app->instance(AttributeRepository::class, $attributeRepository);

        $relation = \Mockery::mock(BelongsToMany::class);
        $relation->shouldReceive('attach')->twice();
        $leadClass = get_class(new class extends Lead {
            public static ?BelongsToMany $testActivities = null;

            public function activities(): BelongsToMany
            {
                return static::$testActivities;
            }
        });
        $leadClass::$testActivities = $relation;
        $lead = new $leadClass;

        $lead->forceFill(['title' => 'Before']);
        $lead::getEventDispatcher()->dispatch('eloquent.created: '.$leadClass, [$lead]);
        $lead->syncOriginal();
        $lead->forceFill(['title' => 'After']);
        $lead->syncChanges();
        $lead::getEventDispatcher()->dispatch('eloquent.updated: '.$leadClass, [$lead]);
    }

    public function test_owner_stage_access_handles_support_collections_and_all_assigned_roles(): void
    {
        $service = new SourceAccessService;
        $restrictedRole = (new Role)->forceFill(['permission_type' => 'custom']);
        $restrictedRole->setRelation('pipelineStages', collect([(object) ['id' => 7]]));
        $anotherRole = (new Role)->forceFill(['permission_type' => 'custom']);
        $anotherRole->setRelation('pipelineStages', collect([(object) ['id' => 12]]));

        $this->assertTrue($service->assignedRolesCanAccessStage(new Collection([$restrictedRole, $anotherRole]), 12));
        $this->assertFalse($service->assignedRolesCanAccessStage(new Collection([$restrictedRole, $anotherRole]), 99));
    }

    public function test_owner_stage_access_handles_eloquent_collections_legacy_and_admin_roles(): void
    {
        $service = new SourceAccessService;
        $legacyRole = (new Role)->forceFill(['permission_type' => 'custom']);
        $legacyRole->setRelation('pipelineStages', collect([(object) ['id' => 4]]));
        $adminRole = (new Role)->forceFill(['permission_type' => 'all']);
        $adminRole->setRelation('pipelineStages', collect());
        $unrestrictedRole = (new Role)->forceFill(['permission_type' => 'custom']);
        $unrestrictedRole->setRelation('pipelineStages', collect());

        $this->assertTrue($service->assignedRolesCanAccessStage(new EloquentCollection([$legacyRole]), 4));
        $this->assertTrue($service->assignedRolesCanAccessStage(new Collection([$adminRole]), 99));
        $this->assertTrue($service->assignedRolesCanAccessStage(new Collection([$unrestrictedRole]), 99));
        $this->assertFalse($service->assignedRolesCanAccessStage(new Collection, 4));
    }

    public function test_disabled_reintroduction_returns_without_looking_up_a_lead(): void
    {
        $schedule = \Mockery::mock(FollowupScheduleService::class);
        $schedule->shouldReceive('automaticReintroductionEnabled')->once()->andReturnFalse();
        $service = new ArchivedLeadReintroductionService(
            $schedule,
            $this->createMock(ActivityRepository::class),
            $this->createMock(SourceAccessService::class),
        );

        $this->assertSame('skipped', $service->reintroduce(999));
    }
}
