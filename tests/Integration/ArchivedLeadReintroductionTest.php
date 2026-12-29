<?php

namespace Tests\Integration;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use Illuminate\Http\Request;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Admin\Http\Controllers\Settings\ArchivedLeadController;
use Webkul\Admin\Http\Controllers\Settings\FollowupScheduleController;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Services\ArchivedLeadReintroductionService;
use Webkul\Lead\Services\FollowupScheduleService;
use Webkul\Lead\Services\SourceAccessService;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

class ArchivedLeadReintroductionTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private int $ownerId;
    private int $pipelineId;
    private int $followupStageId;
    private int $newStageId;
    private int $sourceId;
    private int $typeId;
    private int $personId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerId = (int) DB::table('users')->where('id', 1)->value('id');
        $decoyPipelineId = DB::table('lead_pipelines')->insertGetId([
            'name' => 'Integration Decoy Pipeline '.uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->insertStage($decoyPipelineId, 'new', 'Wrong Pipeline New');
        $this->pipelineId = DB::table('lead_pipelines')->insertGetId([
            'name' => 'Integration Pipeline '.uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $new = $this->insertStage($this->pipelineId, 'new', 'New');
        $followup = $this->insertStage($this->pipelineId, 'follow-up', 'Follow-up');
        $this->newStageId = (int) $new->id;
        $this->followupStageId = (int) $followup->id;
        $this->sourceId = DB::table('lead_sources')->insertGetId(['name' => 'Integration Source '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $this->typeId = DB::table('lead_types')->insertGetId(['name' => 'Integration Type '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $this->personId = DB::table('persons')->insertGetId([
            'name' => 'Integration Contact', 'emails' => json_encode(['integration@example.test']),
            'contact_numbers' => json_encode(['+15550000001']), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->setScheduleConfig([
            'enabled' => '1',
            'archive_after_attempts' => '1',
            'archive_after_days' => '3650',
            'automatic_reintroduction_enabled' => '1',
            'reintroduction_after_days' => '2',
        ]);
    }

    public function test_archive_waiting_boundary_and_pipeline_stage_selection(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        try {
            $lead = $this->makeLead();
            $schedule = app(FollowupScheduleService::class);
            $this->assertTrue($schedule->archiveIfLimitReached($lead));
            $this->assertNotNull($lead->fresh()->archived_at);

            $service = app(ArchivedLeadReintroductionService::class);
            Carbon::setTestNow('2026-12-22 11:59:59');
            $this->assertSame('skipped', $service->reintroduce((int) $lead->id));
            $this->assertNotNull($lead->fresh()->archived_at);

            Carbon::setTestNow('2026-12-22 12:00:00');
            $this->assertSame('reintroduced', $service->reintroduce((int) $lead->id));
            $fresh = $lead->fresh();
            $this->assertNull($fresh->archived_at);
            $this->assertSame($this->newStageId, (int) $fresh->lead_pipeline_stage_id);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_reintroduction_preserves_identity_owner_and_relationships_and_restarts_each_cycle(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        try {
            $lead = $this->makeLead(['followup_count' => 6]);
            $historicalActivityId = DB::table('activities')->insertGetId([
                'title' => 'Synthetic historical activity', 'type' => 'system', 'user_id' => $this->ownerId,
                'is_done' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $lead->activities()->attach($historicalActivityId);
            app(FollowupScheduleService::class)->archiveIfLimitReached($lead);
            $service = app(ArchivedLeadReintroductionService::class);

            Carbon::setTestNow('2026-12-22 12:00:00');
            $this->assertSame('reintroduced', $service->reintroduce((int) $lead->id));
            $firstCycle = $lead->fresh();
            $this->assertSame(6, (int) $firstCycle->followup_count);
            $this->assertSame(6, (int) $firstCycle->archive_attempt_baseline);
            $this->assertSame($this->ownerId, (int) $firstCycle->user_id);
            $this->assertSame($this->personId, (int) $firstCycle->person_id);
            $this->assertSame($this->sourceId, (int) $firstCycle->lead_source_id);
            $this->assertSame($this->typeId, (int) $firstCycle->lead_type_id);
            $this->assertTrue($firstCycle->activities()->where('activities.id', $historicalActivityId)->exists());
            $this->assertSame(0, app(FollowupScheduleService::class)->currentCycleCompletedAttempts($firstCycle));
            $this->assertNotNull($firstCycle->next_followup_date);
            $this->assertSame('2026-12-22 16:00:00', $firstCycle->next_followup_date->toDateTimeString());
            $this->assertSame(1, $firstCycle->activities()->where('activities.title', 'like', '%Automatic Lead Reintroduction%')->count());

            DB::table('leads')->where('id', $lead->id)->update(['lead_pipeline_stage_id' => $this->followupStageId, 'followup_count' => 7]);
            $this->assertTrue(app(FollowupScheduleService::class)->archiveIfLimitReached($lead->fresh()));
            DB::table('leads')->where('id', $lead->id)->update(['archived_at' => now()->subDays(2)]);

            $this->assertSame('reintroduced', $service->reintroduce((int) $lead->id));
            $secondCycle = $lead->fresh();
            $this->assertSame(7, (int) $secondCycle->archive_attempt_baseline);
            $this->assertSame(0, app(FollowupScheduleService::class)->currentCycleCompletedAttempts($secondCycle));
            $this->assertSame(2, $secondCycle->activities()->where('activities.title', 'like', '%Automatic Lead Reintroduction%')->count());
            $this->assertSame('skipped', $service->reintroduce((int) $lead->id));
            $this->assertSame(2, $lead->fresh()->activities()->where('activities.title', 'like', '%Automatic Lead Reintroduction%')->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dry_run_and_repeated_execution_do_not_write_twice(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        try {
            $lead = $this->makeLead();
            app(FollowupScheduleService::class)->archiveIfLimitReached($lead);
            Carbon::setTestNow('2026-12-22 12:00:00');
            $service = app(ArchivedLeadReintroductionService::class);

            $this->assertSame('dry_run', $service->reintroduce((int) $lead->id, true));
            $this->assertNotNull($lead->fresh()->archived_at);
            $this->assertSame('reintroduced', $service->reintroduce((int) $lead->id));
            $this->assertSame('skipped', $service->reintroduce((int) $lead->id));
            $this->assertSame(1, $lead->fresh()->activities()->where('activities.title', 'like', '%Automatic Lead Reintroduction%')->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_disabled_followup_schedule_keeps_reintroduced_lead_in_new_and_records_reason(): void
    {
        $lead = $this->makeLead(['followup_count' => 9]);
        DB::table('leads')->where('id', $lead->id)->update(['archived_at' => now()->subDays(2)]);
        $this->setScheduleConfig(['enabled' => '0']);

        $this->assertSame('reintroduced', app(ArchivedLeadReintroductionService::class)->reintroduce((int) $lead->id));
        $fresh = $lead->fresh();
        $this->assertSame($this->newStageId, (int) $fresh->lead_pipeline_stage_id);
        $this->assertNull($fresh->closed_at);
        $this->assertNull($fresh->next_followup_date);
        $this->assertSame(9, (int) $fresh->followup_count);
        $this->assertSame(9, (int) $fresh->archive_attempt_baseline);
        $audit = $fresh->activities()->where('activities.title', 'like', '%Automatic Lead Reintroduction%')->firstOrFail();
        $this->assertEquals(['status' => 'unavailable', 'reason' => 'follow_up_disabled'], json_decode($audit->additional, true)['follow_up_schedule']);
    }

    public function test_unavailable_followup_schedule_does_not_move_reintroduced_lead_to_lost(): void
    {
        $lead = $this->makeLead();
        DB::table('leads')->where('id', $lead->id)->update(['archived_at' => now()->subDays(2)]);

        $schedule = Mockery::mock(FollowupScheduleService::class)->makePartial();
        $schedule->shouldReceive('automaticReintroductionEnabled')->once()->andReturn(true);
        $schedule->shouldReceive('reintroductionAfterDays')->once()->andReturn(2);
        $schedule->shouldReceive('scheduleReintroducedLead')->once()->andReturn('follow_up_schedule_unavailable');
        app()->instance(FollowupScheduleService::class, $schedule);

        $this->assertSame('reintroduced', app(ArchivedLeadReintroductionService::class)->reintroduce((int) $lead->id));
        $fresh = $lead->fresh();
        $this->assertSame($this->newStageId, (int) $fresh->lead_pipeline_stage_id);
        $this->assertNull($fresh->closed_at);
        $this->assertNull($fresh->next_followup_date);
        $audit = $fresh->activities()->where('activities.title', 'like', '%Automatic Lead Reintroduction%')->firstOrFail();
        $this->assertEquals(['status' => 'unavailable', 'reason' => 'follow_up_schedule_unavailable'], json_decode($audit->additional, true)['follow_up_schedule']);
    }

    public function test_new_stage_followup_is_included_in_salesperson_reminders_and_does_not_trigger_archive_rule(): void
    {
        $lead = $this->makeLead();
        DB::table('leads')->where('id', $lead->id)->update(['archived_at' => now()->subDays(2)]);
        $this->assertSame('reintroduced', app(ArchivedLeadReintroductionService::class)->reintroduce((int) $lead->id));
        $lead = $lead->fresh();
        $this->assertSame($this->newStageId, (int) $lead->lead_pipeline_stage_id);

        DB::table('leads')->where('id', $lead->id)->update(['next_followup_date' => now()->addMinutes(30)]);
        $this->artisan('leads:send-followup-reminders')->assertExitCode(0);
        $reminder = DB::table('activities')->where('title', 'like', 'Follow-up Reminder:%')->orderByDesc('id')->first();
        $this->assertNotNull($reminder);
        $this->assertSame($this->ownerId, (int) $reminder->user_id);
        $this->assertTrue(DB::table('lead_activities')->where('activity_id', $reminder->id)->where('lead_id', $lead->id)->exists());

        DB::table('leads')->where('id', $lead->id)->update(['followup_count' => (int) $lead->archive_attempt_baseline + 1]);
        $this->assertFalse(app(FollowupScheduleService::class)->archiveIfLimitReached($lead->fresh()));
        $this->assertSame($this->newStageId, (int) $lead->fresh()->lead_pipeline_stage_id);
        $this->assertNull($lead->fresh()->archived_at);
    }


    public function test_reintroduction_command_dry_run_and_repeated_execution_are_safe(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        try {
            $lead = $this->makeLead();
            app(FollowupScheduleService::class)->archiveIfLimitReached($lead);
            Carbon::setTestNow('2026-12-22 12:00:00');

            $this->artisan('leads:reintroduce-archived', ['--dry-run' => true])->assertExitCode(0);
            $this->assertNotNull($lead->fresh()->archived_at);
            $this->artisan('leads:reintroduce-archived')->assertExitCode(0);
            $this->assertSame($this->newStageId, (int) $lead->fresh()->lead_pipeline_stage_id);
            $this->artisan('leads:reintroduce-archived')->assertExitCode(0);
            $this->assertSame(1, $lead->fresh()->activities()->where('activities.title', 'like', '%Automatic Lead Reintroduction%')->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_role_stage_access_handles_multiple_and_legacy_roles_and_inactive_owner(): void
    {
        $restricted = DB::table('roles')->insertGetId(['name' => 'Restricted '.uniqid(), 'permission_type' => 'custom', 'created_at' => now(), 'updated_at' => now()]);
        $other = DB::table('roles')->insertGetId(['name' => 'Other '.uniqid(), 'permission_type' => 'custom', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_roles')->where('user_id', $this->ownerId)->delete();
        DB::table('user_roles')->insert([
            ['user_id' => $this->ownerId, 'role_id' => $restricted, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $this->ownerId, 'role_id' => $other, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('role_pipeline_stage')->insert([
            ['role_id' => $restricted, 'lead_pipeline_stage_id' => $this->followupStageId, 'is_shared' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['role_id' => $other, 'lead_pipeline_stage_id' => $this->newStageId, 'is_shared' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $access = app(SourceAccessService::class);
        $this->assertTrue($access->ownerCanAccessStage($this->ownerId, $this->newStageId));

        DB::table('user_roles')->where('user_id', $this->ownerId)->delete();
        DB::table('users')->where('id', $this->ownerId)->update(['role_id' => $restricted]);
        $this->assertTrue($access->ownerCanAccessStage($this->ownerId, $this->followupStageId));
        $this->assertFalse($access->ownerCanAccessStage($this->ownerId, $this->newStageId));

        DB::table('users')->where('id', $this->ownerId)->update(['status' => 0]);
        $this->assertFalse($access->ownerCanAccessStage($this->ownerId, $this->followupStageId));
    }

    public function test_audit_failure_rolls_back_reintroduction(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        try {
            $lead = $this->makeLead();
            app(FollowupScheduleService::class)->archiveIfLimitReached($lead);
            Carbon::setTestNow('2026-12-22 12:00:00');
            $activityRepository = Mockery::mock(ActivityRepository::class);
            $activityRepository->shouldReceive('create')->once()->andThrow(new \RuntimeException('synthetic activity failure'));
            app()->instance(ActivityRepository::class, $activityRepository);

            try {
                app(ArchivedLeadReintroductionService::class)->reintroduce((int) $lead->id);
                $this->fail('Expected activity persistence failure.');
            } catch (\RuntimeException $exception) {
                $this->assertSame('synthetic activity failure', $exception->getMessage());
            }

            $this->assertNotNull($lead->fresh()->archived_at);
            $this->assertSame($this->followupStageId, (int) $lead->fresh()->lead_pipeline_stage_id);
        } finally {
            Carbon::setTestNow();
        }
    }


    public function test_manual_restore_requires_permission_and_restores_authorized_lead(): void
    {
        $lead = $this->makeLead();
        app(FollowupScheduleService::class)->archiveIfLimitReached($lead);
        $deniedRoleId = DB::table('roles')->insertGetId(['name' => 'No Restore '.uniqid(), 'permission_type' => 'custom', 'permissions' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
        $deniedUserId = DB::table('users')->insertGetId([
            'name' => 'No Restore User', 'email' => 'no-restore-'.uniqid().'@example.test', 'password' => bcrypt('test'),
            'status' => 1, 'role_id' => $deniedRoleId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_roles')->insert(['user_id' => $deniedUserId, 'role_id' => $deniedRoleId, 'created_at' => now(), 'updated_at' => now()]);

        $controller = app(ArchivedLeadController::class);
        auth()->guard('user')->setUser(User::query()->findOrFail($deniedUserId));
        try {
            $controller->restore((int) $lead->id);
            $this->fail('Unauthorized direct restore should be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertNotNull($lead->fresh()->archived_at);

        auth()->guard('user')->setUser(User::query()->findOrFail($this->ownerId));
        $response = $controller->restore((int) $lead->id);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($lead->fresh()->archived_at);
    }

    public function test_followup_schedule_settings_validate_and_persist(): void
    {
        $controller = app(FollowupScheduleController::class);
        $invalid = Request::create('/admin/settings/followup-schedule', 'POST', [
            'archive_after_attempts' => 0, 'archive_after_days' => 30,
            'automatic_reintroduction_enabled' => 1, 'reintroduction_after_days' => 2,
        ]);
        try {
            $controller->update($invalid);
            $this->fail('Expected invalid archive threshold to be rejected.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertDatabaseMissing('core_config', ['code' => 'general.settings.followup_schedule.archive_after_attempts', 'value' => '0']);
        }

        $valid = Request::create('/admin/settings/followup-schedule', 'POST', [
            'enabled' => 1, 'archive_after_attempts' => 8, 'archive_after_days' => 90,
            'automatic_reintroduction_enabled' => 1, 'reintroduction_after_days' => 45,
        ]);
        $controller->update($valid);
        $this->assertSame('8', DB::table('core_config')->where('code', 'general.settings.followup_schedule.archive_after_attempts')->value('value'));
        $this->assertSame('45', DB::table('core_config')->where('code', 'general.settings.followup_schedule.reintroduction_after_days')->value('value'));
    }


    public function test_deleted_closed_disqualified_and_missing_target_stage_leads_are_excluded(): void
    {
        $service = app(ArchivedLeadReintroductionService::class);
        foreach (['deleted_at' => now(), 'closed_at' => now(), 'lead_disqualification_reason' => 'not_interested'] as $column => $value) {
            $lead = $this->makeLead();
            DB::table('leads')->where('id', $lead->id)->update(['archived_at' => now()->subDays(2), $column => $value]);
            $this->assertSame('skipped', $service->reintroduce((int) $lead->id), $column);
        }

        $lead = $this->makeLead();
        DB::table('leads')->where('id', $lead->id)->update(['archived_at' => now()->subDays(2)]);
        DB::table('lead_pipeline_stages')->where('id', $this->newStageId)->delete();
        $this->assertSame('skipped', $service->reintroduce((int) $lead->id), 'missing New target stage');
        $this->assertNotNull($lead->fresh()->archived_at);
    }

    public function test_restore_permission_does_not_allow_restoring_another_users_lead(): void
    {
        $lead = $this->makeLead();
        DB::table('leads')->where('id', $lead->id)->update(['archived_at' => now()->subDay()]);
        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Restore Permission Only '.uniqid(), 'permission_type' => 'custom',
            'permissions' => json_encode(['settings.lead.archived_leads.restore']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Restricted Restore User', 'email' => 'restore-permission-'.uniqid().'@example.test',
            'password' => bcrypt('test'), 'status' => 1, 'role_id' => $roleId, 'view_permission' => 'personal',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_roles')->insert(['user_id' => $userId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
        auth()->guard('user')->setUser(User::query()->findOrFail($userId));
        $this->assertTrue(bouncer()->hasPermission('settings.lead.archived_leads.restore'));

        try {
            app(ArchivedLeadController::class)->restore((int) $lead->id);
            $this->fail('A restore permission must not bypass lead ownership restrictions.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
        $this->assertNotNull($lead->fresh()->archived_at);
    }

    public function test_source_and_organization_restrictions_are_enforced_by_restore_http_endpoint(): void
    {
        $allowedSourceId = DB::table('lead_sources')->insertGetId(['name' => 'Allowed Source '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $allowedOrgId = DB::table('organizations')->insertGetId(['name' => 'Allowed Org '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $deniedOrgId = DB::table('organizations')->insertGetId(['name' => 'Denied Org '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $restrictedRoleId = DB::table('roles')->insertGetId([
            'name' => 'Scoped Restore '.uniqid(), 'permission_type' => 'custom',
            'permissions' => json_encode(['settings.lead.archived_leads.restore']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->where('id', $this->ownerId)->update(['role_id' => $restrictedRoleId, 'view_permission' => 'personal']);
        DB::table('user_roles')->where('user_id', $this->ownerId)->delete();
        DB::table('user_roles')->insert(['user_id' => $this->ownerId, 'role_id' => $restrictedRoleId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_source')->insert(['user_id' => $this->ownerId, 'lead_source_id' => $allowedSourceId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_organization')->insert(['user_id' => $this->ownerId, 'organization_id' => $allowedOrgId, 'created_at' => now(), 'updated_at' => now()]);

        $sourceDenied = $this->makeLead(['lead_source_id' => $this->sourceId]);
        DB::table('leads')->where('id', $sourceDenied->id)->update(['archived_at' => now()->subDay()]);
        $orgDeniedPersonId = DB::table('persons')->insertGetId([
            'name' => 'Denied Organization Contact', 'emails' => json_encode(['denied-org@example.test']),
            'organization_id' => $deniedOrgId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $organizationDenied = $this->makeLead(['lead_source_id' => $allowedSourceId, 'person_id' => $orgDeniedPersonId]);
        DB::table('leads')->where('id', $organizationDenied->id)->update(['archived_at' => now()->subDay()]);

        auth()->guard('user')->setUser(User::query()->findOrFail($this->ownerId));
        $this->withoutMiddleware();
        $this->post(route('admin.settings.archived_leads.restore', ['id' => $sourceDenied->id]))->assertNotFound();
        $this->post(route('admin.settings.archived_leads.restore', ['id' => $organizationDenied->id]))->assertNotFound();
        $this->assertNotNull($sourceDenied->fresh()->archived_at);
        $this->assertNotNull($organizationDenied->fresh()->archived_at);
    }

    public function test_sdr_lge_and_team_lead_can_see_a_reintroduced_new_stage_lead(): void
    {
        $lead = $this->makeLead();
        DB::table('leads')->where('id', $lead->id)->update(['archived_at' => now()->subDays(2)]);
        $this->assertSame('reintroduced', app(ArchivedLeadReintroductionService::class)->reintroduce((int) $lead->id));
        $lead = $lead->fresh();

        foreach (['SDR', 'LGE'] as $roleName) {
            $roleId = DB::table('roles')->insertGetId(['name' => $roleName, 'permission_type' => 'custom', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('users')->where('id', $this->ownerId)->update(['role_id' => $roleId]);
            DB::table('user_roles')->where('user_id', $this->ownerId)->delete();
            DB::table('user_roles')->insert(['user_id' => $this->ownerId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('role_pipeline_stage')->insert([
                'role_id' => $roleId, 'lead_pipeline_stage_id' => $this->newStageId, 'is_shared' => $roleName === 'SDR' ? 1 : 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $viewer = User::query()->findOrFail($this->ownerId);
            $access = new SourceAccessService;
            $this->assertTrue($access->canViewLead($lead, $viewer), $roleName.' owner visibility');
            $this->assertTrue($access->canAccessStageId($this->newStageId, $viewer), $roleName.' New stage access');
        }

        $teamRoleId = DB::table('roles')->insertGetId(['name' => 'Integration Team Lead '.uniqid(), 'permission_type' => 'custom', 'created_at' => now(), 'updated_at' => now()]);
        $teamLeadId = DB::table('users')->insertGetId([
            'name' => 'Integration Team Lead', 'email' => 'team-lead-'.uniqid().'@example.test', 'password' => bcrypt('test'),
            'status' => 1, 'role_id' => $teamRoleId, 'view_permission' => 'personal', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->where('id', $this->ownerId)->update(['role_id' => $teamRoleId]);
        DB::table('user_roles')->whereIn('user_id', [$this->ownerId, $teamLeadId])->delete();
        DB::table('user_roles')->insert([
            ['user_id' => $this->ownerId, 'role_id' => $teamRoleId, 'is_tl' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $teamLeadId, 'role_id' => $teamRoleId, 'is_tl' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('role_pipeline_stage')->insert([
            'role_id' => $teamRoleId, 'lead_pipeline_stage_id' => $this->newStageId, 'is_shared' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertTrue((new SourceAccessService)->canViewLead($lead, User::query()->findOrFail($teamLeadId)));
    }

    public function test_archive_command_archives_eligible_followup_lead(): void
    {
        $lead = $this->makeLead(['next_followup_date' => now()->addDay(), 'followup_count' => 1]);
        $this->artisan('leads:archive-expired')->assertExitCode(0);
        $this->assertNotNull($lead->fresh()->archived_at);
    }

    public function test_archive_limits_inherit_defaults_and_allow_independent_overrides(): void
    {
        $schedule = app(FollowupScheduleService::class);
        $lead = $this->makeLead(['followup_count' => 20, 'archive_attempt_baseline' => 17]);
        $this->assertSame(1, $schedule->effectiveArchiveLimits($lead)['attempts']);
        $this->assertSame(3650, $schedule->effectiveArchiveLimits($lead)['days']);
        $this->assertFalse($schedule->effectiveArchiveLimits($lead)['custom']);

        $lead->forceFill(['archive_after_attempts_override' => 8, 'archive_after_days_override' => 90]);
        $limits = $schedule->effectiveArchiveLimits($lead);
        $this->assertSame(8, $limits['attempts']);
        $this->assertSame(90, $limits['days']);
        $this->assertTrue($limits['custom']);

        $lead->forceFill(['archive_after_attempts_override' => null, 'archive_after_days_override' => 12]);
        $limits = $schedule->effectiveArchiveLimits($lead);
        $this->assertSame(1, $limits['attempts']);
        $this->assertSame(12, $limits['days']);
        $this->assertSame(3, $schedule->currentCycleCompletedAttempts($lead));
    }

    public function test_custom_attempt_and_day_thresholds_archive_independently(): void
    {
        $lowAttempts = $this->makeLead([
            'followup_count' => 3, 'archive_attempt_baseline' => 1,
            'archive_after_attempts_override' => 2, 'archive_after_days_override' => 3650,
        ]);
        $this->assertTrue(app(FollowupScheduleService::class)->archiveIfLimitReached($lowAttempts));

        $lowDays = $this->makeLead([
            'followup_count' => 1, 'archive_attempt_baseline' => 1,
            'archive_days_baseline_at' => now()->subDays(3),
            'archive_after_attempts_override' => 100, 'archive_after_days_override' => 2,
        ]);
        $this->assertTrue(app(FollowupScheduleService::class)->archiveIfLimitReached($lowDays));

        $highCustom = $this->makeLead([
            'followup_count' => 3, 'archive_attempt_baseline' => 1,
            'archive_days_baseline_at' => now()->subDays(3),
            'archive_after_attempts_override' => 10, 'archive_after_days_override' => 10,
        ]);
        $this->assertFalse(app(FollowupScheduleService::class)->archiveIfLimitReached($highCustom));
    }

    public function test_archive_batch_evaluates_mixed_default_and_custom_lead_limits(): void
    {
        $defaultDue = $this->makeLead(['followup_count' => 2, 'archive_attempt_baseline' => 1]);
        $customNotDue = $this->makeLead([
            'followup_count' => 2, 'archive_attempt_baseline' => 1,
            'archive_after_attempts_override' => 10, 'archive_after_days_override' => 3650,
        ]);
        $customDaysDue = $this->makeLead([
            'followup_count' => 1, 'archive_attempt_baseline' => 1,
            'archive_days_baseline_at' => now()->subDays(3),
            'archive_after_attempts_override' => 100, 'archive_after_days_override' => 2,
        ]);

        $this->artisan('leads:archive-expired')->assertExitCode(0);
        $this->assertNotNull($defaultDue->fresh()->archived_at);
        $this->assertNull($customNotDue->fresh()->archived_at);
        $this->assertNotNull($customDaysDue->fresh()->archived_at);
    }

    public function test_custom_archive_limit_outlives_group_exhaustion_without_marking_lead_lost(): void
    {
        $groupId = DB::table('followup_rule_groups')->insertGetId([
            'name' => 'Exhaustion Integration '.uniqid(), 'is_active' => 1, 'is_default' => 0,
            'max_days' => 1, 'exhaustion_behavior' => 'stop', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('followup_rule_schedules')->insert([
            'followup_rule_group_id' => $groupId, 'sequence' => 1, 'delay_value' => 3,
            'delay_unit' => 'hours', 'frequency' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $lead = $this->makeLead([
            'followup_count' => 4, 'archive_attempt_baseline' => 3,
            'archive_days_baseline_at' => now()->subDays(2),
            'followup_rule_group_id' => $groupId,
            'archive_after_attempts_override' => 50, 'archive_after_days_override' => 30,
            'next_followup_date' => now()->subMinute(),
        ]);

        $updated = app(FollowupScheduleService::class)->applyNextFollowup($lead);
        $this->assertNotNull($updated->next_followup_date);
        $this->assertNull($updated->closed_at);
        $this->assertSame($this->followupStageId, (int) $updated->lead_pipeline_stage_id);
    }

    public function test_custom_override_without_valid_interval_leaves_lead_open_and_reports_reason(): void
    {
        $lead = $this->makeLead([
            'archive_after_attempts_override' => 50,
            'archive_after_days_override' => 30,
        ]);
        $schedule = Mockery::mock(FollowupScheduleService::class)->makePartial();
        $schedule->shouldReceive('isEnabled')->andReturn(true);
        $schedule->shouldReceive('calculateNext')->once()->andReturn(null);
        $schedule->shouldReceive('settings')->once()->andReturn(['steps' => []]);
        Log::shouldReceive('warning')->once()->withArgs(fn ($message, $context) => str_contains($message, 'no usable follow-up interval')
            && (int) ($context['lead_id'] ?? 0) === (int) $lead->id);

        $updated = $schedule->applyNextFollowup($lead);
        $this->assertNull($updated->next_followup_date);
        $this->assertNull($updated->closed_at);
        $this->assertSame($this->followupStageId, (int) $updated->lead_pipeline_stage_id);
    }

    public function test_reintroduction_preserves_custom_archive_overrides(): void
    {
        $lead = $this->makeLead([
            'archive_after_attempts_override' => 17,
            'archive_after_days_override' => 120,
        ]);
        DB::table('leads')->where('id', $lead->id)->update(['archived_at' => now()->subDays(2)]);

        $this->assertSame('reintroduced', app(ArchivedLeadReintroductionService::class)->reintroduce((int) $lead->id));
        $fresh = $lead->fresh();
        $this->assertSame(17, (int) $fresh->archive_after_attempts_override);
        $this->assertSame(120, (int) $fresh->archive_after_days_override);
        $this->assertSame(0, app(FollowupScheduleService::class)->currentCycleCompletedAttempts($fresh));
    }

    public function test_archive_override_settings_validate_save_and_reset_with_audit_history(): void
    {
        $lead = $this->makeLead();
        auth()->guard('user')->setUser(User::query()->findOrFail($this->ownerId));
        $this->withoutMiddleware();

        $this->put(route('admin.leads.followup.archive_settings', $lead->id), [
            'enable_custom_archive_settings' => 1,
            'archive_after_attempts_override' => 25,
            'archive_after_days_override' => 60,
        ])->assertRedirect();
        $this->assertSame(25, (int) $lead->fresh()->archive_after_attempts_override);
        $this->assertSame(60, (int) $lead->fresh()->archive_after_days_override);
        $this->assertSame(1, $lead->fresh()->activities()->where('activities.title', 'Lead archive settings updated')->count());

        $this->put(route('admin.leads.followup.archive_settings', $lead->id), [
            'enable_custom_archive_settings' => 1,
            'archive_after_attempts_override' => 1001,
            'archive_after_days_override' => 60,
        ])->assertSessionHasErrors('archive_after_attempts_override');
        $this->assertSame(25, (int) $lead->fresh()->archive_after_attempts_override);

        $this->put(route('admin.leads.followup.archive_settings', $lead->id), [
            'enable_custom_archive_settings' => 1,
            'archive_after_attempts_override' => 25,
            'archive_after_days_override' => 60,
            'reset_to_defaults' => 1,
        ])->assertRedirect();
        $this->assertNull($lead->fresh()->archive_after_attempts_override);
        $this->assertNull($lead->fresh()->archive_after_days_override);
        $this->assertSame(1, $lead->fresh()->activities()->where('activities.title', 'Lead archive settings reset to defaults')->count());
    }

    public function test_previous_read_only_owner_cannot_update_archive_overrides(): void
    {
        $lead = $this->makeLead();
        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Read Only Handoff '.uniqid(), 'permission_type' => 'custom',
            'permissions' => json_encode(['lead.view']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $previousOwnerId = DB::table('users')->insertGetId([
            'name' => 'Previous Owner', 'email' => 'previous-owner-'.uniqid().'@example.test',
            'password' => bcrypt('test'), 'status' => 1, 'role_id' => $roleId,
            'view_permission' => 'personal', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_roles')->insert(['user_id' => $previousOwnerId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('lead_forwards')->insert([
            'lead_id' => $lead->id, 'from_user_id' => $previousOwnerId, 'to_user_id' => $this->ownerId,
            'forward_type' => 'meeting', 'forwarded_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $previousOwner = User::query()->findOrFail($previousOwnerId);
        $this->assertTrue(app(SourceAccessService::class)->canViewLead($lead, $previousOwner));
        $this->assertFalse(app(SourceAccessService::class)->canEditLead($lead, $previousOwner));
        auth()->guard('user')->setUser(User::query()->findOrFail($previousOwnerId));
        $this->withoutMiddleware();

        $this->put(route('admin.leads.followup.archive_settings', $lead->id), [
            'enable_custom_archive_settings' => 1,
            'archive_after_attempts_override' => 5,
            'archive_after_days_override' => 30,
        ])->assertForbidden();
        $this->assertNull($lead->fresh()->archive_after_attempts_override);
    }

    public function test_sdr_edit_permission_follows_current_assignee_after_ownership_transfer(): void
    {
        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Override SDR '.uniqid(), 'permission_type' => 'custom',
            'permissions' => json_encode(['sdr_leads.view', 'sdr_leads.edit']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $makeSalesperson = function (string $label) use ($roleId): int {
            $id = DB::table('users')->insertGetId([
                'name' => $label, 'email' => strtolower(str_replace(' ', '-', $label)).'-'.uniqid().'@example.test',
                'password' => bcrypt('test'), 'status' => 1, 'role_id' => $roleId,
                'view_permission' => 'personal', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('user_roles')->insert(['user_id' => $id, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
            return (int) $id;
        };
        $firstSalespersonId = $makeSalesperson('Override SDR One');
        $secondSalespersonId = $makeSalesperson('Override SDR Two');
        DB::table('role_pipeline_stage')->insert([
            'role_id' => $roleId, 'lead_pipeline_stage_id' => $this->followupStageId,
            'is_shared' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $lead = $this->makeLead(['user_id' => $firstSalespersonId, 'lead_owner_id' => $firstSalespersonId]);
        $this->withoutMiddleware();

        auth()->guard('user')->setUser(User::query()->findOrFail($firstSalespersonId));
        $this->assertTrue(bouncer()->hasPermission('sdr_leads.edit'));
        $this->put(route('admin.leads.sdr.followup.archive_settings', $lead->id), [
            'enable_custom_archive_settings' => 1,
            'archive_after_attempts_override' => 11,
            'archive_after_days_override' => 45,
        ])->assertRedirect();
        $this->assertSame(11, (int) $lead->fresh()->archive_after_attempts_override);

        DB::table('leads')->where('id', $lead->id)->update(['user_id' => $secondSalespersonId]);
        auth()->guard('user')->setUser(User::query()->findOrFail($firstSalespersonId));
        $this->assertTrue(app(SourceAccessService::class)->canViewLead($lead->fresh(), auth()->guard('user')->user()));
        $this->assertFalse(app(SourceAccessService::class)->canEditLead($lead->fresh(), auth()->guard('user')->user()));
        $this->put(route('admin.leads.sdr.followup.archive_settings', $lead->id), [
            'enable_custom_archive_settings' => 1,
            'archive_after_attempts_override' => 12,
            'archive_after_days_override' => 50,
        ])->assertForbidden();
        $this->assertSame(11, (int) $lead->fresh()->archive_after_attempts_override);

        auth()->guard('user')->setUser(User::query()->findOrFail($secondSalespersonId));
        $this->assertTrue(app(SourceAccessService::class)->canEditLead($lead->fresh(), auth()->guard('user')->user()));
        $this->put(route('admin.leads.sdr.followup.archive_settings', $lead->id), [
            'enable_custom_archive_settings' => 1,
            'archive_after_attempts_override' => 14,
            'archive_after_days_override' => 75,
        ])->assertRedirect();
        $this->assertSame(14, (int) $lead->fresh()->archive_after_attempts_override);
        $this->assertSame(75, (int) $lead->fresh()->archive_after_days_override);
    }

    public function test_shared_pool_visibility_respects_role_stage_pivot(): void
    {
        $sdrRoleId = DB::table('roles')->insertGetId(['name' => 'SDR', 'permission_type' => 'custom', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $this->ownerId)->update(['role_id' => $sdrRoleId]);
        DB::table('user_roles')->where('user_id', $this->ownerId)->delete();
        DB::table('user_roles')->insert(['user_id' => $this->ownerId, 'role_id' => $sdrRoleId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('role_pipeline_stage')->insert([
            'role_id' => $sdrRoleId, 'lead_pipeline_stage_id' => $this->newStageId, 'is_shared' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $shared = app(SourceAccessService::class)->getSharedStageIds(User::query()->findOrFail($this->ownerId));
        $this->assertContains($this->newStageId, $shared);
        $this->assertNotContains($this->followupStageId, $shared);
    }

    public function test_team_lead_visibility_uses_assigned_role_team(): void
    {
        $teamRoleId = DB::table('roles')->insertGetId(['name' => 'Integration Team '.uniqid(), 'permission_type' => 'custom', 'created_at' => now(), 'updated_at' => now()]);
        $memberId = DB::table('users')->insertGetId([
            'name' => 'Integration Team Member', 'email' => 'member-'.uniqid().'@example.test', 'password' => bcrypt('test'),
            'status' => 1, 'role_id' => $teamRoleId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_roles')->where('user_id', $this->ownerId)->delete();
        DB::table('user_roles')->insert([
            ['user_id' => $this->ownerId, 'role_id' => $teamRoleId, 'is_tl' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $memberId, 'role_id' => $teamRoleId, 'is_tl' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('users')->where('id', $this->ownerId)->update(['role_id' => $teamRoleId]);
        session()->forget(\Webkul\User\Services\ActiveRoleService::SESSION_KEY);

        $visible = app(SourceAccessService::class)->getActiveRoleTeamUserIds(User::query()->findOrFail($this->ownerId));
        $this->assertContains($memberId, $visible);
        $this->assertContains($this->ownerId, $visible);
    }

    private function setScheduleConfig(array $values): void
    {
        foreach ($values as $key => $value) {
            DB::table('core_config')->updateOrInsert(
                ['code' => 'general.settings.followup_schedule.'.$key],
                ['value' => $value, 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }

    public function test_sales_buckets_and_table_follow_latest_recorded_changes(): void
    {
        $this->actingAs(User::query()->findOrFail($this->ownerId), 'user');
        $old = $this->makeLead(['title' => 'Older lead', 'created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10)]);
        $new = $this->makeLead(['title' => 'Newer lead', 'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5)]);
        $other = $this->makeLead(['lead_pipeline_stage_id' => $this->newStageId, 'updated_at' => now()->subDays(3)]);
        $archived = $this->makeLead(['archived_at' => now(), 'updated_at' => now()]);

        $bucketIds = function (int $stageId, array $sort = []): array {
            $response = $this->getJson(route('admin.leads.get').'?'.http_build_query([
                'pipeline_id' => $this->pipelineId, 'pipeline_stage_id' => $stageId,
            ] + $sort))->assertOk();
            $bucket = collect($response->json())->first();
            $this->assertNotNull($bucket);

            return collect($bucket['leads']['data'])->pluck('id')->map(fn ($id) => (int) $id)->all();
        };
        $this->assertSame([$new->id, $old->id], $bucketIds($this->followupStageId));

        $activityId = DB::table('activities')->insertGetId([
            'title' => 'New note on older lead', 'type' => 'note', 'user_id' => $this->ownerId,
            'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
        ]);
        $old->activities()->attach($activityId);
        $this->assertSame([$old->id, $new->id], $bucketIds($this->followupStageId));
        $this->assertSame([$new->id, $old->id], $bucketIds($this->followupStageId, ['sort_by' => 'created_at', 'sort_order' => 'desc']));
        $this->assertSame([$other->id], $bucketIds($this->newStageId));

        $table = $this->get(route('admin.leads.index', ['pipeline_id' => $this->pipelineId]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame([$old->id, $other->id, $new->id], collect($table->json('records'))
            ->pluck('id')->map(fn ($id) => (int) $id)->filter(fn ($id) => in_array($id, [$old->id, $new->id, $other->id, $archived->id]))->values()->all());

        $newActivityId = DB::table('activities')->insertGetId([
            'title' => 'Existing newer lead note', 'type' => 'note', 'user_id' => $this->ownerId,
            'created_at' => now()->subDays(4), 'updated_at' => now()->subDay(),
        ]);
        $new->activities()->attach($newActivityId);
        $this->assertSame([$new->id, $old->id], $bucketIds($this->followupStageId));
        DB::table('activities')->where('id', $activityId)->update(['title' => 'Edited note', 'updated_at' => now()]);
        $this->assertSame([$old->id, $new->id], $bucketIds($this->followupStageId));

        DB::table('leads')->where('id', $old->id)->update(['lead_pipeline_stage_id' => $this->newStageId, 'updated_at' => now()]);
        $this->assertSame([$old->id, $other->id], $bucketIds($this->newStageId));
        $this->assertSame([$new->id], $bucketIds($this->followupStageId));
    }

    private function makeLead(array $overrides = []): Lead
    {
        $id = DB::table('leads')->insertGetId(array_merge([
            'title' => 'Synthetic integration lead', 'user_id' => $this->ownerId, 'lead_owner_id' => $this->ownerId,
            'person_id' => $this->personId, 'lead_source_id' => $this->sourceId, 'lead_type_id' => $this->typeId,
            'lead_pipeline_id' => $this->pipelineId,
            'lead_pipeline_stage_id' => $this->followupStageId, 'status' => 1, 'followup_count' => 1,
            'archive_attempt_baseline' => 0, 'created_at' => now()->subDays(5), 'updated_at' => now(),
        ], $overrides));

        return Lead::query()->withoutGlobalScope('active')->findOrFail($id);
    }

    private function insertStage(int $pipelineId, string $code, string $name): object
    {
        $id = DB::table('lead_pipeline_stages')->insertGetId([
            'code' => $code, 'name' => $name, 'lead_pipeline_id' => $pipelineId, 'probability' => 0, 'sort_order' => 1,
        ]);

        return (object) ['id' => $id];
    }
}
