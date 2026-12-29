<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Webkul\Installer\Database\Seeders\Attribute\DatabaseSeeder as AttributeSeeder;
use Webkul\Installer\Database\Seeders\Core\DatabaseSeeder as CoreSeeder;
use Webkul\Installer\Database\Seeders\EmailTemplate\DatabaseSeeder as EmailTemplateSeeder;
use Webkul\Installer\Database\Seeders\Lead\PipelineSeeder;
use Webkul\Installer\Database\Seeders\Lead\TypeSeeder;
use Webkul\Installer\Database\Seeders\Lead\SourceSeeder;
use Webkul\Installer\Database\Seeders\Workflow\DatabaseSeeder as WorkflowSeeder;

try {
    require __DIR__.'/../vendor/autoload.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    // Never initialize or seed a host/production DB, even if credentials are changed.
    if (config('database.default') !== 'mysql'
        || config('database.connections.mysql.host') !== 'mysql'
        || config('database.connections.mysql.database') !== 'crm_docker'
        || config('database.connections.mysql.username') !== 'crm_docker') {
        throw new RuntimeException('Refusing initialization outside the isolated Docker database.');
    }
    $identity = DB::selectOne('SELECT DATABASE() AS db_name, CURRENT_USER() AS account_name');
    if ($identity->db_name !== 'crm_docker' || ! str_starts_with($identity->account_name, 'crm_docker@')) {
        throw new RuntimeException('Unexpected connected database/account.');
    }

    $marker = storage_path('.docker-bootstrap-complete');
    $runArtisan = static function (string $command, array $arguments = []) use ($kernel): void {
        $status = $kernel->call($command, $arguments);
        echo $kernel->output();
        if ($status !== 0) {
            throw new RuntimeException("Command failed: {$command}");
        }
    };
    if (is_file($marker)) {
        if (! Schema::hasTable('users') || ! DB::table('users')->exists()) {
            throw new RuntimeException('Storage marker does not match the connected database.');
        }
        // On a previously initialized Docker installation, only apply pending migrations.
        $runArtisan('migrate', ['--force' => true]);
        echo "Existing Docker database: migration check complete.\n";
        exit(0);
    }
    $tableCount = (int) DB::selectOne('SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = DATABASE()')->n;
    $email = getenv('CRM_DOCKER_ADMIN_EMAIL');
    $password = getenv('CRM_DOCKER_ADMIN_PASSWORD');
    if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
        || ! is_string($password) || strlen($password) < 20) {
        throw new RuntimeException('A generated admin email and strong password are required.');
    }

    /** @var Migrator $migrator */
    $migrator = $app->make('migrator');
    $all = $migrator->getMigrationFiles(array_merge($migrator->paths(), [database_path('migrations')]));
    $baseline = array_filter($all, static fn (string $name): bool => $name < '2026_05_15_000000', ARRAY_FILTER_USE_KEY);
    if (! $baseline || count($baseline) === count($all)) {
        throw new RuntimeException('Unable to identify the baseline/custom migration boundary.');
    }
    if ($tableCount === 0) {
        $migrator->getRepository()->createRepository();
        echo "Applying baseline schema before CRM-specific data migrations.\n";
        $migrator->run(array_values($baseline));
    } else {
        // Explicit development recovery only: all baseline migrations, no seed data.
        if (getenv('CRM_DOCKER_RESUME_BASELINE') !== '1' || ! Schema::hasTable('migrations')) {
            throw new RuntimeException('Non-empty database has no Docker installation marker. Refusing to seed; see DOCKER_SETUP.md.');
        }
        $ran = $migrator->getRepository()->getRan();
        $expected = array_keys($baseline);
        sort($ran);
        sort($expected);
        if ($ran !== $expected) {
            throw new RuntimeException('Recovery refused: migration history is not the complete unseeded baseline.');
        }
        foreach (['users', 'roles', 'leads', 'lead_sources', 'lead_pipelines', 'persons', 'organizations', 'activities'] as $table) {
            if (! Schema::hasTable($table) || DB::table($table)->exists()) {
                throw new RuntimeException("Recovery refused: unexpected data or missing table {$table}.");
            }
        }
        echo "Confirmed empty baseline-only Docker database; resuming initial seed.\n";
    }

    DB::transaction(function () use ($email, $password, $app) {
        // The upstream installer deletes all users/roles. Do not invoke it.
        DB::table('roles')->insert([
            'id' => 1, 'name' => 'Administrator', 'description' => 'Docker installation administrator',
            'permission_type' => 'all', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = [
            'id' => 1, 'name' => 'Docker Administrator', 'email' => $email,
            'password' => Hash::make($password), 'role_id' => 1, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ];
        if (Schema::hasColumn('users', 'view_permission')) {
            $admin['view_permission'] = 'global';
        }
        DB::table('users')->insert($admin);
        $parameters = ['locale' => config('app.locale'), 'currency' => config('app.currency')];
        foreach ([AttributeSeeder::class, CoreSeeder::class, EmailTemplateSeeder::class, PipelineSeeder::class, TypeSeeder::class, WorkflowSeeder::class] as $seeder) {
            $app->make($seeder)->run($parameters);
        }

        // The original five sources predate parent_id, sort_order and the pivot.
        // Seed them in their original IDs so later freelance migrations add 6-8.
        foreach (['email', 'web', 'web-form', 'phone', 'direct'] as $index => $source) {
            DB::table('lead_sources')->insert([
                'id' => $index + 1,
                'name' => trans('installer::app.seeders.lead.source.'.$source),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    // SourceSeeder assumes the later hierarchy columns and pivot already exist.
    $sourceSchema = array_filter($all, static fn (string $name): bool =>
        $name >= '2026_05_15_000000' && $name <= '2026_05_18_151540_create_source_parent_pivot_table', ARRAY_FILTER_USE_KEY);
    $migrator->run(array_values($sourceSchema));
    DB::transaction(fn () => $app->make(SourceSeeder::class)->run(['locale' => config('app.locale')]));
    echo "Applying remaining CRM-specific migrations.\n";
    $runArtisan('migrate', ['--force' => true]);

    if (! DB::table('users')->where('id', 1)->where('email', $email)->exists()
        || ! Schema::hasTable('job_applications') || ! Schema::hasTable('developer_job_activities')) {
        throw new RuntimeException('Fresh installation verification failed.');
    }
    file_put_contents(storage_path('installed'), "Docker CRM installed\n", LOCK_EX);
    file_put_contents($marker, "Docker CRM bootstrap complete\n", LOCK_EX);
    echo "Isolated Docker database initialized. Admin credentials are in the private .env.docker.\n";
    exit(0);
} catch (Throwable $exception) {
    // Laravel's CLI exception handler may otherwise report an uncaught error
    // without a failing status when bootstrapped directly.
    fwrite(STDERR, 'Docker initialization failed: '.$exception::class.': '.$exception->getMessage().PHP_EOL);
    exit(1);
}
