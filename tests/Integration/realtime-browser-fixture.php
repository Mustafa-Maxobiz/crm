<?php
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Webkul\User\Models\User;
use Webkul\Lead\Services\JobApplicationService;
use Webkul\Lead\Services\DeveloperJobActivityService;
if (!app()->environment('testing') || DB::selectOne('select database() as db')->db !== 'krayin_crm_integration_test' || !str_starts_with(DB::selectOne('select current_user() as usr')->usr,'crm_integration_test@')) throw new RuntimeException('unsafe database');
$fixture=getenv('CRM_REALTIME_FIXTURE_PATH') ?: throw new RuntimeException('Fixture path required');
if (($argv[1] ?? '') === 'cleanup') {
    if (!is_file($fixture)) exit(0);
    $f=json_decode(file_get_contents($fixture),true);
    DB::transaction(function() use($f){
        // Only remove apps created by these synthetic browser users during the team test.
        if (!empty($f['performance_users'])) {
            $testCreators = array_merge([$f['lge']], array_column($f['performance_users'], 'id'));
            DB::table('job_applications')->whereIn('creator_id', $testCreators)
                ->where('company_name', 'like', 'Performance Browser Test %')
                ->where('external_job_id', 'like', 'PERF-BROWSER-%')->delete();
        }
        DB::table('job_applications')->whereIn('id',[$f['application'],$f['newer']])->where('creator_id',$f['lge'])->delete();
        DB::table('leads')->whereIn('id',[$f['sales_old'],$f['sales_new']])->where('user_id',$f['admin'])->delete();
        DB::table('lead_pipeline_stages')->where('id',$f['stage'])->where('lead_pipeline_id',$f['pipeline'])->delete();
        DB::table('lead_pipelines')->where('id',$f['pipeline'])->where('name','Reverb Browser Pipeline')->delete();
        DB::table('persons')->where('id',$f['person'])->where('name','Reverb Browser Contact')->delete();
        DB::table('lead_sources')->where('id',$f['source'])->where('name','Reverb Browser Source')->delete();
        DB::table('lead_types')->where('id',$f['type'])->where('name','Reverb Browser Type')->delete();
        DB::table('user_roles')->whereIn('user_id',[$f['lge'],$f['developer'],$f['admin']])->delete();
        DB::table('users')->whereIn('id',[$f['lge'],$f['developer'],$f['admin']])->whereIn('email',['reverb-browser-lge@example.test','reverb-browser-dev@example.test','reverb-browser-sales@example.test'])->delete();
        // Additional team performance users are restricted to the test fixture.
        if (!empty($f['performance_users'])) {
            $performanceUsers = $f['performance_users'];
            DB::table('user_roles')->whereIn('user_id', array_column($performanceUsers, 'id'))->delete();
            DB::table('users')->whereIn('id', array_column($performanceUsers, 'id'))->whereIn('email', array_column($performanceUsers, 'email'))->delete();
        }
        // These additional test-only accounts and roles are used only by the dark audit.
        $darkUsers = $f['dark_users'] ?? [];
        if ($darkUsers) {
            $userIds = array_column($darkUsers, 'id');
            DB::table('user_roles')->whereIn('user_id', $userIds)->delete();
            DB::table('users')->whereIn('id', $userIds)->whereIn('email', array_column($darkUsers, 'email'))->delete();
        }
        foreach($f['original_roles'] as $role) DB::table('roles')->where('id',$role['id'])->update(['permissions'=>$role['permissions'],'updated_at'=>$role['updated_at']]);
        if (!empty($f['dark_attributes'])) DB::table('attributes')->whereIn('id', $f['dark_attributes'])->delete();
        if (!empty($f['dark_roles'])) DB::table('roles')->whereIn('id', $f['dark_roles'])->delete();
    });
    unlink($fixture);
    echo "Synthetic fixture removed.\n";
    exit(0);
}
if (($argv[1] ?? '') === 'mutate-sales') {
    $f=json_decode(file_get_contents($fixture),true);
    $lead=Webkul\Lead\Models\Lead::query()->where('id',$f['sales_old'])->where('user_id',$f['admin'])->firstOrFail();
    $lead->forceFill(['title'=>'Reverb Sales Updated'])->save();
    exit(0);
}
DB::transaction(function() use($fixture){
    $createUser=function($email,$roleName){
        $role=DB::table('roles')->where('name',$roleName)->value('id');
        if (!$role) throw new RuntimeException('missing role');
        $id=DB::table('users')->insertGetId(['name'=>'Reverb Browser','email'=>$email,'password'=>bcrypt('synthetic-reverb-browser-test'),'status'=>1,'role_id'=>$role,'view_permission'=>'personal','created_at'=>now(),'updated_at'=>now()]);
        DB::table('user_roles')->insert(['user_id'=>$id,'role_id'=>$role,'is_tl'=>0,'created_at'=>now(),'updated_at'=>now()]);
        return $id;
    };
    $originalRoles=DB::table('roles')->whereIn('name',['Developer','LGE – Jobs'])->get(['id','permissions','updated_at'])->map(fn($r)=>(array)$r)->all();
    foreach (['000006_add_developer_workspace_menu_permissions','000007_add_lge_jobs_workspace_navigation','000008_trim_lge_jobs_workspace_permissions','000009_remove_generic_calendar_permission_from_lge_jobs'] as $suffix) {
        (require base_path('packages/Webkul/Lead/src/Database/Migrations/2026_12_23_'.$suffix.'.php'))->up();
    }
    $lge=$createUser('reverb-browser-lge@example.test','LGE – Jobs');
    $developer=$createUser('reverb-browser-dev@example.test','Developer');
    $service=app(JobApplicationService::class);
    \Carbon\Carbon::setTestNow(now()->subDays(5));
    $application=$service->create(['job_source_id'=>\Tests\Integration\JobApplicationFixture::source(),'developer_profile_user_id'=>$developer,'external_job_id'=>'BROWSER-'.uniqid(),'company_name'=>'Reverb Browser Company','position'=>'Synthetic Role','application_date'=>'2026-12-22'], $lge);
    $service->update($application,['bucket'=>'interview']);
    $activity=app(DeveloperJobActivityService::class)->create($application, ['type'=>'interview','title'=>'Reverb Browser Interview','assigned_developer_id'=>$developer,'scheduled_start'=>'2027-01-24 14:15:00','scheduled_end'=>'2027-01-24 15:15:00'], User::query()->findOrFail($lge));
    \Carbon\Carbon::setTestNow(now()->addDays(2));
    $newer=$service->create(['job_source_id'=>\Tests\Integration\JobApplicationFixture::source(),'developer_profile_user_id'=>$developer,'external_job_id'=>'BROWSER-'.uniqid(),'company_name'=>'Reverb Browser Newer','position'=>'Synthetic Role','application_date'=>'2026-12-23'], $lge);
    $service->update($newer,['bucket'=>'interview']);
    \Carbon\Carbon::setTestNow();
    $adminRole=DB::table('roles')->where('permission_type','all')->value('name');
    $admin=$createUser('reverb-browser-sales@example.test',$adminRole);
    $pipeline=DB::table('lead_pipelines')->insertGetId(['name'=>'Reverb Browser Pipeline','created_at'=>now(),'updated_at'=>now()]);
    $stage=DB::table('lead_pipeline_stages')->insertGetId(['lead_pipeline_id'=>$pipeline,'name'=>'New','code'=>'new','probability'=>0,'sort_order'=>1]);
    $person=DB::table('persons')->insertGetId(['name'=>'Reverb Browser Contact','emails'=>json_encode(['reverb-browser@example.test']),'contact_numbers'=>json_encode(['+15550000001']),'created_at'=>now(),'updated_at'=>now()]);
    $source=DB::table('lead_sources')->insertGetId(['name'=>'Reverb Browser Source','created_at'=>now(),'updated_at'=>now()]);
    $type=DB::table('lead_types')->insertGetId(['name'=>'Reverb Browser Type','created_at'=>now(),'updated_at'=>now()]);
    $salesBase=['user_id'=>$admin,'lead_owner_id'=>$admin,'person_id'=>$person,'lead_source_id'=>$source,'lead_type_id'=>$type,'lead_pipeline_id'=>$pipeline,'lead_pipeline_stage_id'=>$stage,'status'=>1];
    $salesOld=DB::table('leads')->insertGetId($salesBase+['title'=>'Reverb Sales Older','created_at'=>now()->subDays(8),'updated_at'=>now()->subDays(8)]);
    $salesNew=DB::table('leads')->insertGetId($salesBase+['title'=>'Reverb Sales Newer','created_at'=>now()->subDays(4),'updated_at'=>now()->subDays(4)]);
    $performanceUsers = [];
    if (getenv('CRM_TEAM_PERFORMANCE_BROWSER') === '1') {
        foreach (['tl' => 'reverb-browser-performance-tl@example.test', 'member' => 'reverb-browser-performance-member@example.test'] as $key => $email) {
            $id = $createUser($email, 'LGE – Jobs');
            DB::table('users')->where('id', $id)->update(['name' => 'Performance Browser '.strtoupper($key)]);
            if ($key === 'tl') DB::table('user_roles')->where('user_id', $id)->update(['is_tl' => 1]);
            $performanceUsers[$key] = ['id' => $id, 'email' => $email];
        }
    }
    $darkUsers = [];
    $darkRoles = [];
    $darkAttributes = [];
    if (getenv('CRM_DARK_MODE_BROWSER') === '1') {
        // A clean migration-only test database has no installer attributes.
        // Add the lookup required by the contact form without destructive seeding.
        if (!DB::table('attributes')->where('entity_type', 'persons')->where('code', 'organization_id')->exists()) {
            $darkAttributes[] = DB::table('attributes')->insertGetId([
                'code'=>'organization_id', 'name'=>'Organization', 'type'=>'lookup',
                'entity_type'=>'persons', 'lookup_type'=>'organizations', 'validation'=>null,
                'sort_order'=>6, 'is_required'=>0, 'is_unique'=>0, 'quick_add'=>1,
                'is_user_defined'=>0, 'created_at'=>now(), 'updated_at'=>now(),
            ]);
        }
        $specs = [
            'sdr' => ['SDR', 'sdr_dashboard', 'sdr_leads'],
            'lge-sales' => ['LGE', 'lge_dashboard', 'lge_leads'],
            'bde' => ['BDE', 'bde_dashboard', 'bde_leads'],
            'closer' => ['Lead Clouser', 'lead_clouser_dashboard', 'lead_clouser_leads'],
            'scraper' => ['Data Scraper', 'data_scraper_dashboard', 'de_data_scraper_leads'],
            'bde-demo' => ['BDE Demo', 'bde_dashboard', 'bde_leads'],
        ];
        foreach ($specs as $key => [$roleName, $dashboardPermission, $leadPermission]) {
            $permissions = ['dashboard', $dashboardPermission, $leadPermission, $leadPermission.'.view', $leadPermission.'.edit', 'activities', 'activities.view'];
            if ($key !== 'closer') $permissions[] = $leadPermission.'.create';
            $role = DB::table('roles')->where('name', $roleName)->first();
            if ($role) {
                $originalRoles[] = ['id'=>$role->id, 'permissions'=>$role->permissions, 'updated_at'=>$role->updated_at];
                $permissions = array_values(array_unique(array_merge(json_decode($role->permissions ?? '[]', true) ?: [], $permissions)));
                DB::table('roles')->where('id', $role->id)->update(['permissions'=>json_encode($permissions)]);
            } else {
                $darkRoles[] = DB::table('roles')->insertGetId(['name'=>$roleName, 'permission_type'=>'custom', 'permissions'=>json_encode($permissions), 'created_at'=>now(), 'updated_at'=>now()]);
            }
            $email = 'dark-browser-'.$key.'@example.test';
            $darkUsers[$key] = ['id'=>$createUser($email, $roleName), 'email'=>$email];
        }
        $email = 'dark-browser-team-lead@example.test';
        $teamLeadId = $createUser($email, 'SDR');
        DB::table('user_roles')->where('user_id', $teamLeadId)->update(['is_tl'=>1]);
        $darkUsers['team-lead'] = ['id'=>$teamLeadId, 'email'=>$email];
    }
    file_put_contents($fixture,json_encode(['lge'=>$lge,'developer'=>$developer,'application'=>$application->id,'activity'=>$activity->id,'newer'=>$newer->id,'admin'=>$admin,'pipeline'=>$pipeline,'stage'=>$stage,'person'=>$person,'source'=>$source,'type'=>$type,'sales_old'=>$salesOld,'sales_new'=>$salesNew,'original_roles'=>$originalRoles,'performance_users'=>$performanceUsers,'dark_users'=>$darkUsers,'dark_roles'=>$darkRoles,'dark_attributes'=>$darkAttributes]));
});
