<?php

namespace Tests\Integration;

use App\Events\CrmWorkspaceChanged;
use App\Services\CrmRealtime;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Lead\Services\JobApplicationService;
use Webkul\User\Models\User;
use Webkul\User\Services\ActiveRoleService;

class CrmRealtimeTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.debug' => false,
            'crm-realtime.enabled' => true,
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'synthetic-key',
            'broadcasting.connections.reverb.secret' => 'synthetic-secret',
            'broadcasting.connections.reverb.app_id' => 'synthetic-app',
        ]);
        Event::fake([CrmWorkspaceChanged::class]);
    }

    public function test_private_stream_authorizes_only_the_active_authenticated_user(): void
    {
        $role = $this->role('custom', ['job_applications.view']);
        $user = $this->user($role);
        $other = $this->user($role);
        $payload = ['socket_id' => '123.456', 'channel_name' => 'private-crm.user.'.$user->id];

        $this->postJson(route('crm.broadcast.auth'), $payload)->assertUnauthorized();
        $this->actingAs($user, 'user')->withSession([ActiveRoleService::SESSION_KEY => $role]);
        $this->postJson(route('crm.broadcast.auth'), $payload)->assertOk()->assertJsonStructure(['auth']);
        $this->postJson(route('crm.broadcast.auth'), [
            'socket_id' => '123.456', 'channel_name' => 'private-crm.user.'.$other->id,
        ])->assertForbidden();
        $this->postJson(route('crm.broadcast.auth'), [
            'socket_id' => '123.456', 'channel_name' => 'public-crm',
        ])->assertUnprocessable();
        $this->postJson(route('crm.broadcast.auth'), [
            'socket_id' => 'invalid', 'channel_name' => 'private-crm.user.'.$user->id,
        ])->assertUnprocessable();

        $inactive = $this->user($role, false);
        $this->actingAs($inactive, 'user')->withSession([ActiveRoleService::SESSION_KEY => $role]);
        $this->postJson(route('crm.broadcast.auth'), [
            'socket_id' => '123.456', 'channel_name' => 'private-crm.user.'.$inactive->id,
        ])->assertForbidden();
    }

    public function test_multi_role_user_must_choose_an_assigned_active_role(): void
    {
        $first = $this->role('custom', ['job_applications.view']);
        $second = $this->role('custom', ['developer_dashboard']);
        $user = $this->user($first);
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => $second, 'is_tl' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($user->fresh(), 'user')->withSession([ActiveRoleService::SESSION_KEY => 0]);
        $payload = ['socket_id' => '123.456', 'channel_name' => 'private-crm.user.'.$user->id];
        $this->postJson(route('crm.broadcast.auth'), $payload)->assertForbidden();
        $this->withSession([ActiveRoleService::SESSION_KEY => $second])->postJson(route('crm.broadcast.auth'), $payload)->assertOk();
    }

    public function test_workspace_recipients_include_related_team_leads_and_admins_but_not_unrelated_or_inactive_users(): void
    {
        $role = $this->role('custom', ['job_applications.view']);
        $unrelatedRole = $this->role('custom', ['developer_dashboard']);
        $adminRole = $this->role('all');
        $owner = $this->user($role);
        $peer = $this->user($role);
        $team = $this->user($role, true, true);
        $unrelated = $this->user($unrelatedRole, true, true);
        $inactive = $this->user($role, false, true);
        $admin = $this->user($adminRole);
        $sync = app(CrmRealtime::class);
        $audience = $sync->recipientIds([$owner->id, $inactive->id], true);

        $this->assertContains($owner->id, $audience);
        $this->assertContains($team->id, $audience);
        $this->assertContains($admin->id, $audience);
        $this->assertNotContains($peer->id, $audience);
        $this->assertNotContains($unrelated->id, $audience);
        $this->assertNotContains($inactive->id, $audience);
        $this->assertSame([$owner->id], $sync->recipientIds([$owner->id, $inactive->id], false));
    }

    public function test_invalidation_only_after_commit_and_never_contains_records(): void
    {
        $owner = $this->user($this->role('custom', ['job_applications.view']));
        $sync = app(CrmRealtime::class);
        DB::beginTransaction();
        $sync->inbox([$owner->id]);
        Event::assertNotDispatched(CrmWorkspaceChanged::class);
        DB::rollBack();
        Event::assertNotDispatched(CrmWorkspaceChanged::class);

        DB::transaction(function () use ($sync, $owner) {
            $sync->inbox([$owner->id]);
            Event::assertNotDispatched(CrmWorkspaceChanged::class);
        });
        Event::assertDispatchedTimes(CrmWorkspaceChanged::class, 1);
        Event::assertDispatched(CrmWorkspaceChanged::class, function (CrmWorkspaceChanged $event) use ($owner) {
            return $event->broadcastWith() === ['scope' => 'inbox']
                && array_map(fn ($channel) => $channel->name, $event->broadcastOn()) === ['private-crm.user.'.$owner->id]
                && $event->broadcastAs() === 'crm.changed';
        });
    }

    public function test_job_service_write_invalidates_real_workspace_and_rollback_does_not_publish(): void
    {
        $owner = $this->user($this->role('custom', ['job_applications.view']));
        $peer = $this->user((int) $owner->role_id);
        $service = app(JobApplicationService::class);
        DB::beginTransaction();
        JobApplicationFixture::create(['company_name' => 'Rolled back job', 'position' => 'Engineer', 'application_date' => now()->toDateString()], $owner->id);
        Event::assertNotDispatched(CrmWorkspaceChanged::class);
        DB::rollBack();
        Event::assertNotDispatched(CrmWorkspaceChanged::class);
        $application = JobApplicationFixture::create(['company_name' => 'Committed job', 'position' => 'Engineer', 'application_date' => now()->toDateString()], $owner->id);
        $this->assertNotNull($application->id);
        Event::assertDispatched(CrmWorkspaceChanged::class, function (CrmWorkspaceChanged $event) use ($owner, $peer) {
            $names = array_map(fn ($channel) => $channel->name, $event->broadcastOn());
            return $event->broadcastWith() === ['scope' => 'workspace']
                && in_array('private-crm.user.'.$owner->id, $names, true)
                && !in_array('private-crm.user.'.$peer->id, $names, true);
        });
    }

    private function role(string $type, array $permissions = []): int
    {
        return DB::table('roles')->insertGetId([
            'name' => 'Realtime fixture '.uniqid(), 'permission_type' => $type,
            'permissions' => json_encode($permissions), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(int $role, bool $active = true, bool $tl = false): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Realtime fixture', 'email' => 'realtime-'.uniqid().'@example.test',
            'password' => bcrypt('test'), 'role_id' => $role, 'status' => $active,
            'view_permission' => 'personal', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_roles')->insert(['user_id' => $id, 'role_id' => $role, 'is_tl' => $tl, 'created_at' => now(), 'updated_at' => now()]);
        return User::query()->findOrFail($id);
    }
}
