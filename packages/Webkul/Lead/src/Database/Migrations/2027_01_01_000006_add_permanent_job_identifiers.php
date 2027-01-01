<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private function initials(string $name, string $fallback): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', Str::ascii($name), -1, PREG_SPLIT_NO_EMPTY);
        return substr(strtoupper(implode('', array_map(fn ($word) => $word[0], $words))), 0, 6) ?: $fallback;
    }

    private function uniqueCode(string $base, int $id, array &$used): string
    {
        $code = $base;
        if (isset($used[$code])) {
            $code = $base.$id;
            while (isset($used[$code])) {
                $code .= 'X';
            }
        }
        $used[$code] = true;
        return $code;
    }

    public function up(): void
    {
        Schema::table('job_sources', fn (Blueprint $table) => $table->string('prefix', 24)->nullable()->unique());
        Schema::table('users', fn (Blueprint $table) => $table->string('job_developer_prefix', 32)->nullable()->unique());
        Schema::table('job_applications', function (Blueprint $table) {
            $table->string('job_id', 140)->nullable()->unique();
            $table->string('external_job_id', 80)->nullable();
        });

        $defaults = ['LinkedIn' => 'LI', 'Indeed' => 'IN', 'Glassdoor' => 'GD', 'Wellfound' => 'WF', 'Company Website' => 'CW', 'Referral' => 'REF'];
        $sourceCodes = ['NOSRC' => true];
        DB::table('job_sources')->orderBy('id')->chunkById(200, function ($sources) use ($defaults, &$sourceCodes) {
            foreach ($sources as $source) {
                $base = $defaults[$source->name] ?? $this->initials($source->name, 'SRC');
                DB::table('job_sources')->where('id', $source->id)->update(['prefix' => $this->uniqueCode($base, $source->id, $sourceCodes)]);
            }
        });

        $roles = DB::table('roles')->whereRaw('LOWER(TRIM(name)) = ?', ['developer'])->pluck('id');
        $developerCodes = ['NODEV' => true];
        DB::table('users')->where(function ($query) use ($roles) {
            $query->whereIn('role_id', $roles)->orWhereIn('id', DB::table('user_roles')->whereIn('role_id', $roles)->select('user_id'))
                ->orWhereIn('id', DB::table('job_applications')->whereNotNull('developer_profile_user_id')->select('developer_profile_user_id'));
        })->orderBy('id')->chunkById(200, function ($users) use (&$developerCodes) {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update([
                    'job_developer_prefix' => $this->uniqueCode($this->initials($user->name, 'DEV'), $user->id, $developerCodes),
                ]);
            }
        });

        DB::table('job_applications')->orderBy('id')->chunkById(200, function ($applications) {
            $sources = DB::table('job_sources')->whereIn('id', $applications->pluck('job_source_id')->filter())->pluck('prefix', 'id');
            $developers = DB::table('users')->whereIn('id', $applications->pluck('developer_profile_user_id')->filter())->pluck('job_developer_prefix', 'id');
            foreach ($applications as $application) {
                $source = $sources[$application->job_source_id] ?? 'NOSRC';
                $developer = $developers[$application->developer_profile_user_id] ?? 'NODEV';
                $suffix = 'LEGACY-'.$application->id;
                DB::table('job_applications')->where('id', $application->id)->update([
                    'external_job_id' => $suffix,
                    'job_id' => $source.'_'.$developer.'_'.$suffix,
                ]);
            }
        });

        Schema::table('job_sources', fn (Blueprint $table) => $table->string('prefix', 24)->nullable(false)->change());
        Schema::table('job_applications', function (Blueprint $table) {
            $table->string('job_id', 140)->nullable(false)->change();
            $table->string('external_job_id', 80)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('job_applications')->exists()) {
            throw new \RuntimeException('Refusing to remove permanent Job IDs while applications exist.');
        }
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropUnique(['job_id']);
            $table->dropColumn(['job_id', 'external_job_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['job_developer_prefix']);
            $table->dropColumn('job_developer_prefix');
        });
        Schema::table('job_sources', function (Blueprint $table) {
            $table->dropUnique(['prefix']);
            $table->dropColumn('prefix');
        });
    }
};
