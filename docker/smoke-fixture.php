<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Webkul\Lead\Services\JobApplicationService;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.connections.mysql.host') !== 'mysql'
    || config('database.connections.mysql.database') !== 'crm_docker'
    || config('database.connections.mysql.username') !== 'crm_docker') {
    throw new RuntimeException('Refusing fixture outside isolated Docker database.');
}
$identity = DB::selectOne('SELECT DATABASE() AS db_name, CURRENT_USER() AS account_name');
if ($identity->db_name !== 'crm_docker' || ! str_starts_with($identity->account_name, 'crm_docker@')) {
    throw new RuntimeException('Unexpected Docker database identity.');
}
$action = $argv[1] ?? null;
$token = $argv[2] ?? '';
if (! preg_match('/^[a-f0-9]{16}$/D', $token)) {
    throw new RuntimeException('Invalid synthetic fixture token.');
}
$emails = ["docker-smoke-lge-$token@example.test", "docker-smoke-dev-$token@example.test"];
$company = "Docker Synthetic $token";
if ($action === 'cleanup') {
    DB::transaction(function () use ($emails, $company) {
        $ids = DB::table('users')->whereIn('email', $emails)->pluck('id')->all();
        $applications = DB::table('job_applications')->whereIn('creator_id', $ids)->where('company_name', $company)->pluck('id')->all();
        $activityIds = DB::table('job_application_activities')->whereIn('job_application_id', $applications)->pluck('activity_id')->all();
        DB::table('job_applications')->whereIn('id', $applications)->delete();
        DB::table('activities')->whereIn('id', $activityIds)->delete();
        DB::table('user_roles')->whereIn('user_id', $ids)->delete();
        DB::table('users')->whereIn('id', $ids)->whereIn('email', $emails)->delete();
    });
    echo "Synthetic Docker fixture removed.\n";
    exit(0);
}
if ($action !== 'prepare') {
    throw new RuntimeException('Unknown fixture action.');
}

$fixture = DB::transaction(function () use ($emails, $company) {
    $password = bin2hex(random_bytes(20));
    $ids = [];
    foreach (['LGE – Jobs', 'Developer'] as $index => $roleName) {
        $role = DB::table('roles')->where('name', $roleName)->value('id');
        if (! $role) {
            throw new RuntimeException("Missing migrated role: {$roleName}");
        }
        $user = DB::table('users')->insertGetId([
            'name' => 'Synthetic '.$roleName, 'email' => $emails[$index],
            'password' => Hash::make($password), 'role_id' => $role, 'status' => 1,
            'view_permission' => 'personal', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $user, 'role_id' => $role, 'is_tl' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $ids[] = $user;
    }
    $application = app(JobApplicationService::class)->create([
        'company_name' => $company, 'position' => 'Synthetic Engineer',
        'application_date' => now()->toDateString(),
    ], $ids[0]);

    return ['emails' => $emails, 'password' => $password, 'application' => $application->id, 'developer' => $ids[1]];
});
echo json_encode($fixture, JSON_THROW_ON_ERROR);
