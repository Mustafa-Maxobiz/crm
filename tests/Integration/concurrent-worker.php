<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$databaseCheck = Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS database_name, CURRENT_USER() AS database_user');
if (app()->environment() !== 'testing'
    || ($databaseCheck->database_name ?? null) !== 'krayin_crm_integration_test'
    || ! str_starts_with((string) ($databaseCheck->database_user ?? ''), 'crm_integration_test@')
    || config('mail.default') !== 'array') {
    throw new RuntimeException('Concurrent integration worker safety check failed.');
}

Illuminate\Support\Facades\Http::preventStrayRequests();
[$script, $leadId, $action, $barrier] = $argv;
$deadline = microtime(true) + 10;
while (! is_file($barrier)) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Concurrent integration barrier timed out.');
    }
    usleep(10000);
}

if ($action === 'reintroduce') {
    $result = app(Webkul\Lead\Services\ArchivedLeadReintroductionService::class)->reintroduce((int) $leadId);
    echo json_encode(['action' => $action, 'result' => $result], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

if ($action === 'archive') {
    $lead = Webkul\Lead\Models\Lead::query()->findOrFail((int) $leadId);
    $result = app(Webkul\Lead\Services\FollowupScheduleService::class)->archiveIfLimitReached($lead);
    echo json_encode(['action' => $action, 'result' => $result ? 'archived' : 'not_archived'], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

if ($action === 'update-override') {
    Illuminate\Support\Facades\DB::transaction(function () use ($leadId): void {
        $lead = Illuminate\Support\Facades\DB::table('leads')->where('id', $leadId)->lockForUpdate()->first();
        if (! $lead) {
            throw new RuntimeException('Concurrent override lead was not found.');
        }
        Illuminate\Support\Facades\DB::table('leads')->where('id', $leadId)->update([
            'archive_after_attempts_override' => 100,
            'updated_at' => now(),
        ]);
    }, 3);
    echo json_encode(['action' => $action, 'result' => 'updated'], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

$user = Webkul\User\Models\User::query()->findOrFail(1);
auth()->guard('user')->setUser($user);
try {
    app(Webkul\Admin\Http\Controllers\Settings\ArchivedLeadController::class)->restore((int) $leadId);
    echo json_encode(['action' => $action, 'result' => 'restored'], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
    echo json_encode(['action' => $action, 'result' => $exception->getStatusCode()], JSON_THROW_ON_ERROR).PHP_EOL;
}
