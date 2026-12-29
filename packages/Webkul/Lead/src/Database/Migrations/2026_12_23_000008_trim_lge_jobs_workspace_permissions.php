<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OBSOLETE = [
        'job_applications_today_calendar',
        'job_applications_pipeline',
        'job_applications_activity_history',
    ];

    public function up(): void
    {
        $role = DB::table('roles')->whereIn(DB::raw('LOWER(TRIM(name))'), ['lge – jobs', 'lge - jobs', 'lge jobs'])->first();
        if (! $role || $role->permission_type === 'all') {
            return;
        }

        $permissions = json_decode($role->permissions ?? '[]', true) ?: [];
        DB::table('roles')->where('id', $role->id)->update([
            'permissions' => json_encode(array_values(array_diff($permissions, self::OBSOLETE))),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Intentionally do not restore obsolete navigation permissions.
    }
};
