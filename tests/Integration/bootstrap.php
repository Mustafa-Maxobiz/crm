<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

$appEnv = $_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? getenv('APP_ENV');
$database = $_SERVER['DB_DATABASE'] ?? $_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE');
$databaseUser = $_SERVER['DB_USERNAME'] ?? $_ENV['DB_USERNAME'] ?? getenv('DB_USERNAME');
$mailer = $_SERVER['MAIL_MAILER'] ?? $_ENV['MAIL_MAILER'] ?? getenv('MAIL_MAILER');

if ($appEnv !== 'testing') {
    throw new RuntimeException('Integration tests require APP_ENV=testing.');
}

if ($database !== 'krayin_crm_integration_test' || $databaseUser !== 'crm_integration_test') {
    throw new RuntimeException('Integration tests require the restricted krayin_crm_integration_test credentials.');
}

if ($mailer !== 'array') {
    throw new RuntimeException('Integration tests require MAIL_MAILER=array.');
}

try {
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    $connection = Illuminate\Support\Facades\DB::connection();
    $databaseCheck = $connection->selectOne('SELECT DATABASE() AS database_name, CURRENT_USER() AS database_user');

    if (($databaseCheck->database_name ?? null) !== 'krayin_crm_integration_test'
        || ! str_starts_with((string) ($databaseCheck->database_user ?? ''), 'crm_integration_test@')) {
        throw new RuntimeException('Integration test safety check failed before tests: connected MySQL database/user do not match the restricted integration target.');
    }

    if (config('mail.default') !== 'array') {
        throw new RuntimeException('Integration test safety check failed before tests: mail driver is not array.');
    }
} finally {
    \Illuminate\Foundation\Bootstrap\HandleExceptions::flushState();
}
