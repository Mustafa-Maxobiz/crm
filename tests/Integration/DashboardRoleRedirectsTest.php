<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\User\Models\User;
use Webkul\User\Services\ActiveRoleService;

class DashboardRoleRedirectsTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    public function test_lge_jobs_landing_redirects_to_job_applications_without_dashboard_permission(): void
    {
        $navigationMigration = require base_path('packages/Webkul/Lead/src/Database/Migrations/2026_12_23_000007_add_lge_jobs_workspace_navigation.php');
        $navigationMigration->up();

        $roleId = (int) DB::table('roles')->where('name', 'LGE – Jobs')->value('id');
        $userId = $this->makeUser('LGE Jobs Dashboard Redirect', [$roleId]);
        $permissions = json_decode((string) DB::table('roles')->where('id', $roleId)->value('permissions'), true) ?: [];
        $this->assertNotContains('dashboard', $permissions);
        $this->assertNotContains('sdr_dashboard', $permissions);
        $this->assertContains('job_applications', $permissions);

        $this->actAs($userId, $roleId);
        $this->get(route('admin.dashboard.index'))->assertRedirect(route('admin.job_applications.dashboard'));
        $this->get(route('admin.job_applications.dashboard'))->assertOk();
    }

    public function test_lge_jobs_workspace_pages_and_calendar_are_scoped_to_visible_applications(): void
    {
        $navigationMigration = require base_path('packages/Webkul/Lead/src/Database/Migrations/2026_12_23_000007_add_lge_jobs_workspace_navigation.php');
        $navigationMigration->up();

        $roleId = (int) DB::table('roles')->where('name', 'LGE – Jobs')->value('id');
        $userId = $this->makeUser('LGE Jobs Workspace Pages', [$roleId]);
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $developerId = $this->makeUser('LGE Jobs Workspace Developer', [$developerRoleId]);
        $application = JobApplicationFixture::create([
            'company_name' => 'Visible Jobs Workspace Company',
            'position' => 'Platform Engineer',
            'application_date' => now()->toDateString(),
        ], $userId);
        app(\Webkul\Lead\Services\DeveloperJobActivityService::class)->create($application, [
            'type' => 'interview', 'title' => 'Visible Workspace Interview', 'assigned_developer_id' => $developerId,
            'scheduled_start' => now()->addHour(), 'scheduled_end' => now()->addHours(2),
        ], User::query()->findOrFail($userId));

        $application->forceFill(['bucket' => 'follow_up', 'follow_up_mode' => 'auto', 'next_follow_up_at' => now()->addMinutes(45)])->save();
        \Webkul\Lead\Models\JobApplicationFollowUp::query()->create([
            'job_application_id' => $application->id,
            'attempt_number' => 1,
            'scheduled_at' => now()->addMinutes(45),
            'status' => 'pending',
            'created_by' => $userId,
        ]);

        $this->actAs($userId, $roleId);
        $dashboardResponse = $this->get(route('admin.job_applications.dashboard'));
        $dashboardResponse->assertOk()->assertSee('LGE Jobs Dashboard');
        $calendarResponse = $this->get(route('admin.job_applications.calendar'));
        $calendarResponse->assertOk()->assertSee('Calendar')->assertSee('v-sdr-dashboard-calendar');
        $this->get(route('admin.job_applications.index'))->assertOk();
        $this->get(route('admin.job_applications.index', ['view_type' => 'kanban']))->assertOk()->assertSee('Visible Jobs Workspace Company');
        $this->get(route('admin.dashboard.lead_sections', ['variant' => 'lge_jobs']))
            ->assertOk()->assertJsonPath('summary.meetings', 1)->assertJsonFragment(['title' => 'Visible Workspace Interview']);
        $this->get(route('admin.dashboard.call_summary', ['variant' => 'lge_jobs']))
            ->assertOk()->assertJsonPath('linkedin.requests', 1);
        $this->get(route('admin.dashboard.calendar_events', ['variant' => 'lge_jobs', 'view_type' => 'day', 'date' => now()->toDateString()]))
            ->assertOk()->assertJsonFragment(['title' => 'Visible Workspace Interview']);
        $this->get(route('admin.dashboard.calendar_events', ['variant' => 'lge_jobs', 'view_type' => 'day', 'date' => now()->toDateString()]))
            ->assertOk()->assertJsonFragment(['title' => 'Follow-up attempt 1']);
        $this->get(route('admin.dashboard.lead_sections', ['variant' => 'lge_jobs']))
            ->assertOk()->assertJsonFragment(['title' => 'Follow-up attempt 1']);

        $otherRoleId = $this->makeRole('Unrelated Jobs Workspace Role', ['job_applications', 'job_applications.view']);
        $otherUserId = $this->makeUser('Unrelated Jobs Workspace User', [$otherRoleId]);
        $this->actAs($otherUserId, $otherRoleId);
        $this->get(route('admin.job_applications.dashboard'))->assertUnauthorized();
        $this->get(route('admin.job_applications.calendar'))->assertUnauthorized();

    }

    public function test_dual_sales_and_jobs_user_follows_the_active_role(): void
    {
        $jobsRoleId = (int) DB::table('roles')->where('name', 'LGE – Jobs')->value('id');
        $salesRoleId = $this->makeRole('LGE – Sales', ['dashboard', 'lge_dashboard']);
        $userId = $this->makeUser('Dual LGE Dashboard Redirect', [$salesRoleId, $jobsRoleId]);

        $this->actAs($userId, $jobsRoleId);
        $this->get(route('admin.dashboard.index'))->assertRedirect(route('admin.job_applications.dashboard'));

        $this->actAs($userId, $salesRoleId);
        $this->get(route('admin.dashboard.index'))->assertOk();
    }

    public function test_developer_landing_redirects_to_developer_dashboard_without_generic_dashboard_access(): void
    {
        $roleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $userId = $this->makeUser('Developer Dashboard Redirect', [$roleId]);
        $permissions = json_decode((string) DB::table('roles')->where('id', $roleId)->value('permissions'), true) ?: [];
        $this->assertNotContains('dashboard', $permissions);
        $this->assertContains('developer_dashboard', $permissions);

        $this->actAs($userId, $roleId);
        $this->get(route('admin.dashboard.index'))->assertRedirect(route('admin.developer.dashboard'));
        $this->get(route('admin.developer.dashboard'))->assertOk();
    }

    public function test_sidebar_follows_the_active_role_of_a_multi_role_user(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $adminRoleId = (int) DB::table('roles')->where('permission_type', 'all')->value('id');
        $userId = $this->makeUser('Multi-role Sidebar User', [$adminRoleId, $developerRoleId]);

        $this->actAs($userId, $adminRoleId);
        $this->get(route('admin.dashboard.index'))
            ->assertOk()
            ->assertSee('data-admin-sidebar="true"', false)
            ->assertSee('data-menu-key="dashboard"', false);

        $this->actAs($userId, $developerRoleId);
        $this->get(route('admin.developer.dashboard'))
            ->assertOk()
            ->assertSee('data-admin-sidebar="false"', false)
            ->assertSee('data-menu-key="developer_dashboard"', false)
            ->assertSee('aria-label="Dashboard"', false)
            ->assertDontSee('data-menu-key="dashboard"', false);
    }

    public function test_dashboard_direct_url_remains_denied_for_unrelated_role(): void
    {
        $roleId = $this->makeRole('No Dashboard Access Role', ['job_applications', 'job_applications.view']);
        $userId = $this->makeUser('No Dashboard Access User', [$roleId]);

        $this->actAs($userId, $roleId);
        $this->get(route('admin.dashboard.index'))->assertUnauthorized();
    }

    public function test_existing_role_dashboard_redirects_are_preserved(): void
    {
        $cases = [
            ['BDE', ['dashboard', 'bde_dashboard'], 'admin.dashboard.bde'],
            ['SDR', ['dashboard', 'sdr_dashboard'], 'admin.dashboard.sdr'],
            ['LGE', ['dashboard', 'lge_dashboard'], 'admin.dashboard.lge'],
            ['Lead Clouser', ['dashboard', 'lead_clouser_dashboard'], 'admin.dashboard.lead_clouser'],
            ['DE Data Scraper', ['dashboard', 'data_scraper_dashboard'], 'admin.dashboard.data_scraper'],
        ];

        foreach ($cases as [$roleName, $permissions, $routeName]) {
            $roleId = $this->makeRole($roleName, $permissions);
            $userId = $this->makeUser($roleName.' Dashboard User', [$roleId]);
            $this->actAs($userId, $roleId);
            $response = $this->get(route('admin.dashboard.index'));
            $this->assertTrue($response->isRedirect(route($routeName)), $roleName.' landing redirect was not preserved.');
        }
    }

    private function makeRole(string $name, array $permissions): int
    {
        return (int) DB::table('roles')->insertGetId([
            'name' => $name, 'permission_type' => 'custom', 'permissions' => json_encode($permissions),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeUser(string $name, array $roleIds): int
    {
        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));
        $id = (int) DB::table('users')->insertGetId([
            'name' => $name.' '.uniqid(), 'email' => 'dashboard-role-'.uniqid().'@example.test', 'password' => bcrypt('test'),
            'status' => 1, 'role_id' => $roleIds[0], 'view_permission' => 'personal', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($roleIds as $roleId) {
            DB::table('user_roles')->insert([
                'user_id' => $id, 'role_id' => $roleId, 'is_tl' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    private function actAs(int $userId, int $roleId): void
    {
        $this->actingAs(User::query()->findOrFail($userId), 'user')->withSession([ActiveRoleService::SESSION_KEY => $roleId]);
    }
}
