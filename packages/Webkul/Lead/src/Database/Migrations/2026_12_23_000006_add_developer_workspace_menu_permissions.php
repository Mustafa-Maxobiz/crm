<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MENU_PERMISSIONS = [
        'developer_activities_index',
        'developer_calendar',
        'developer_notifications',
        'role_dashboard_calendar_view',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        DB::table('roles')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['developer'])
            ->get(['id', 'permissions'])
            ->each(function ($role): void {
                $permissions = json_decode((string) $role->permissions, true);

                if (! is_array($permissions)) {
                    $permissions = [];
                }

                $updated = array_values(array_unique([
                    ...$permissions,
                    ...self::MENU_PERMISSIONS,
                ]));

                if ($updated !== $permissions) {
                    DB::table('roles')->where('id', $role->id)->update([
                        'permissions' => json_encode($updated),
                        'updated_at'  => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        DB::table('roles')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['developer'])
            ->get(['id', 'permissions'])
            ->each(function ($role): void {
                $permissions = json_decode((string) $role->permissions, true);

                if (! is_array($permissions)) {
                    return;
                }

                $updated = array_values(array_diff($permissions, self::MENU_PERMISSIONS));

                if ($updated !== $permissions) {
                    DB::table('roles')->where('id', $role->id)->update([
                        'permissions' => json_encode($updated),
                        'updated_at'  => now(),
                    ]);
                }
            });
    }
};
