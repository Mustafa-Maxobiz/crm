<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DESCRIPTION = 'Dedicated role for the LGE Job Applications workflow.';

    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        $existing = DB::table('roles')
            ->whereIn(DB::raw('LOWER(TRIM(name))'), ['lge – jobs', 'lge - jobs', 'lge jobs'])
            ->exists();

        if ($existing) {
            return;
        }

        DB::table('roles')->insert([
            'name'            => 'LGE – Jobs',
            'description'     => self::DESCRIPTION,
            'permission_type' => 'custom',
            'permissions'     => json_encode([
                'job_applications',
                'job_applications.view',
                'job_applications.create',
                'job_applications.edit',
            ]),
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        $roleIds = DB::table('roles')
            ->where('description', self::DESCRIPTION)
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            $isAssigned = (Schema::hasTable('user_roles') && DB::table('user_roles')->where('role_id', $roleId)->exists())
                || DB::table('users')->where('role_id', $roleId)->exists();

            if (! $isAssigned) {
                DB::table('roles')->where('id', $roleId)->delete();
            }
        }
    }
};
