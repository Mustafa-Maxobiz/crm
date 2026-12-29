<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Services\SalesNotificationCaptureService;
use Webkul\Lead\Services\DeveloperJobActivityService;
use Webkul\Lead\Services\JobApplicationService;
use Webkul\User\Models\User;
use Webkul\User\Services\ActiveRoleService;

class NotificationInboxTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    public function test_notifications_are_persistent_and_reading_never_completes_activities(): void
    {
        $user = $this->user('Personal Inbox');
        $other = $this->user('Other Inbox');
        $activity = $this->activity($user, 'My overdue meeting', now()->subMinutes(2));
        $private = $this->activity($other, 'Private meeting', now()->subMinutes(2));
        $lead = DB::table('leads')->insertGetId([
            'title' => 'My due lead', 'user_id' => $user->id, 'lead_owner_id' => $user->id,
            'next_followup_date' => now()->subMinute(), 'followup_count' => 2,
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $privateLead = DB::table('leads')->insertGetId([
            'title' => 'Private due lead', 'user_id' => $other->id,
            'next_followup_date' => now()->subMinute(), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(0, Artisan::call('crm:capture-notifications'));
        $this->assertSame(0, Artisan::call('crm:capture-notifications'));
        $this->assertSame(2, DB::table('crm_activity_notifications')->where('recipient_user_id', $user->id)->count());
        $this->actAs($user);
        $response = $this->getJson(route('admin.activities.notifications'))->assertOk()->assertJsonPath('count', 2);
        $this->assertCount(2, $response->json('notifications'));
        $this->assertStringNotContainsString('Private meeting', $response->getContent());
        $this->assertStringNotContainsString('Private due lead', $response->getContent());
        $notice = DB::table('crm_activity_notifications')->where('recipient_user_id', $user->id)->where('kind', 'lead-followup')->first();
        $foreign = DB::table('crm_activity_notifications')->where('recipient_user_id', $other->id)->where('kind', 'lead-followup')->first();
        $this->patchJson(route('admin.notifications.read', 'sales-'.$foreign->id))->assertNotFound();
        $this->putJson(route('admin.activities.notifications.done', 'sales-'.$notice->id))->assertOk();
        $this->assertDatabaseHas('leads', ['id' => $lead, 'followup_count' => 2]);
        $this->assertDatabaseHas('leads', ['id' => $privateLead, 'followup_count' => 0]);
        $this->assertNotNull(DB::table('crm_activity_notifications')->where('id', $notice->id)->value('read_at'));
        $this->putJson(route('admin.activities.notifications.done_all'))->assertOk();
        $this->assertDatabaseHas('activities', ['id' => $activity, 'is_done' => 0]);
        $this->assertDatabaseHas('activities', ['id' => $private, 'is_done' => 0]);
        $this->assertNull(DB::table('crm_activity_notifications')->where('id', $foreign->id)->value('read_at'));
        $this->getJson(route('admin.activities.notifications'))->assertJsonPath('count', 0);

        DB::table('activities')->where('id', $activity)->update(['is_done' => 1]);
        DB::table('leads')->where('id', $lead)->update(['next_followup_date' => now()->addDays(2)]);
        $this->travel(2)->hours();
        $this->get(route('admin.notifications.index', ['filter' => 'read']))->assertOk()
            ->assertSee('My overdue meeting')->assertSee('My due lead')->assertDontSee('Private meeting');
        $this->get(route('admin.notifications.index', ['filter' => 'unread']))->assertOk()->assertSee('No notifications found.');
        $this->get(route('admin.notifications.activities', ['status' => 'completed']))->assertOk()
            ->assertSee('My overdue meeting')->assertDontSee('Private meeting')->assertDontSee('My due lead');
        $this->travelBack();
    }

    public function test_meeting_participant_notifications_and_reschedules_are_idempotent(): void
    {
        $owner = $this->user('Meeting Owner');
        $participant = $this->user('Meeting Participant');
        $activity = $this->activity($owner, 'Shared call', now()->addMinutes(10));
        DB::table('activity_participants')->insert(['activity_id' => $activity, 'user_id' => $participant->id]);
        $capture = app(SalesNotificationCaptureService::class);
        $capture->capture($participant->id);
        $capture->capture($participant->id);
        $this->assertSame(1, DB::table('crm_activity_notifications')->where('recipient_user_id', $participant->id)->count());
        $this->travel(11)->minutes();
        $capture->capture($participant->id);
        $this->assertSame(2, DB::table('crm_activity_notifications')->where('recipient_user_id', $participant->id)->count());
        DB::table('activities')->where('id', $activity)->update(['schedule_from' => now()->addMinutes(10)]);
        $capture->capture($participant->id);
        $capture->capture($participant->id);
        $this->assertSame(3, DB::table('crm_activity_notifications')->where('recipient_user_id', $participant->id)->count());
        $this->actAs($participant);
        $this->get(route('admin.notifications.activities'))->assertOk()->assertSee('Shared call');
        $this->travelBack();
    }

    public function test_job_and_developer_history_remains_visible_after_activity_completion_and_role_switch(): void
    {
        $menuMigration = require base_path('packages/Webkul/Lead/src/Database/Migrations/2026_12_23_000006_add_developer_workspace_menu_permissions.php');
        $menuMigration->up();
        $jobsRole = (int) DB::table('roles')->where('name', 'LGE – Jobs')->value('id');
        $developerRole = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $lge = $this->user('Job Inbox LGE', [$jobsRole, $developerRole]);
        $developer = $this->user('Job Inbox Developer', [$developerRole]);
        $application = app(JobApplicationService::class)->create([
            'company_name' => 'History Test Company', 'position' => 'Engineer', 'application_date' => now()->toDateString(),
        ], $lge->id);
        DB::table('job_application_notifications')->insert([
            'job_application_id' => $application->id, 'recipient_user_id' => $lge->id, 'event_key' => 'test-job-history',
            'payload' => json_encode(['type' => 'follow_up_due', 'company_name' => 'History Test Company', 'position' => 'Engineer']),
            'created_at' => now()->subMinute(), 'updated_at' => now(),
        ]);
        $this->actAs($lge, $jobsRole);
        $activity = app(DeveloperJobActivityService::class)->create($application, [
            'type' => 'interview', 'title' => 'Historical interview', 'assigned_developer_id' => $developer->id,
            'scheduled_start' => now()->addMinutes(15), 'scheduled_end' => now()->addHour(),
        ], $lge);
        Artisan::call('developer-activities:send-reminders');
        $this->actAs($developer, $developerRole);
        $this->get(route('admin.notifications.index'))->assertOk()->assertSee('Historical interview')->assertDontSee('History Test Company · Engineer');
        $this->get(route('admin.notifications.activities'))->assertOk()->assertSee('Historical interview');
        $this->put(route('admin.developer.activities.complete', $activity->id), [
            'notes' => 'Done', 'review' => 'Good', 'outcome' => 'recommend',
        ])->assertRedirect();
        $this->get(route('admin.developer.notifications.index'))->assertOk()->assertSee('Historical interview');
        $this->get(route('admin.notifications.activities', ['status' => 'completed']))->assertOk()->assertSee('Historical interview');

        $this->actAs($lge, $jobsRole);
        $this->get(route('admin.notifications.index'))->assertOk()->assertSee('History Test Company')->assertSee('Historical interview');
        $this->get(route('admin.notifications.activities'))->assertOk()->assertSee('Historical interview');
        $this->patchJson(route('admin.notifications.read_all'))->assertOk();
        $this->actAs($lge, $developerRole);
        $this->get(route('admin.notifications.index', ['filter' => 'read']))->assertOk()->assertSee('History Test Company');
        $this->get(route('admin.notifications.activities'))->assertOk()->assertDontSee('Historical interview');
        $this->assertSame(1, DB::table('job_application_notifications')->where('recipient_user_id', $lge->id)->count());
    }

    public function test_common_inbox_is_available_for_each_sales_role_and_team_lead(): void
    {
        $cases = [
            ['BDE', 'bde_leads.view'],
            ['SDR', 'sdr_leads.view'],
            ['LGE', 'lge_leads.view'],
            ['Lead Clouser', 'lead_clouser_leads.view'],
            ['DE Data Scraper', 'de_data_scraper_leads.view'],
        ];
        $other = $this->user('Private Activity Owner');
        $this->activity($other, 'Unrelated user private activity', now()->subMinute());
        foreach ($cases as [$name, $permission]) {
            $role = (int) DB::table('roles')->insertGetId([
                'name' => $name, 'permission_type' => 'custom',
                'permissions' => json_encode([$permission, 'activities', 'activities.edit']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $user = $this->user($name.' inbox user', [$role]);
            if ($name === 'SDR') {
                DB::table('user_roles')->where('user_id', $user->id)->update(['is_tl' => 1]);
            }
            $this->activity($user, $name.' personal activity', now()->subMinute());
            $this->actAs($user);
            $this->getJson(route('admin.activities.notifications'))->assertOk()->assertJsonPath('count', 1);
            $this->get(route('admin.notifications.index'))->assertOk()->assertSee($name.' personal activity')->assertDontSee('Unrelated user private activity');
            $this->get(route('admin.notifications.activities', ['period' => 'today']))->assertOk()->assertSee($name.' personal activity')->assertDontSee('Unrelated user private activity');
            $this->patchJson(route('admin.notifications.read_all'))->assertOk();
            $this->getJson(route('admin.activities.notifications'))->assertJsonPath('count', 0);
            $this->get(route('admin.notifications.index', ['filter' => 'read']))->assertOk()->assertSee($name.' personal activity');
        }
    }

    private function user(string $name, array $roles = []): User
    {
        if (! $roles) {
            $roles = [(int) DB::table('roles')->insertGetId([
                'name' => $name.' Role '.uniqid(), 'permission_type' => 'all', 'permissions' => '[]',
                'created_at' => now(), 'updated_at' => now(),
            ])];
        }
        $id = DB::table('users')->insertGetId([
            'name' => $name, 'email' => uniqid('inbox-').'@example.test', 'password' => bcrypt('test'),
            'status' => 1, 'role_id' => $roles[0], 'view_permission' => 'personal', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($roles as $role) {
            DB::table('user_roles')->insert(['user_id' => $id, 'role_id' => $role, 'is_tl' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return User::query()->findOrFail($id);
    }

    private function activity(User $owner, string $title, $date): int
    {
        return DB::table('activities')->insertGetId([
            'user_id' => $owner->id, 'title' => $title, 'type' => 'meeting', 'is_done' => 0,
            'schedule_from' => $date, 'schedule_to' => $date->copy()->addHour(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function actAs(User $user, ?int $role = null): void
    {
        $this->actingAs($user, 'user')->withSession([ActiveRoleService::SESSION_KEY => $role ?? $user->role_id]);
    }
}
