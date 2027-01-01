<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Repositories\JobApplicationRepository;
use Webkul\Lead\Services\JobApplicationAccessService;
use Webkul\Lead\Services\JobApplicationService;
use Webkul\User\Services\ActiveRoleService;
use Webkul\User\Models\User;

class JobApplicationsTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    public function test_application_is_created_in_new_application_without_creating_a_sales_lead(): void
    {
        $creatorId = (int) DB::table('users')->value('id');
        $leadCount = DB::table('leads')->count();
        $application = JobApplicationFixture::create([
            'company_name' => 'Synthetic Test Company',
            'position' => 'Laravel Engineer',
            'developer_profile' => 'PHP',
            'country' => 'Pakistan',
            'application_date' => now()->toDateString(),
        ], $creatorId);

        $this->assertSame('new_application', $application->bucket);
        $this->assertNull($application->follow_up_mode);
        $this->assertSame(0, (int) $application->follow_up_attempt);
        $this->assertSame(0, $application->followUps()->count());
        $this->assertNull($application->next_follow_up_at);
        $this->assertSame($creatorId, (int) $application->creator_id);
        $this->assertSame($leadCount, DB::table('leads')->count());
        $this->assertSame(1, $application->activities()->count());
    }

    public function test_buckets_allow_direct_moves_and_audit_old_and_new_bucket(): void
    {
        $creatorId = (int) DB::table('users')->value('id');
        $service = app(JobApplicationService::class);
        $application = JobApplicationFixture::create([
            'company_name' => 'Synthetic Bucket Company',
            'position' => 'Engineer',
            'application_date' => now()->toDateString(),
        ], $creatorId);

        $service->update($application, ['bucket' => 'assessment']);
        $service->update($application, ['bucket' => 'interview']);
        $service->update($application, ['bucket' => 'won']);

        $fresh = $application->fresh('activities');
        $this->assertSame('won', $fresh->bucket);
        $this->assertSame(4, $fresh->activities->count());
        $bucketChanges = $fresh->activities->where('title', 'Job application bucket changed');
        $this->assertCount(3, $bucketChanges);
        $payload = json_decode((string) $bucketChanges->last()->additional, true);
        $this->assertSame('interview', $payload['old']['bucket']);
        $this->assertSame('won', $payload['new']['bucket']);
    }

    public function test_assignment_does_not_replace_original_creator(): void
    {
        $ids = DB::table('users')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id);
        $this->assertNotEmpty($ids);
        $service = app(JobApplicationService::class);
        $application = JobApplicationFixture::create([
            'company_name' => 'Synthetic Assignment Company',
            'position' => 'Engineer',
            'application_date' => now()->toDateString(),
        ], $ids[0]);

        $service->update($application, ['assigned_user_id' => $ids->last()]);

        $this->assertSame($ids[0], (int) $application->fresh()->creator_id);
        $this->assertSame($ids->last(), (int) $application->fresh()->assigned_user_id);
        $this->assertSame(1, JobApplication::query()->whereKey($application->id)->count());
    }

    public function test_regular_lge_assignment_scope_rejects_forged_create_and_update_requests(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $ownerId = $this->makeUser('Regular LGE Assignment Owner', [$jobsRoleId]);
        $unrelatedId = $this->makeUser('Unrelated LGE Assignment Target', [$jobsRoleId]);
        $application = $this->makeApplication($ownerId, null, 'Assignment Scope Existing Application');
        $this->actAsRoleUser($ownerId, $jobsRoleId);

        $this->post(route('admin.job_applications.store'), $this->creationPayload([
            'assigned_user_id' => $unrelatedId,
        ]))->assertForbidden();

        $this->put(route('admin.job_applications.update', $application->id), $this->applicationPayload([
            'bucket' => 'follow_up',
            'assigned_user_id' => $unrelatedId,
        ]))->assertForbidden();

        $fresh = $application->fresh();
        $this->assertSame($ownerId, (int) $fresh->creator_id);
        $this->assertNull($fresh->assigned_user_id);
        $this->assertSame(1, JobApplication::query()->count());
    }

    public function test_jobs_team_lead_can_assign_team_member_but_not_another_team_user(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $leadId = $this->makeUser('Assignment Jobs Team Lead', [$jobsRoleId], [$jobsRoleId]);
        $memberId = $this->makeUser('Authorized Jobs Assignment Member', [$jobsRoleId]);
        $otherTeamRoleId = $this->makeRole('Other Application Assignment Team', ['job_applications', 'job_applications.view', 'job_applications.create', 'job_applications.edit']);
        $otherTeamUserId = $this->makeUser('Other Team Assignment Target', [$otherTeamRoleId]);
        $application = $this->makeApplication($leadId, null, 'Jobs Team Assignment Application');
        $this->actAsRoleUser($leadId, $jobsRoleId);

        $this->put(route('admin.job_applications.update', $application->id), $this->applicationPayload([
            'bucket' => 'follow_up',
            'assigned_user_id' => $otherTeamUserId,
        ]))->assertForbidden();
        $this->assertNull($application->fresh()->assigned_user_id);

        $this->put(route('admin.job_applications.update', $application->id), $this->applicationPayload([
            'bucket' => 'follow_up',
            'assigned_user_id' => $memberId,
        ]))->assertRedirect();
        $this->assertSame($memberId, (int) $application->fresh()->assigned_user_id);
        $this->assertSame($leadId, (int) $application->fresh()->creator_id);
    }

    public function test_assignment_scope_changes_with_active_role_and_admin_can_assign_any_existing_user(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $salesRoleId = $this->makeRole('Non Jobs Assignment Role', ['job_applications', 'job_applications.view', 'job_applications.create', 'job_applications.edit']);
        $dualLeadId = $this->makeUser('Dual Role Assignment Team Lead', [$jobsRoleId, $salesRoleId], [$jobsRoleId, $salesRoleId]);
        $memberId = $this->makeUser('Jobs Team Assignment Scope Member', [$jobsRoleId]);
        $application = $this->makeApplication($dualLeadId, null, 'Role Scoped Assignment');

        $this->actAsRoleUser($dualLeadId, $jobsRoleId);
        $this->put(route('admin.job_applications.update', $application->id), $this->applicationPayload([
            'bucket' => 'follow_up',
            'assigned_user_id' => $memberId,
        ]))->assertRedirect();
        $this->assertSame($memberId, (int) $application->fresh()->assigned_user_id);

        $this->actAsRoleUser($dualLeadId, $salesRoleId);
        $this->put(route('admin.job_applications.update', $application->id), $this->applicationPayload([
            'bucket' => 'follow_up',
            'assigned_user_id' => $memberId,
        ]))->assertForbidden();
        $this->assertSame($memberId, (int) $application->fresh()->assigned_user_id);

        $adminRoleId = $this->makeRole('Unrestricted Assignment Administrator', [], 'all');
        $adminId = $this->makeUser('Unrestricted Assignment Admin', [$adminRoleId]);
        $this->actAsRoleUser($adminId, $adminRoleId);
        $this->post(route('admin.job_applications.store'), $this->creationPayload([
            'assigned_user_id' => $memberId,
        ]))->assertRedirect();

        $adminCreated = JobApplication::query()->latest('id')->firstOrFail();
        $this->assertSame($memberId, (int) $adminCreated->assigned_user_id);
        $this->assertSame($adminId, (int) $adminCreated->creator_id);
    }

    public function test_important_detail_edits_are_recorded_in_application_activity_history(): void
    {
        $creatorId = (int) DB::table('users')->value('id');
        $service = app(JobApplicationService::class);
        $application = JobApplicationFixture::create([
            'company_name' => 'Synthetic Audit Company',
            'position' => 'Junior Engineer',
            'application_date' => now()->toDateString(),
        ], $creatorId);

        $service->update($application, ['position' => 'Senior Engineer']);

        $activity = $application->fresh('activities')->activities->firstWhere('title', 'Job application details updated');
        $this->assertNotNull($activity);
        $payload = json_decode((string) $activity->additional, true);
        $this->assertSame('Junior Engineer', $payload['old']['fields']['position']);
        $this->assertSame('Senior Engineer', $payload['new']['fields']['position']);
    }

    public function test_model_has_no_sales_lead_relationship_or_table_alias(): void
    {
        $this->assertSame('job_applications', (new JobApplication())->getTable());
        $this->assertSame(['new_application', 'follow_up', 'interview', 'assessment', 'won', 'lost'], JobApplication::BUCKETS);
    }

    public function test_module_access_is_granted_only_by_the_active_role_job_application_permission(): void
    {
        $user = User::query()->with(['roles', 'role'])->findOrFail((int) DB::table('users')->value('id'));
        $role = $user->roles->first() ?? $user->role;
        $this->assertNotNull($role);
        $role->update(['permission_type' => 'custom', 'permissions' => ['job_applications']]);
        $this->actingAs($user, 'user')->withSession([ActiveRoleService::SESSION_KEY => (int) $role->id]);

        $this->get(route('admin.job_applications.index'))->assertOk();
        $this->get(route('admin.job_applications.index', ['view_type' => 'kanban']))->assertOk();
        $application = JobApplication::query()->create([
            'company_name' => 'Read Only Bucket Application',
            'job_id' => 'NOSRC_NODEV_LEGACY-TEST',
            'external_job_id' => 'LEGACY-TEST',
            'position' => 'QA Engineer',
            'application_date' => now()->toDateString(),
            'bucket' => 'follow_up',
            'creator_id' => $user->id,
        ]);
        $this->postJson(route('admin.job_applications.transition', $application->id), ['bucket' => 'lost', 'loss_reason' => 'other'])->assertForbidden();
        $this->assertSame('follow_up', $application->fresh()->bucket);
        $this->post(route('admin.job_applications.store'), [])->assertUnauthorized();
        $this->assertSame(1, JobApplication::query()->whereKey($application->id)->count());
    }

    public function test_authorized_http_workflow_creates_edits_searches_and_moves_buckets_directly(): void
    {
        $user = User::query()->with(['roles', 'role'])->findOrFail((int) DB::table('users')->value('id'));
        $role = $user->roles->first() ?? $user->role;
        $role->update(['permission_type' => 'custom', 'permissions' => [
            'job_applications', 'job_applications.view', 'job_applications.create', 'job_applications.edit',
        ]]);
        $this->actingAs($user, 'user')->withSession([ActiveRoleService::SESSION_KEY => (int) $role->id]);
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $developerId = $this->makeUser('HTTP Workflow Developer', [$developerRoleId]);
        $developerName = User::query()->findOrFail($developerId)->name;

        $this->post(route('admin.job_applications.store'), [
            'company_name' => 'Synthetic HTTP Company',
            'external_job_id' => 'HTTP-001',
            'job_source_id' => JobApplicationFixture::source(),
            'position' => 'Backend Developer',
            'developer_profile' => $developerName,
            'country' => 'Pakistan',
            'application_date' => now()->toDateString(),
            'job_description' => 'Build and maintain backend services.',
            'follow_up_mode' => 'auto',
        ])->assertRedirect();

        $application = JobApplication::query()->firstOrFail();
        $this->get(route('admin.job_applications.show', $application->id))->assertOk();
        $this->get(route('admin.job_applications.index', ['view_type' => 'kanban']))
            ->assertOk()
            ->assertSee('v-job-applications-pipeline')
            ->assertSee('draggable')
            ->assertSee('Synthetic HTTP Company');
        $this->get(route('admin.job_applications.index', ['company_name' => 'Synthetic HTTP Company']))->assertOk();
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')->get(route('admin.job_applications.index'))->assertOk();
        $this->assertSame(1, app(\Webkul\Lead\Repositories\JobApplicationRepository::class)->query($user)->where('company_name', 'Synthetic HTTP Company')->count());
        $this->postJson(route('admin.job_applications.transition', $application->id), [
            'bucket' => 'follow_up',
            'follow_up_mode' => 'auto',
        ])->assertOk()->assertJsonPath('application.bucket', 'follow_up');
        $this->put(route('admin.job_applications.update', $application->id), [
            'company_name' => 'Synthetic HTTP Company',
            'position' => 'Backend Developer',
            'developer_profile' => $developerName,
            'country' => 'Pakistan',
            'application_date' => now()->toDateString(),
            'job_description' => 'Build and maintain backend services.',
        ])->assertRedirect();
        $this->assertSame('follow_up', $application->fresh()->bucket);
        $this->assertSame(2, $application->fresh('activities')->activities->count());
    }

    public function test_developer_profile_dropdown_only_accepts_active_developer_accounts_and_preserves_saved_profiles(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $ownerId = $this->makeUser('Profile Owner', [$jobsRoleId]);
        $developerId = $this->makeUser('Active Profile Developer', [$developerRoleId]);
        $dualRoleId = $this->makeUser('Dual Role Profile Developer', [$jobsRoleId, $developerRoleId]);
        $inactiveId = $this->makeUser('Inactive Profile Developer', [$developerRoleId]);
        DB::table('users')->where('id', $inactiveId)->update(['status' => 0]);

        $names = User::query()->whereIn('id', [$ownerId, $developerId, $dualRoleId, $inactiveId])->pluck('name', 'id');
        $this->actAsRoleUser($ownerId, $jobsRoleId);
        $this->get(route('admin.job_applications.create'))->assertOk()
            ->assertViewHas('developers', fn ($developers) =>
                $developers->pluck('id')->contains($developerId)
                && $developers->pluck('id')->contains($dualRoleId)
                && ! $developers->pluck('id')->contains($inactiveId)
                && ! $developers->pluck('id')->contains($ownerId))
            ->assertSee('Select Developer');

        foreach ([$names[$ownerId], $names[$inactiveId], 'Forged profile'] as $invalidProfile) {
            $this->postJson(route('admin.job_applications.store'), $this->creationPayload(['developer_profile' => $invalidProfile]))
                ->assertUnprocessable()->assertJsonValidationErrors('developer_profile');
        }
        $this->post(route('admin.job_applications.store'), $this->creationPayload(['developer_profile_user_id' => $developerId]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $application = JobApplication::query()->where('creator_id', $ownerId)->firstOrFail();
        $this->assertSame($names[$developerId], $application->developer_profile);
        $this->assertEquals($developerId, $application->developer_profile_user_id);
        $this->assertSame(0, $application->developerActivities()->count());

        // A historical name remains valid when editing this record, not on new applications.
        $application->update(['developer_profile' => 'Legacy Laravel profile', 'developer_profile_user_id' => null]);
        $this->get(route('admin.job_applications.edit', $application->id))->assertOk()
            ->assertSee('Legacy Laravel profile (saved profile)');
        $route = route('admin.job_applications.update', $application->id);
        $this->put($route, $this->applicationPayload(['developer_profile' => 'Legacy Laravel profile']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Legacy Laravel profile', $application->fresh()->developer_profile);
        $this->putJson($route, $this->applicationPayload(['developer_profile' => $names[$inactiveId]]))
            ->assertUnprocessable()->assertJsonValidationErrors('developer_profile');
        $this->put($route, $this->applicationPayload(['developer_profile' => $names[$dualRoleId]]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($names[$dualRoleId], $application->fresh()->developer_profile);
        $this->put($route, $this->applicationPayload(['developer_profile' => null]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($application->fresh()->developer_profile);
    }

    public function test_application_developer_preselects_new_activities_but_allows_an_override(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $ownerId = $this->makeUser('Activity Profile Owner', [$jobsRoleId]);
        $selectedId = $this->makeUser('Selected Activity Developer', [$developerRoleId]);
        $otherId = $this->makeUser('Alternate Activity Developer', [$developerRoleId]);
        $inactiveId = $this->makeUser('Unavailable Developer', [$developerRoleId]);
        DB::table('users')->where('id', $inactiveId)->update(['status' => 0]);
        DB::table('users')->whereIn('id', [$selectedId, $otherId])->update(['name' => 'Duplicate Developer Name']);
        $this->actAsRoleUser($ownerId, $jobsRoleId);

        foreach ([$ownerId, $inactiveId, 999999999, 0] as $invalid) {
            $this->postJson(route('admin.job_applications.store'), $this->creationPayload(['developer_profile_user_id' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('developer_profile_user_id');
        }
        $this->post(route('admin.job_applications.store'), $this->creationPayload([
            'developer_profile_user_id' => $selectedId,
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $application = JobApplication::query()->where('creator_id', $ownerId)->firstOrFail();
        $this->assertEquals($selectedId, $application->developer_profile_user_id);

        DB::table('users')->where('id', $selectedId)->update(['name' => 'Renamed Activity Developer']);
        $show = route('admin.job_applications.show', $application->id);
        $this->get($show)->assertOk()->assertViewHas('preferredDeveloperId', $selectedId);
        $this->getJson(route('admin.job_applications.index', ['view_type' => 'kanban', 'pipeline_data' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('buckets.new_application.0.preferred_developer_id', $selectedId);

        $this->post(route('admin.job_applications.developer_activities.store', $application->id), [
            'type' => 'interview', 'title' => 'Override Interview', 'assigned_developer_id' => $otherId,
            'scheduled_start' => now()->addDays(1)->toDateTimeString(),
            'scheduled_end' => now()->addDays(1)->addHour()->toDateTimeString(),
            'meeting_location' => 'Online',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals($otherId, $application->developerActivities()->firstOrFail()->assigned_developer_id);
        $this->assertEquals($selectedId, $application->fresh()->developer_profile_user_id);

        $this->postJson(route('admin.job_applications.transition', $application->id), [
            'bucket' => 'assessment', 'activity_title' => 'Override Assessment', 'assigned_developer_id' => $otherId,
            'assessment_url' => 'https://example.test/assessment', 'deadline' => now()->addDays(2)->toDateTimeString(),
        ])->assertOk();
        $this->assertEquals($otherId, $application->developerActivities()->where('type', 'assessment')->firstOrFail()->assigned_developer_id);
        $this->assertEquals($selectedId, $application->fresh()->developer_profile_user_id);

        DB::table('users')->where('id', $selectedId)->update(['status' => 0]);
        $this->get($show)->assertOk()->assertViewHas('preferredDeveloperId', fn ($value) => $value === null);

        $legacy = $this->makeApplication($ownerId, null, 'Legacy Name Match');
        $legacy->update(['developer_profile' => 'Duplicate Developer Name']);
        $this->get(route('admin.job_applications.show', $legacy->id))->assertOk()->assertViewHas('preferredDeveloperId', $otherId);
        $duplicateId = $this->makeUser('Another Duplicate', [$developerRoleId]);
        DB::table('users')->where('id', $duplicateId)->update(['name' => 'Duplicate Developer Name']);
        $this->get(route('admin.job_applications.show', $legacy->id))->assertOk()
            ->assertViewHas('preferredDeveloperId', fn ($value) => $value === null);
    }

    public function test_personal_default_developer_is_saved_and_used_only_for_new_applications(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $ownerId = $this->makeUser('Default Profile Owner', [$jobsRoleId]);
        $otherOwnerId = $this->makeUser('Another Profile Owner', [$jobsRoleId]);
        $firstId = $this->makeUser('Preferred Developer', [$developerRoleId]);
        $secondId = $this->makeUser('Alternative Developer', [$jobsRoleId, $developerRoleId]);
        $inactiveId = $this->makeUser('Inactive Default Developer', [$developerRoleId]);
        DB::table('users')->where('id', $inactiveId)->update(['status' => 0]);
        $names = User::query()->whereIn('id', [$firstId, $secondId])->pluck('name', 'id');
        $this->actAsRoleUser($ownerId, $jobsRoleId);

        $route = route('admin.job_applications.default_developer.update');
        $this->get(route('admin.job_applications.index'))->assertOk()->assertSee('My Default Developer Profile');
        $this->get(route('admin.job_applications.create'))->assertOk()
            ->assertViewHas('defaultDeveloperProfile', fn ($value) => $value === null);
        foreach ([$ownerId, $inactiveId, 999999999] as $invalidId) {
            $this->patchJson($route, ['default_developer_id' => $invalidId])
                ->assertUnprocessable()->assertJsonValidationErrors('default_developer_id');
        }
        $this->patch($route, ['default_developer_id' => $firstId, 'user_id' => $otherOwnerId])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals($firstId, User::query()->findOrFail($ownerId)->default_job_developer_id);
        $this->assertNull(User::query()->findOrFail($otherOwnerId)->default_job_developer_id);
        $this->get(route('admin.job_applications.create'))->assertOk()
            ->assertViewHas('defaultDeveloperProfile', $names[$firstId]);

        foreach ([
            ['company_name' => 'Application with personal default'],
            ['company_name' => 'Application with override', 'developer_profile' => $names[$secondId]],
                    ] as $index => $fields) {
            $this->post(route('admin.job_applications.store'), $this->creationPayload($fields))
                ->assertRedirect()->assertSessionHasNoErrors();
            $application = JobApplication::query()->where('company_name', $fields['company_name'])->firstOrFail();
            $this->assertSame([$names[$firstId], $names[$secondId]][$index], $application->developer_profile);
            $this->assertSame(0, $application->developerActivities()->count());
        }
        $this->postJson(route('admin.job_applications.store'), $this->creationPayload(['developer_profile' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('developer_profile_user_id');
        $application = JobApplication::query()->where('company_name', 'Application with override')->firstOrFail();
        $this->get(route('admin.job_applications.edit', $application->id))->assertOk()
            ->assertViewHas('application', fn ($record) => $record->developer_profile === $names[$secondId]);
        $this->assertEquals($firstId, User::query()->findOrFail($ownerId)->default_job_developer_id);

        $this->actAsRoleUser($otherOwnerId, $jobsRoleId);
        $this->get(route('admin.job_applications.create'))->assertOk()
            ->assertViewHas('defaultDeveloperProfile', fn ($value) => $value === null);
        $this->patch($route, ['default_developer_id' => $secondId])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals($secondId, User::query()->findOrFail($otherOwnerId)->default_job_developer_id);
        $this->assertEquals($firstId, User::query()->findOrFail($ownerId)->default_job_developer_id);

        $this->actAsRoleUser($ownerId, $jobsRoleId);
        DB::table('users')->where('id', $firstId)->update(['name' => 'Renamed Preferred Developer']);
        $this->get(route('admin.job_applications.create'))->assertOk()->assertViewHas('defaultDeveloperProfile', 'Renamed Preferred Developer');
        DB::table('users')->where('id', $firstId)->update(['status' => 0]);
        $this->get(route('admin.job_applications.create'))->assertOk()
            ->assertViewHas('defaultDeveloperProfile', fn ($value) => $value === null);
        $this->patch($route, ['default_developer_id' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(User::query()->findOrFail($ownerId)->default_job_developer_id);

        $this->actAsRoleUser($secondId, $developerRoleId);
        $this->patchJson($route, ['default_developer_id' => $secondId])->assertUnauthorized();
    }

    public function test_creation_requires_a_job_description_link_or_details(): void
    {
        $roleId = $this->jobsRoleId();
        $userId = $this->makeUser('JD Validation Creator', [$roleId]);
        $this->actAsRoleUser($userId, $roleId);
        $route = route('admin.job_applications.store');
        $base = $this->creationPayload();
        unset($base['job_description']);
        $count = JobApplication::query()->count();

        foreach ([
            [],
            ['job_description' => '   ', 'job_description_url' => '   '],
            ['job_description' => null, 'job_description_url' => null, 'application_url' => 'https://example.test/apply'],
        ] as $invalid) {
            $this->postJson($route, array_replace($base, $invalid))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['job_description', 'job_description_url']);
        }
        $this->postJson($route, array_replace($base, ['job_description' => 'Valid details', 'job_description_url' => 'not-a-url']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('job_description_url');
        $this->assertSame($count, JobApplication::query()->count());

        foreach ([
            ['job_description_url' => 'https://example.test/job'],
            ['job_description' => 'Build backend services.'],
            ['job_description' => 'Build frontend services.', 'job_description_url' => 'https://example.test/another-job'],
        ] as $index => $valid) {
            $company = 'JD Valid Application '.$index;
            $this->post($route, array_replace($base, $valid, ['company_name' => $company, 'external_job_id' => 'JD-'.$index]))
                ->assertRedirect()
                ->assertSessionHasNoErrors();
            $application = JobApplication::query()->where('company_name', $company)->firstOrFail();
            $this->assertSame($valid['job_description'] ?? null, $application->job_description);
            $this->assertSame($valid['job_description_url'] ?? null, $application->job_description_url);
        }
        $this->assertSame($count + 3, JobApplication::query()->count());
    }

    public function test_update_requires_at_least_one_job_description_and_allows_switching_fields(): void
    {
        $roleId = $this->jobsRoleId();
        $userId = $this->makeUser('JD Validation Editor', [$roleId]);
        $application = $this->makeApplication($userId, null, 'Existing JD Application');
        $this->actAsRoleUser($userId, $roleId);
        $route = route('admin.job_applications.update', $application->id);
        $payload = $this->applicationPayload(['company_name' => $application->company_name]);

        $this->putJson($route, array_replace($payload, ['job_description' => null, 'job_description_url' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['job_description', 'job_description_url']);

        $this->put($route, array_replace($payload, ['job_description' => 'Job details', 'job_description_url' => null]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('Job details', $application->fresh()->job_description);

        $this->put($route, array_replace($payload, ['job_description' => null, 'job_description_url' => 'https://example.test/job']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertNull($application->fresh()->job_description);
        $this->assertSame('https://example.test/job', $application->fresh()->job_description_url);

        $this->putJson($route, array_replace($payload, ['job_description' => '  ', 'job_description_url' => '']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['job_description', 'job_description_url']);
        $this->assertSame('https://example.test/job', $application->fresh()->job_description_url);
    }

    public function test_lge_jobs_role_is_separate_and_has_only_job_application_permissions(): void
    {
        $jobsRole = DB::table('roles')->where('name', 'LGE – Jobs')->first();
        $this->assertNotNull($jobsRole, 'The LGE – Jobs role migration must provision the role.');
        $this->assertSame('custom', $jobsRole->permission_type);
        $this->assertContains('job_applications', json_decode($jobsRole->permissions, true));
        $this->assertContains('job_applications.view', json_decode($jobsRole->permissions, true));
        $this->assertContains('job_applications.create', json_decode($jobsRole->permissions, true));
        $this->assertContains('job_applications.edit', json_decode($jobsRole->permissions, true));
        $this->assertNotContains('dashboard', json_decode($jobsRole->permissions, true));
        $this->assertNotContains('role_dashboard_calendar_view', json_decode($jobsRole->permissions, true));

        $existingRoleAssignments = DB::table('user_roles')->where('role_id', $jobsRole->id)->orderBy('user_id')->pluck('user_id')->all();
        $roleMigration = require base_path('packages/Webkul/Lead/src/Database/Migrations/2026_12_23_000003_create_lge_jobs_role.php');
        $roleMigration->up();
        $this->assertSame(1, DB::table('roles')->whereRaw('LOWER(TRIM(name)) = ?', ['lge – jobs'])->count());
        $this->assertSame($existingRoleAssignments, DB::table('user_roles')->where('role_id', $jobsRole->id)->orderBy('user_id')->pluck('user_id')->all());

        $salesRole = DB::table('roles')->whereRaw('LOWER(TRIM(name)) = ?', ['lge'])->first();
        if ($salesRole && $salesRole->permission_type !== 'all') {
            $salesPermissions = json_decode($salesRole->permissions ?? '[]', true) ?: [];
            $this->assertNotContains('job_applications', $salesPermissions);
            $this->assertNotContains('job_applications.view', $salesPermissions);
        }
    }

    public function test_user_editor_assigns_both_roles_and_role_specific_team_lead_status(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $salesRoleId = $this->makeRole('LGE Sales Assignment Test', ['lge_dashboard']);
        $adminRoleId = $this->makeRole('Role Assignment Test Administrator', [], 'all');
        $adminId = $this->makeUser('Role Assignment Administrator', [$adminRoleId]);
        $this->actAsRoleUser($adminId, $adminRoleId);

        $payload = [
            'name' => 'Dual Workflow User',
            'email' => 'dual-workflow-'.uniqid().'@example.test',
            'password' => 'secret123',
            'confirm_password' => 'secret123',
            'role_ids' => [$salesRoleId, $jobsRoleId],
            'role_id' => $salesRoleId,
            'tl_role_ids' => [$salesRoleId],
            'status' => 1,
            'view_permission' => 'individual',
            'groups' => [],
            'source_ids' => [],
            'organization_ids' => [],
        ];

        $this->withHeader('Accept', 'application/json')
            ->post(route('admin.settings.users.store'), array_replace($payload, ['tl_role_ids' => [999999]]))
            ->assertUnprocessable();
        $this->assertSame(0, DB::table('users')->where('email', $payload['email'])->count());

        $response = $this->post(route('admin.settings.users.store'), $payload)->assertOk();
        $createdUserId = (int) $response->json('data.id');
        $this->assertNotSame(0, $createdUserId);
        $this->assertEqualsCanonicalizing([$salesRoleId, $jobsRoleId], DB::table('user_roles')->where('user_id', $createdUserId)->pluck('role_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(1, (int) DB::table('user_roles')->where('user_id', $createdUserId)->where('role_id', $salesRoleId)->value('is_tl'));
        $this->assertSame(0, (int) DB::table('user_roles')->where('user_id', $createdUserId)->where('role_id', $jobsRoleId)->value('is_tl'));

        $createdUser = User::query()->findOrFail($createdUserId);
        app(ActiveRoleService::class)->activateRole($jobsRoleId, $createdUser, false);
        $this->assertTrue($createdUser->hasPermission('job_applications.view'));
        app(ActiveRoleService::class)->activateRole($salesRoleId, $createdUser, false);
        $this->assertFalse($createdUser->hasPermission('job_applications.view'));
    }

    public function test_assigned_user_visibility_is_or_scoped_and_direct_id_endpoints_are_hidden(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $creatorId = $this->makeUser('Application Creator', [$jobsRoleId]);
        $assignedId = $this->makeUser('Application Assignee', [$jobsRoleId]);
        $otherId = $this->makeUser('Unrelated Jobs User', [$jobsRoleId]);

        $createdByMember = $this->makeApplication($creatorId, null, 'Created by member');
        $assignedToMember = $this->makeApplication($otherId, $assignedId, 'Assigned to member');
        $unrelated = $this->makeApplication($otherId, null, 'Unrelated private application');
        $reassignedCreator = $this->makeApplication($creatorId, $otherId, 'Creator keeps visibility');

        $this->actAsRoleUser($assignedId, $jobsRoleId);
        $this->get(route('admin.job_applications.index'))->assertOk();
        $visible = app(\Webkul\Lead\Repositories\JobApplicationRepository::class)->query(User::query()->findOrFail($assignedId))->pluck('company_name')->all();
        $this->assertContains('Assigned to member', $visible);
        $this->assertNotContains('Created by member', $visible);
        $this->assertNotContains('Unrelated private application', $visible);
        $this->get(route('admin.job_applications.index', ['view_type' => 'kanban']))->assertOk()->assertDontSee('Unrelated private application');

        $this->get(route('admin.job_applications.show', $assignedToMember->id))->assertOk();
        $this->get(route('admin.job_applications.show', $unrelated->id))->assertNotFound();
        $this->get(route('admin.job_applications.edit', $unrelated->id))->assertNotFound();
        $this->put(route('admin.job_applications.update', $unrelated->id), [])->assertNotFound();
        $this->postJson(route('admin.job_applications.transition', $unrelated->id), ['bucket' => 'lost', 'loss_reason' => 'other'])->assertNotFound();
        $this->assertSame('new_application', $unrelated->fresh()->bucket);

        $this->actAsRoleUser($creatorId, $jobsRoleId);
        $this->get(route('admin.job_applications.show', $reassignedCreator->id))->assertOk();
        $this->get(route('admin.job_applications.show', $createdByMember->id))->assertOk();
    }

    public function test_lge_jobs_team_lead_sees_team_creators_and_assignees_but_not_unrelated_records(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $leadId = $this->makeUser('Jobs Team Lead', [$jobsRoleId], [$jobsRoleId]);
        $memberId = $this->makeUser('Jobs Team Member', [$jobsRoleId]);
        $otherRoleId = $this->makeRole('Outside Jobs Team Role', ['job_applications', 'job_applications.view']);
        $otherId = $this->makeUser('Outside Jobs Team', [$otherRoleId]);

        $teamCreated = $this->makeApplication($memberId, null, 'Team member created');
        $teamAssigned = $this->makeApplication($otherId, $memberId, 'Team member assigned');
        $outside = $this->makeApplication($otherId, null, 'Outside team application');

        $this->actAsRoleUser($leadId, $jobsRoleId);
        $this->get(route('admin.job_applications.index'))->assertOk();
        $visible = app(\Webkul\Lead\Repositories\JobApplicationRepository::class)->query(User::query()->findOrFail($leadId))->pluck('company_name')->all();
        $this->assertContains('Team member created', $visible);
        $this->assertContains('Team member assigned', $visible);
        $this->assertNotContains('Outside team application', $visible);
        $this->get(route('admin.job_applications.show', $teamCreated->id))->assertOk();
        $this->get(route('admin.job_applications.show', $teamAssigned->id))->assertOk();
        $this->get(route('admin.job_applications.show', $outside->id))->assertNotFound();
    }

    public function test_team_lead_flag_and_job_permissions_follow_the_active_assigned_role(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $salesRoleId = $this->makeRole('LGE Sales Scope Test', ['lge_dashboard']);
        $memberId = $this->makeUser('Dual Role Member', [$salesRoleId, $jobsRoleId], [$salesRoleId]);
        $teammateId = $this->makeUser('Jobs Role Teammate', [$jobsRoleId]);
        $ownApplication = $this->makeApplication($memberId, null, 'Dual role own application');
        $teamApplication = $this->makeApplication($teammateId, null, 'Jobs teammate application');

        $this->actAsRoleUser($memberId, $salesRoleId);
        $this->get(route('admin.job_applications.index'))->assertUnauthorized();

        $this->actAsRoleUser($memberId, $jobsRoleId);
        $this->get(route('admin.job_applications.index'))->assertOk();
        $visible = app(\Webkul\Lead\Repositories\JobApplicationRepository::class)->query(User::query()->findOrFail($memberId))->pluck('company_name')->all();
        $this->assertContains('Dual role own application', $visible);
        $this->assertNotContains('Jobs teammate application', $visible);
        $this->get(route('admin.job_applications.show', $ownApplication->id))->assertOk();
        $this->get(route('admin.job_applications.show', $teamApplication->id))->assertNotFound();

        $explicitSalesRoleId = $this->makeRole('LGE Sales Explicit Jobs Permission Test', ['job_applications', 'job_applications.view']);
        $explicitSalesLeadId = $this->makeUser('Sales Team Lead With Explicit Jobs View', [$explicitSalesRoleId], [$explicitSalesRoleId]);
        $outsideJobsMemberId = $this->makeUser('Jobs Teammate Outside Sales Role', [$jobsRoleId]);
        $salesLeadOwn = $this->makeApplication($explicitSalesLeadId, null, 'Sales lead own application');
        $salesLeadCannotSeeJobsTeam = $this->makeApplication($outsideJobsMemberId, null, 'LGE Jobs-only teammate application');

        $this->actAsRoleUser($explicitSalesLeadId, $explicitSalesRoleId);
        $this->get(route('admin.job_applications.show', $salesLeadOwn->id))->assertOk();
        $this->get(route('admin.job_applications.show', $salesLeadCannotSeeJobsTeam->id))->assertNotFound();
    }

    public function test_administrator_and_closer_visibility_requires_active_role_permissions(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $creatorId = $this->makeUser('Private Application Creator', [$jobsRoleId]);
        $closerRoleId = $this->makeRole('Lead Closer Access Test', ['job_applications', 'job_applications.view']);
        $closerId = $this->makeUser('Explicit Jobs Closer', [$closerRoleId]);
        $assignedApplication = $this->makeApplication($creatorId, $closerId, 'Closer assigned application');
        $privateApplication = $this->makeApplication($creatorId, null, 'Creator only application');
        $this->actAsRoleUser($closerId, $closerRoleId);
        $this->get(route('admin.job_applications.show', $assignedApplication->id))->assertOk();
        $this->get(route('admin.job_applications.show', $privateApplication->id))->assertNotFound();

        $noPermissionRoleId = $this->makeRole('Closer Without Jobs Permission', ['lead_clouser_dashboard']);
        $noPermissionCloserId = $this->makeUser('Unpermitted Closer', [$noPermissionRoleId]);
        $this->actAsRoleUser($noPermissionCloserId, $noPermissionRoleId);
        $this->get(route('admin.job_applications.index'))->assertUnauthorized();
        $this->get(route('admin.job_applications.index', ['view_type' => 'kanban']))->assertUnauthorized();
        $this->get(route('admin.job_applications.show', $privateApplication->id))->assertUnauthorized();
        $this->get(route('admin.job_applications.edit', $privateApplication->id))->assertForbidden();
        $this->put(route('admin.job_applications.update', $privateApplication->id), [])->assertForbidden();
        $this->postJson(route('admin.job_applications.transition', $privateApplication->id), ['bucket' => 'lost', 'loss_reason' => 'other'])->assertForbidden();

        $adminRoleId = $this->makeRole('Integration Jobs Administrator', [], 'all');
        $adminId = $this->makeUser('Jobs Administrator', [$adminRoleId]);
        $this->actAsRoleUser($adminId, $adminRoleId);
        $this->get(route('admin.job_applications.index'))->assertOk();
        $this->get(route('admin.job_applications.index', ['view_type' => 'kanban']))->assertOk();
        $this->get(route('admin.job_applications.show', $privateApplication->id))->assertOk();
    }

    public function test_visibility_query_plan_has_creator_and_assignee_index_candidates(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $userId = $this->makeUser('Query Plan Jobs User', [$jobsRoleId]);
        $this->actAsRoleUser($userId, $jobsRoleId);

        $query = app(JobApplicationRepository::class)
            ->query()
            ->where('bucket', 'follow_up')
            ->orderByDesc('application_date')
            ->limit(25);
        $plan = DB::select('EXPLAIN '.$query->toSql(), $query->getBindings());
        $applicationsPlan = collect($plan)->firstWhere('table', 'job_applications');

        $this->assertNotNull($applicationsPlan);
        $this->assertStringContainsString('creator_id_bucket', (string) $applicationsPlan->possible_keys);
        $this->assertStringContainsString('assigned_user_id_bucket', (string) $applicationsPlan->possible_keys);
    }

    public function test_job_follow_up_policy_schedules_three_five_and_seven_day_intervals_independently(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('LGE Jobs Follow-up Owner', [$jobsRoleId]);
        $application = $this->makeApplication($lgeId, null, 'Independent Follow-up Workflow');
        $this->actAsRoleUser($lgeId, $jobsRoleId);

        $this->postJson(route('admin.job_applications.transition', $application->id), [
            'bucket' => 'follow_up',
            'follow_up_mode' => 'auto',
        ])->assertOk()->assertJsonPath('application.bucket', 'follow_up');

        $first = $application->fresh()->followUps()->where('status', 'pending')->firstOrFail();
        $this->assertSame(1, (int) $first->attempt_number);
        $this->assertEquals(now()->addDays(3)->format('Y-m-d H:i'), $first->scheduled_at->format('Y-m-d H:i'));

        $pipeline = $this->getJson(route('admin.job_applications.index', ['view_type' => 'kanban', 'pipeline_data' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $card = collect($pipeline->json('buckets.follow_up'))->firstWhere('id', $application->id);
        $this->assertSame($first->id, (int) $card['pending_follow_up_id']);
        $this->assertSame(0, (int) $card['follow_up_attempt']);

        $url = route('admin.job_applications.follow_ups.complete', [$application->id, $first->id]);
        $this->postJson($url, ['notes' => 'First contact completed.'])
            ->assertOk()->assertJsonPath('application.follow_up_attempt', 1);
        $this->postJson($url, ['notes' => 'Duplicate'])->assertConflict();
        $this->assertSame('First contact completed.', $first->fresh()->notes);
        $second = $application->fresh()->followUps()->where('attempt_number', 2)->firstOrFail();
        $this->assertEquals(now()->addDays(5)->format('Y-m-d H:i'), $second->scheduled_at->format('Y-m-d H:i'));

        $this->postJson(route('admin.job_applications.follow_ups.complete', [$application->id, $second->id]), ['notes' => 'Second contact completed.'])
            ->assertOk()->assertJsonPath('application.follow_up_attempt', 2);
        $third = $application->fresh()->followUps()->where('attempt_number', 3)->firstOrFail();
        $this->assertEquals(now()->addDays(7)->format('Y-m-d H:i'), $third->scheduled_at->format('Y-m-d H:i'));

        $this->postJson(route('admin.job_applications.follow_ups.complete', [$application->id, $third->id]), ['notes' => 'Final contact completed.'])
            ->assertOk()->assertJsonPath('application.follow_up_attempt', 3)
            ->assertJsonPath('application.next_follow_up_at', null)
            ->assertJsonPath('application.pending_follow_up_id', null);
        $fresh = $application->fresh();
        $this->assertSame('follow_up', $fresh->bucket);
        $this->assertNull($fresh->next_follow_up_at);
        $this->assertSame(3, (int) $fresh->follow_up_attempt);
        $this->assertSame(3, $fresh->followUps()->where('status', 'completed')->count());
    }

    public function test_follow_up_completion_respects_access_current_attempt_and_stage(): void
    {
        $role = $this->jobsRoleId();
        $creator = $this->makeUser('Follow-up Creator', [$role]);
        $assignee = $this->makeUser('Follow-up Assignee', [$role]);
        $outsider = $this->makeUser('Follow-up Outsider', [$role]);
        $service = app(JobApplicationService::class);
        $actor = User::query()->findOrFail($creator);
        $application = $service->transition($this->makeApplication($creator, $assignee, 'Follow-up authorization test'), 'follow_up', ['follow_up_mode' => 'auto'], $actor);
        $other = $service->transition($this->makeApplication($outsider, null, 'Unrelated follow-up'), 'follow_up', ['follow_up_mode' => 'auto'], User::query()->findOrFail($outsider));
        $pending = $application->followUps()->firstOrFail();
        $url = route('admin.job_applications.follow_ups.complete', [$application->id, $pending->id]);

        $this->actAsRoleUser($outsider, $role);
        $this->postJson($url)->assertNotFound();
        $readOnlyRole = $this->makeRole('Read-only Follow-up', ['job_applications', 'job_applications.view']);
        $readOnly = $this->makeUser('Follow-up Viewer', [$readOnlyRole]);
        $readOnlyApplication = $service->transition($this->makeApplication($readOnly, null, 'Read-only follow-up'), 'follow_up', ['follow_up_mode' => 'auto'], User::query()->findOrFail($readOnly));
        $this->actAsRoleUser($readOnly, $readOnlyRole);
        $this->postJson(route('admin.job_applications.follow_ups.complete', [$readOnlyApplication->id, $readOnlyApplication->followUps()->firstOrFail()->id]))->assertForbidden();

        $this->actAsRoleUser($assignee, $role);
        $this->postJson(route('admin.job_applications.follow_ups.complete', [$application->id, $other->followUps()->firstOrFail()->id]))->assertNotFound();
        $this->postJson($url, ['next_follow_up_at' => now()->addDay()->toDateTimeString()])->assertUnprocessable();
        $this->assertSame('pending', $pending->fresh()->status);

        $response = $this->postJson($url)->assertOk()->assertJsonPath('application.follow_up_attempt', 1);
        $next = $application->followUps()->where('status', 'pending')->firstOrFail();
        $this->assertSame($next->id, (int) $response->json('application.pending_follow_up_id'));
        $this->assertSame($assignee, (int) $pending->fresh()->completed_by);
        $this->postJson(route('admin.job_applications.transition', $application->id), ['bucket' => 'lost', 'loss_reason' => 'other'])->assertOk();
        $this->postJson(route('admin.job_applications.follow_ups.complete', [$application->id, $next->id]))->assertConflict();
        $this->assertSame(1, (int) $application->fresh()->follow_up_attempt);
    }

    public function test_manual_follow_up_completion_can_schedule_next_date_without_resetting_attempts(): void
    {
        $role = $this->jobsRoleId();
        $owner = $this->makeUser('Manual Follow-up Creator', [$role]);
        $this->actAsRoleUser($owner, $role);
        $application = $this->makeApplication($owner, null, 'Manual follow-up completion');
        $this->postJson(route('admin.job_applications.transition', $application->id), [
            'bucket' => 'follow_up', 'follow_up_mode' => 'manual',
            'next_follow_up_at' => now()->addDay()->toDateTimeString(),
        ])->assertOk();
        $first = $application->followUps()->where('status', 'pending')->firstOrFail();
        $url = route('admin.job_applications.follow_ups.complete', [$application->id, $first->id]);
        $this->postJson($url, ['next_follow_up_at' => now()->subDay()->toDateTimeString()])->assertUnprocessable();
        $date = now()->addDays(2)->toDateTimeString();
        $this->postJson($url, ['next_follow_up_at' => $date])->assertOk()->assertJsonPath('application.follow_up_attempt', 1);
        $next = $application->followUps()->where('status', 'pending')->firstOrFail();
        $this->assertSame(2, (int) $next->attempt_number);
        $this->assertSame($date, $next->scheduled_at->toDateTimeString());
        $this->postJson(route('admin.job_applications.follow_ups.complete', [$application->id, $next->id]))
            ->assertOk()->assertJsonPath('application.follow_up_attempt', 2)->assertJsonPath('application.next_follow_up_at', null);
        $this->assertSame('manual', $application->fresh()->follow_up_mode);
        $this->assertSame(2, $application->followUps()->where('status', 'completed')->count());
    }

    public function test_new_application_starts_in_new_application_bucket_without_follow_up_date(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('LGE Jobs New App Owner', [$jobsRoleId]);
        $this->actAsRoleUser($lgeId, $jobsRoleId);

        $this->post(route('admin.job_applications.store'), $this->creationPayload([
            'company_name' => 'New Application Bucket Company',
        ]))->assertRedirect();

        $application = JobApplication::query()->where('company_name', 'New Application Bucket Company')->firstOrFail();
        $this->assertSame('new_application', $application->bucket);
        $this->assertNull($application->follow_up_mode);
        $this->assertNull($application->next_follow_up_at);
        $this->assertSame(0, $application->followUps()->count());
    }

    public function test_new_application_older_than_one_month_is_archived_and_restorable_in_admin(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Archive Test LGE User', [$jobsRoleId]);
        $admin = User::query()->with(['roles', 'role'])->findOrFail((int) DB::table('users')->value('id'));

        $stale = $this->makeApplication($lgeId, null, 'Stale New Application');
        $fresh = $this->makeApplication($lgeId, null, 'Fresh New Application');
        $inFollowUp = app(JobApplicationService::class)->transition(
            $this->makeApplication($lgeId, null, 'Stale Follow-up Application'),
            'follow_up',
            ['follow_up_mode' => 'auto'],
            User::query()->findOrFail($lgeId)
        );

        DB::table('job_applications')->where('id', $stale->id)->update(['updated_at' => now()->subMonth()->subDay()]);
        DB::table('activities')->whereIn('id', $stale->activities()->pluck('activities.id'))->update(['created_at' => now()->subMonth()->subDay(), 'updated_at' => now()->subMonth()->subDay()]);
        DB::table('job_applications')->where('id', $inFollowUp->id)->update(['updated_at' => now()->subMonth()->subDay()]);

        $this->artisan('job-applications:archive-expired')->assertSuccessful();

        $this->assertNotNull($stale->fresh()->archived_at);
        $this->assertNull($fresh->fresh()->archived_at);
        $this->assertNull($inFollowUp->fresh()->archived_at);

        $this->actAsRoleUser($lgeId, $jobsRoleId);
        $this->assertSame(0, app(\Webkul\Lead\Repositories\JobApplicationRepository::class)->query()->whereKey($stale->id)->count());

        $adminRole = $admin->roles->first() ?? $admin->role;
        $this->actingAs($admin, 'user')->withSession([ActiveRoleService::SESSION_KEY => (int) $adminRole->id]);
        $this->get(route('admin.settings.archived_leads.index', ['tab' => 'job_applications']))->assertOk()->assertSee('Archived Job Applications');
        $this->getJson(route('admin.settings.archived_leads.job_applications.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('Stale New Application');

        $this->postJson(route('admin.settings.archived_leads.job_applications.restore', $stale->id))->assertOk();
        $this->assertNull($stale->fresh()->archived_at);
    }

    public function test_manual_follow_up_uses_selected_date_and_does_not_start_sales_automation(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('LGE Jobs Manual Follow-up Owner', [$jobsRoleId]);
        $application = $this->makeApplication($lgeId, null, 'Manual Follow-up Workflow');
        $this->actAsRoleUser($lgeId, $jobsRoleId);
        $date = now()->addDays(4)->setTime(14, 30)->format('Y-m-d H:i:s');

        $this->postJson(route('admin.job_applications.transition', $application->id), [
            'bucket' => 'follow_up',
            'follow_up_mode' => 'manual',
            'next_follow_up_at' => $date,
        ])->assertOk();

        $fresh = $application->fresh();
        $this->assertSame('manual', $fresh->follow_up_mode);
        $this->assertEquals($date, $fresh->next_follow_up_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, $fresh->followUps()->count());
        $this->assertSame(1, $fresh->followUps()->where('status', 'pending')->count());
        $this->assertSame(0, $fresh->followUps()->where('status', 'cancelled')->count());
    }

    public function test_interview_and_assessment_bucket_transitions_create_assigned_developer_activities(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('LGE Jobs Activity Creator', [$jobsRoleId]);
        $developerRoleId = (int) DB::table('roles')->whereRaw('LOWER(TRIM(name)) = ?', ['developer'])->value('id');
        $developerId = $this->makeUser('Transition Assigned Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId, null, 'Bucket Activity Workflow');
        $this->actAsRoleUser($lgeId, $jobsRoleId);

        $this->postJson(route('admin.job_applications.transition', $application->id), [
            'bucket' => 'interview',
            'activity_title' => 'Technical Interview Round 2',
            'assigned_developer_id' => $developerId,
            'scheduled_start' => now()->addDays(1)->format('Y-m-d H:i:s'),
            'scheduled_end' => now()->addDays(1)->addHour()->format('Y-m-d H:i:s'),
            'meeting_url' => 'https://meet.example.test/interview',
            'instructions' => 'Review API design and architecture.',
        ])->assertOk()->assertJsonPath('application.bucket', 'interview');

        $interview = $application->fresh()->developerActivities()->firstOrFail();
        $this->assertSame('interview', $interview->type);
        $this->assertSame($developerId, (int) $interview->assigned_developer_id);

        $application2 = $this->makeApplication($lgeId, null, 'Assessment Bucket Workflow');
        $this->postJson(route('admin.job_applications.transition', $application2->id), [
            'bucket' => 'assessment',
            'activity_title' => 'Backend Assessment Round 1',
            'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://assessment.example.test/task',
            'deadline' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'instructions' => 'Complete the backend exercise.',
        ])->assertOk();

        $assessment = $application2->fresh()->developerActivities()->firstOrFail();
        $this->assertSame('assessment', $assessment->type);
        $this->assertSame($developerId, (int) $assessment->assigned_developer_id);
    }

    public function test_won_and_lost_bucket_transitions_require_and_store_outcome_details(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('LGE Jobs Outcome Owner', [$jobsRoleId]);
        $won = $this->makeApplication($lgeId, null, 'Won Application Details');
        $lost = $this->makeApplication($lgeId, null, 'Lost Application Details');
        $this->actAsRoleUser($lgeId, $jobsRoleId);

        $this->postJson(route('admin.job_applications.transition', $won->id), [
            'bucket' => 'won',
            'offer_salary' => 95000,
            'offer_currency' => 'USD',
            'offer_date' => now()->toDateString(),
            'expected_joining_date' => now()->addDays(30)->toDateString(),
        ])->assertOk();

        $this->postJson(route('admin.job_applications.transition', $lost->id), [
            'bucket' => 'lost',
            'loss_reason' => 'better_offer',
            'loss_notes' => 'Candidate accepted another offer.',
        ])->assertOk();

        $this->assertSame('USD', $won->fresh()->offer_currency);
        $this->assertSame('95000.00', $won->fresh()->offer_salary);
        $this->assertSame('better_offer', $lost->fresh()->loss_reason);
        $this->assertNotNull($won->fresh()->closed_at);
        $this->assertNotNull($lost->fresh()->closed_at);
    }

    public function test_optional_budget_fields_accept_blank_values_on_create_and_update(): void
    {
        $roleId = $this->jobsRoleId();
        $ownerId = $this->makeUser('Optional Budget Owner', [$roleId]);
        $this->actAsRoleUser($ownerId, $roleId);
        $application = $this->makeApplication($ownerId, null, 'Existing Optional Budget');
        $url = route('admin.job_applications.update', $application->id);

        $this->put($url, $this->applicationPayload(['budget_min' => '', 'budget_max' => '', 'budget_currency' => '']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($application->fresh()->budget_min);
        $this->assertNull($application->fresh()->budget_max);

        $this->post(route('admin.job_applications.store'), $this->creationPayload([
            'company_name' => 'Application without budget', 'budget_min' => '', 'budget_max' => '', 'budget_currency' => '',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $created = JobApplication::query()->where('company_name', 'Application without budget')->firstOrFail();
        $this->assertNull($created->budget_min);
        $this->assertNull($created->budget_max);
        $this->assertNull($created->budget_currency);

        foreach ([
            ['0', '', '0.00', null],
            ['1000.25', '', '1000.25', null],
            ['', '2500.50', null, '2500.50'],
            ['1000.25', '2500.50', '1000.25', '2500.50'],
            ['', '', null, null],
        ] as [$min, $max, $expectedMin, $expectedMax]) {
            $this->put($url, $this->applicationPayload(['budget_min' => $min, 'budget_max' => $max, 'budget_currency' => ' usd ']))
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($expectedMin, $application->fresh()->budget_min);
            $this->assertSame($expectedMax, $application->fresh()->budget_max);
            $this->assertSame('USD', $application->fresh()->budget_currency);
        }

        foreach (['not-a-number', '1e-1001', '12.345'] as $invalid) {
            $this->putJson($url, $this->applicationPayload(['budget_min' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('budget_min');
        }
        $this->putJson($url, $this->applicationPayload(['budget_min' => '200', 'budget_max' => '100']))
            ->assertUnprocessable()->assertJsonValidationErrors('budget_max');
        $this->assertNull($application->fresh()->budget_min);
        $this->assertNull($application->fresh()->budget_max);

        $this->postJson(route('admin.job_applications.transition', $application->id), ['bucket' => 'won', 'offer_salary' => '', 'offer_currency' => ''])
            ->assertOk();
        $this->assertNull($application->fresh()->offer_salary);
        $this->assertNull($application->fresh()->offer_currency);
    }

    public function test_won_offer_accepts_optional_manually_entered_currency(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Manual Currency Owner', [$jobsRoleId]);
        $application = $this->makeApplication($lgeId, null, 'Manual Currency');
        $this->actAsRoleUser($lgeId, $jobsRoleId);
        $url = route('admin.job_applications.transition', $application->id);

        $this->postJson($url, ['bucket' => 'won', 'offer_salary' => 100000, 'offer_currency' => 'TOOLONG'])
            ->assertUnprocessable()->assertJsonValidationErrors('offer_currency');
        $this->assertSame('new_application', $application->fresh()->bucket);

        $this->get(route('admin.job_applications.index', ['view_type' => 'kanban']))
            ->assertOk()
            ->assertSee('name="offer_currency"', false)
            ->assertSee('maxlength="3" placeholder="USD"', false)
            ->assertDontSee('<select name="offer_currency"', false);

        $this->postJson($url, ['bucket' => 'won', 'offer_salary' => 100000, 'offer_currency' => 'PKR'])
            ->assertOk();
        $this->assertSame('PKR', $application->fresh()->offer_currency);
        $this->assertSame('100000.00', $application->fresh()->offer_salary);
        $this->get(route('admin.job_applications.show', $application->id))
            ->assertOk()->assertSee('100,000.00 PKR');

        $noCurrency = $this->makeApplication($lgeId, null, 'Won without currency');
        $this->postJson(route('admin.job_applications.transition', $noCurrency->id), [
            'bucket' => 'won', 'offer_salary' => 85000,
        ])->assertOk();
        $this->assertSame('85000.00', $noCurrency->fresh()->offer_salary);
        $this->assertNull($noCurrency->fresh()->offer_currency);

        // BWP was not in the removed dropdown catalog. Manual entry still works.
        $otherCurrency = $this->makeApplication($lgeId, null, 'Won with manual currency');
        $this->postJson(route('admin.job_applications.transition', $otherCurrency->id), [
            'bucket' => 'won', 'offer_salary' => 50000, 'offer_currency' => 'BWP',
        ])->assertOk();
        $this->assertSame('BWP', $otherCurrency->fresh()->offer_currency);

        $noSalary = $this->makeApplication($lgeId, null, 'Won without a salary');
        $this->postJson(route('admin.job_applications.transition', $noSalary->id), ['bucket' => 'won'])
            ->assertOk();
        $this->assertNull($noSalary->fresh()->offer_salary);
        $this->assertNull($noSalary->fresh()->offer_currency);
    }

    public function test_due_job_application_follow_up_notifications_are_idempotent_and_scoped_to_lge_jobs(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('LGE Jobs Reminder Recipient', [$jobsRoleId]);
        $application = $this->makeApplication($lgeId, null, 'Due Follow-up Notification');
        $application->forceFill(['bucket' => 'follow_up', 'follow_up_mode' => 'auto'])->save();
        $followUp = \Webkul\Lead\Models\JobApplicationFollowUp::query()->create([
            'job_application_id' => $application->id,
            'attempt_number' => 1,
            'scheduled_at' => now()->subMinute(),
            'status' => 'pending',
            'created_by' => $lgeId,
        ]);

        $this->artisan('job-applications:send-follow-up-reminders')->assertExitCode(0);
        $this->artisan('job-applications:send-follow-up-reminders')->assertExitCode(0);

        $this->assertSame(1, DB::table('job_application_notifications')
            ->where('job_application_id', $application->id)
            ->where('follow_up_id', $followUp->id)
            ->where('recipient_user_id', $lgeId)
            ->count());
    }

    public function test_job_sources_dropdown_other_registration_and_tl_visibility_approval(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $regularUserId = $this->makeUser('LGE Jobs Regular User', [$jobsRoleId]);
        $teamLeadUserId = $this->makeUser('LGE Jobs Team Lead', [$jobsRoleId], [$jobsRoleId]);

        $this->actAsRoleUser($regularUserId, $jobsRoleId);
        $this->get(route('admin.job_applications.index'))->assertOk()->assertDontSee('Manage Job Sources');
        $this->get(route('admin.settings.job_sources.index'))->assertUnauthorized();

        $uniqueSource = 'Custom Platform '.uniqid();
        $createResponse = $this->postJson(route('admin.job_applications.job_sources.store'), [
            'name' => $uniqueSource,
            'prefix' => 'CUST',
        ])->assertOk();

        $sourceId = (int) $createResponse->json('data.id');
        $this->assertFalse((bool) \Webkul\Lead\Models\JobSource::query()->findOrFail($sourceId)->is_show);

        $this->get(route('admin.job_applications.create'))
            ->assertOk()
            ->assertViewHas('jobSources', fn ($sources) => ! collect($sources)->contains('id', $sourceId));

        $this->post(route('admin.job_applications.store'), $this->creationPayload([
            'company_name' => 'Job Source Test Company',
            'job_source_id' => $sourceId,
        ]))->assertRedirect();

        $application = JobApplication::query()->where('company_name', 'Job Source Test Company')->firstOrFail();
        $this->assertSame($sourceId, (int) $application->job_source_id);
        $this->get(route('admin.job_applications.show', $application->id))->assertOk()->assertSee($uniqueSource);

        $this->actAsRoleUser($teamLeadUserId, $jobsRoleId);
        $this->get(route('admin.job_applications.index'))->assertOk()->assertSee('Manage Job Sources');
        $this->get(route('admin.settings.job_sources.index'))->assertOk();
        $this->postJson(route('admin.settings.job_sources.toggle_visibility', $sourceId))
            ->assertOk()
            ->assertJsonPath('is_show', true);

        $this->actAsRoleUser($regularUserId, $jobsRoleId);
        $this->get(route('admin.job_applications.create'))
            ->assertOk()
            ->assertViewHas('jobSources', fn ($sources) => collect($sources)->contains('id', $sourceId));
    }

    public function test_archiving_rechecks_related_activity_and_outstanding_work_and_supports_dry_run(): void
    {
        $role = $this->jobsRoleId();
        $lgeId = $this->makeUser('Archive race LGE', [$role]);
        $developerId = $this->makeUser('Archive race developer', [(int) DB::table('roles')->where('name', 'Developer')->value('id')]);
        $service = app(JobApplicationService::class);
        try {
            $this->travelTo(now()->subMonths(2));
            $stale = $this->makeApplication($lgeId, null, 'Archive eligible');
            $scheduled = $this->makeApplication($lgeId, null, 'Archive pending interview');
            $recent = $this->makeApplication($lgeId, null, 'Archive recent activity');
            app(\Webkul\Lead\Services\DeveloperJobActivityService::class)->create($scheduled, [
                'type' => 'interview', 'title' => 'Still scheduled', 'assigned_developer_id' => $developerId,
                'scheduled_start' => now()->addHours(1), 'scheduled_end' => now()->addHours(2),
            ], User::findOrFail($lgeId));
            $this->travelBack();
            DB::table('activities')->whereIn('id', $recent->activities()->pluck('activities.id'))->update(['updated_at' => now()]);
            $this->assertSame(1, $service->archiveExpiredNewApplications(1, true));
            $this->assertNull($stale->fresh()->archived_at);
            $this->assertSame(1, $service->archiveExpiredNewApplications());
            $this->assertNotNull($stale->fresh()->archived_at);
            $this->assertNull($scheduled->fresh()->archived_at);
            $this->assertNull($recent->fresh()->archived_at);
            $this->assertSame(0, $service->archiveExpiredNewApplications());
            $this->assertTrue($service->restoreArchivedApplication($stale->id, User::findOrFail($lgeId)));
            $this->assertFalse($service->restoreArchivedApplication($stale->id, User::findOrFail($lgeId)));
            $this->assertSame(1, $stale->activities()->where('title', 'Job application restored from archive')->count());
        } finally {
            $this->travelBack();
        }
    }

    public function test_hidden_job_sources_are_not_selectable_by_other_users_and_tl_cannot_edit_or_delete(): void
    {
        $role = $this->jobsRoleId();
        $proposer = $this->makeUser('Source proposer', [$role]);
        $other = $this->makeUser('Source unrelated', [$role]);
        $tl = $this->makeUser('Source approver', [$role], [$role]);
        $this->actAsRoleUser($proposer, $role);
        $sourceId = $this->postJson(route('admin.job_applications.job_sources.store'), ['name' => 'Private pending '.uniqid(), 'prefix' => 'PRIV'])->assertOk()->json('data.id');

        $this->actAsRoleUser($other, $role);
        $this->postJson(route('admin.job_applications.store'), $this->creationPayload(['job_source_id' => $sourceId]))
            ->assertUnprocessable()->assertJsonValidationErrors('job_source_id');

        $this->actAsRoleUser($tl, $role);
        $this->getJson(route('admin.settings.job_sources.edit', $sourceId))->assertStatus(401);
        $this->deleteJson(route('admin.settings.job_sources.delete', $sourceId))->assertStatus(401);
        $this->postJson(route('admin.settings.job_sources.toggle_visibility', $sourceId))->assertOk()->assertJsonPath('is_show', true);
        $this->assertNotNull(\Webkul\Lead\Models\JobSource::findOrFail($sourceId)->approved_at);
    }

    public function test_job_source_view_permission_cannot_modify_and_referenced_sources_cannot_be_deleted(): void
    {
        $role = $this->jobsRoleId();
        $owner = $this->makeUser('Source association owner', [$role]);
        $source = \Webkul\Lead\Models\JobSource::query()->create(['name' => 'Referenced source '.uniqid(), 'prefix' => 'REFTEST', 'is_show' => true, 'approved_at' => now()]);
        $application = $this->makeApplication($owner, null, 'Referenced source application');
        $application->update(['job_source_id' => $source->id]);
        $viewRole = $this->makeRole('Job Source view only '.uniqid(), ['settings.lead.job_sources']);
        $viewer = $this->makeUser('View-only source user', [$viewRole]);
        $this->actAsRoleUser($viewer, $viewRole);
        $this->get(route('admin.settings.job_sources.index'))->assertOk();
        $this->postJson(route('admin.settings.job_sources.toggle_visibility', $source->id))->assertStatus(401);
        $this->postJson(route('admin.settings.job_sources.store'), ['name' => 'Unauthorized'])->assertStatus(401);
        $this->deleteJson(route('admin.settings.job_sources.delete', $source->id))->assertStatus(401);
        $admin = User::query()->with(['roles', 'role'])->findOrFail((int) DB::table('users')->value('id'));
        $adminRole = $admin->roles->first() ?? $admin->role;
        $this->actingAs($admin, 'user')->withSession([ActiveRoleService::SESSION_KEY => (int) $adminRole->id]);
        $this->deleteJson(route('admin.settings.job_sources.delete', $source->id))->assertStatus(409);
        $this->assertSame($source->id, $application->fresh()->job_source_id);
    }

    public function test_job_archive_migration_refuses_rollback_that_would_lose_new_application_state(): void
    {
        $role = $this->jobsRoleId();
        $actor = $this->makeUser('Archive rollback owner', [$role]);
        $application = $this->makeApplication($actor, null, 'Must keep New bucket');
        $migration = require base_path('packages/Webkul/Lead/src/Database/Migrations/2027_01_01_000001_add_archived_at_to_job_applications_table.php');
        try {
            $migration->down();
            $this->fail('Unsafe rollback must be refused before altering the table.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Resolve New/archived applications', $error->getMessage());
        }
        $this->assertSame('new_application', $application->fresh()->bucket);
        $this->assertNull($application->fresh()->follow_up_mode);
    }

    public function test_permanent_job_id_requires_source_developer_and_reference_and_rejects_duplicates(): void
    {
        $role = $this->jobsRoleId();
        $owner = $this->makeUser('Identifier Owner', [$role]);
        $devRole = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $dev1 = $this->makeUser('Identifier Developer One', [$devRole]);
        $dev2 = $this->makeUser('Identifier Developer Two', [$devRole]);
        DB::table('users')->whereIn('id', [$dev1, $dev2])->update(['name' => 'Avery Hart']);
        $identifier = app(\Webkul\Lead\Services\JobIdentifierService::class);
        $prefix1 = $identifier->ensureDeveloperPrefix($dev1, true);
        $prefix2 = $identifier->ensureDeveloperPrefix($dev2, true);
        $this->assertSame('AH', $prefix1);
        $this->assertNotSame($prefix1, $prefix2);
        $this->actAsRoleUser($owner, $role);
        $source = JobApplicationFixture::source();
        $source2 = (int) DB::table('job_sources')->where('name', 'Indeed')->value('id');
        $route = route('admin.job_applications.store');
        $payload = $this->creationPayload(['developer_profile_user_id' => $dev1, 'job_source_id' => $source, 'external_job_id' => '  0007-abc  ']);

        foreach (['external_job_id', 'job_source_id', 'developer_profile_user_id'] as $field) {
            $invalid = array_replace($payload, [$field => null]);
            $this->postJson($route, $invalid)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        foreach (['x_y', 'LEGACY-001', 'has spaces'] as $invalid) {
            $this->postJson($route, array_replace($payload, ['external_job_id' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('external_job_id');
        }

        $this->get(route('admin.job_applications.create'))->assertOk()
            ->assertSee('Permanent Job ID preview')->assertSee('external_job_id');
        $this->post($route, $payload + ['job_id' => 'CLIENT-FORGED'])->assertRedirect()->assertSessionHasNoErrors();
        $application = JobApplication::query()->where('creator_id', $owner)->firstOrFail();
        $id = 'LI_'.$prefix1.'_0007-ABC';
        $this->assertSame($id, $application->job_id);
        $this->assertSame('0007-ABC', $application->external_job_id);
        $this->postJson($route, array_replace($payload, ['external_job_id' => '0007-Abc']))
            ->assertUnprocessable()->assertJsonValidationErrors('external_job_id');
        $this->post($route, array_replace($payload, ['developer_profile_user_id' => $dev2]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post($route, array_replace($payload, ['job_source_id' => $source2]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(3, JobApplication::query()->where('creator_id', $owner)->count());

        $this->get(route('admin.job_applications.show', $application->id))->assertOk()->assertSee($id);
        $this->get(route('admin.job_applications.edit', $application->id))->assertOk()->assertSee($id);
        $this->getJson(route('admin.job_applications.index', ['view_type' => 'kanban', 'pipeline_data' => 1, 'search' => $id]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('buckets.new_application.0.job_id', $id);
        DB::table('users')->where('id', $dev1)->update(['name' => 'New Name']);
        $this->assertSame($prefix1, $identifier->ensureDeveloperPrefix($dev1, true));
        $this->put(route('admin.job_applications.update', $application->id), $this->applicationPayload([
            'developer_profile_user_id' => $dev2, 'job_source_id' => $source2,
            'external_job_id' => 'CHANGED', 'job_id' => 'FORGED',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($id, $application->fresh()->job_id);
        $this->assertSame('0007-ABC', $application->fresh()->external_job_id);
        $this->assertEquals($source2, $application->fresh()->job_source_id);
        $this->assertEquals($dev2, $application->fresh()->developer_profile_user_id);
        try {
            $application->fresh()->update(['job_id' => 'FORGED']);
            $this->fail('Model must reject permanent identifier edits.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('external_job_id', $exception->errors());
        }
        $this->assertSame($id, $application->fresh()->job_id);
    }

    public function test_job_source_prefix_required_normalized_unique_and_permanent(): void
    {
        $role = $this->jobsRoleId();
        $owner = $this->makeUser('Source Prefix Owner', [$role]);
        $this->actAsRoleUser($owner, $role);
        $route = route('admin.job_applications.job_sources.store');
        foreach ([null, 'a_b', 'NOSRC', 'LI'] as $invalid) {
            $this->postJson($route, ['name' => 'New Prefix Source', 'prefix' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors('prefix');
        }
        $response = $this->postJson($route, ['name' => 'New Prefix Source', 'prefix' => '  np  '])
            ->assertOk()->assertJsonPath('data.prefix', 'NP');
        $source = \Webkul\Lead\Models\JobSource::findOrFail($response->json('data.id'));
        $this->postJson($route, ['name' => 'Another Source', 'prefix' => 'np'])
            ->assertUnprocessable()->assertJsonValidationErrors('prefix');
        try {
            $source->update(['prefix' => 'ALTERED']);
            $this->fail('Source prefix must remain fixed.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('prefix', $exception->errors());
        }
        $this->assertSame('NP', $source->fresh()->prefix);
    }

    private function jobsRoleId(): int
    {
        return (int) DB::table('roles')->where('name', 'LGE – Jobs')->value('id');
    }

    private function makeRole(string $name, array $permissions, string $type = 'custom'): int
    {
        return (int) DB::table('roles')->insertGetId([
            'name' => $name.' '.uniqid(), 'permission_type' => $type,
            'permissions' => json_encode($permissions), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeUser(string $name, array $roleIds, array $teamLeadRoleIds = []): int
    {
        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));
        $userId = (int) DB::table('users')->insertGetId([
            'name' => $name.' '.uniqid(), 'email' => 'job-visibility-'.uniqid().'@example.test',
            'password' => bcrypt('test'), 'status' => 1, 'role_id' => $roleIds[0],
            'view_permission' => 'personal', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($roleIds as $roleId) {
            DB::table('user_roles')->insert([
                'user_id' => $userId, 'role_id' => $roleId,
                'is_tl' => in_array($roleId, $teamLeadRoleIds, true),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $userId;
    }

    private function makeApplication(int $creatorId, ?int $assignedUserId, string $companyName): JobApplication
    {
        return JobApplicationFixture::create([
            'company_name' => $companyName,
            'position' => 'Synthetic Engineer',
            'application_date' => now()->toDateString(),
            'assigned_user_id' => $assignedUserId,
        ], $creatorId);
    }

    private function creationPayload(array $overrides = []): array
    {
        $defaults = [
            'external_job_id' => 'TEST-'.uniqid(),
            'job_source_id' => JobApplicationFixture::source(),
        ];
        if (! array_key_exists('developer_profile', $overrides) && ! array_key_exists('developer_profile_user_id', $overrides)
            && ! auth()->guard('user')->user()?->default_job_developer_id) {
            $defaults['developer_profile_user_id'] = JobApplicationFixture::developer();
        }
        return $this->applicationPayload(array_replace($defaults, $overrides));
    }

    private function applicationPayload(array $overrides = []): array
    {
        return array_replace([
            'company_name' => 'Synthetic Assignment Request',
            'position' => 'Laravel Engineer',
            'application_date' => now()->toDateString(),
            'job_description' => 'Build and maintain Laravel applications.',
            'follow_up_mode' => 'auto',
        ], $overrides);
    }

    private function actAsRoleUser(int $userId, int $roleId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->actingAs($user, 'user')->withSession([ActiveRoleService::SESSION_KEY => $roleId]);
    }
}
