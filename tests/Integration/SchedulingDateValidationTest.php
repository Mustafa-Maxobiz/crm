<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\User\Models\User;
use Webkul\User\Services\ActiveRoleService;

class SchedulingDateValidationTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    public function test_activity_dates_are_validated_and_canonical_times_are_preserved(): void
    {
        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Scheduling test role',
            'permission_type' => 'all',
            'permissions' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $owner = User::query()->create([
            'name' => 'Scheduling test owner',
            'email' => 'scheduling-validation@example.test',
            'password' => bcrypt('test'),
            'status' => 1,
            'role_id' => $roleId,
            'view_permission' => 'personal',
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $owner->id, 'role_id' => $roleId, 'is_tl' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner, 'user')->withSession([ActiveRoleService::SESSION_KEY => $roleId]);
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);

        $payload = [
            'title' => 'Scheduling regression',
            'type' => 'call',
            'schedule_from' => '2027-07-15 18:30:00',
            'schedule_to' => '2027-07-15 19:30:00',
        ];

        $this->postJson(route('admin.activities.store'), array_replace($payload, [
            'schedule_from' => '__invalid_schedule_time__',
        ]))->assertUnprocessable()->assertJsonValidationErrors('schedule_from');

        $this->postJson(route('admin.activities.store'), array_replace($payload, [
            'schedule_to' => '2027-07-15 18:15:00',
        ]))->assertUnprocessable()->assertJsonValidationErrors('schedule_to');

        $this->postJson(route('admin.activities.store'), $payload)->assertSuccessful();
        $activityId = DB::table('activities')->where('title', $payload['title'])->where('user_id', $owner->id)->value('id');
        $this->assertNotNull($activityId);
        $this->assertDatabaseHas('activities', [
            'id' => $activityId, 'schedule_from' => $payload['schedule_from'], 'schedule_to' => $payload['schedule_to'],
        ]);

        $this->putJson(route('admin.activities.update', $activityId), [
            'schedule_to' => '__invalid_schedule_time__',
        ])->assertUnprocessable()->assertJsonValidationErrors('schedule_to');
        $this->putJson(route('admin.activities.update', $activityId), [
            'schedule_from' => '2027-01-15 19:30:00', 'schedule_to' => '2027-01-15 20:30:00',
        ])->assertSuccessful();
        $this->assertDatabaseHas('activities', [
            'id' => $activityId, 'schedule_from' => '2027-01-15 19:30:00', 'schedule_to' => '2027-01-15 20:30:00',
        ]);
    }
}
