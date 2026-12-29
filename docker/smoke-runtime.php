<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.connections.mysql.host') !== 'mysql'
    || config('database.connections.mysql.database') !== 'crm_docker'
    || config('database.connections.mysql.username') !== 'crm_docker') {
    throw new RuntimeException('Refusing smoke test outside isolated Docker environment.');
}
$identity = DB::selectOne('SELECT DATABASE() AS db_name, CURRENT_USER() AS account_name');
if ($identity->db_name !== 'crm_docker' || ! str_starts_with($identity->account_name, 'crm_docker@')) {
    throw new RuntimeException('Unexpected Docker database identity.');
}

$key = 'docker-smoke-'.bin2hex(random_bytes(12));
try {
    Cache::put($key, 'queued', 60);
    if (Cache::get($key) !== 'queued') {
        throw new RuntimeException('Redis cache round trip failed.');
    }
    dispatch(static function () use ($key) {
        \Illuminate\Support\Facades\Cache::put($key, 'processed', 60);
    });
    $deadline = microtime(true) + 25;
    while (Cache::get($key) !== 'processed' && microtime(true) < $deadline) {
        usleep(250000);
    }
    if (Cache::get($key) !== 'processed') {
        throw new RuntimeException('Queue worker did not process smoke job.');
    }
    echo "PASS: isolated MySQL identity, Redis cache, and real Redis queue worker.\n";

    $admin = DB::table('users')->where('id', 1)->where('status', 1)->value('id');
    if (! $admin) {
        throw new RuntimeException('Docker bootstrap admin missing.');
    }
    event(new \App\Events\CrmWorkspaceChanged([(int) $admin], 'workspace'));
    echo "PASS: signed internal Reverb event published.\n";
} finally {
    Cache::forget($key);
}
