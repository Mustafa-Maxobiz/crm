<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\Lead\Models\JobApplication;
use Webkul\Lead\Services\DeveloperJobActivityService;
use Webkul\Lead\Services\JobApplicationService;
use Webkul\User\Models\User;
use Webkul\User\Services\ActiveRoleService;

class DeveloperJobActivitiesTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $migration = require base_path('packages/Webkul/Lead/src/Database/Migrations/2026_12_23_000006_add_developer_workspace_menu_permissions.php');
        $migration->up();
    }

    public function test_lge_and_developer_dates_are_rendered_day_first_without_changing_schedules(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Day-first LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Day-first Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $start = now()->addDays(10)->setTime(14, 15, 0);
        $activity = app(DeveloperJobActivityService::class)->create($application, [
            'type' => 'interview', 'title' => 'Day-first interview',
            'assigned_developer_id' => $developerId,
            'scheduled_start' => $start, 'scheduled_end' => $start->copy()->addHour(),
        ], User::query()->findOrFail($lgeId));

        $this->actAs($lgeId, $jobsRoleId);
        $this->get(route('admin.job_applications.index', ['view_type' => 'kanban']))
            ->assertOk()->assertViewHas('kanbanApplications', function ($buckets) use ($application) {
                $card = $buckets[$application->bucket]->firstWhere('id', $application->id);

                return $card['application_date'] === $application->application_date->toDateString();
            });
        $table = $this->get(route('admin.job_applications.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $record = collect($table->json('records'))->firstWhere('id', $application->id);
        $this->assertSame($application->application_date->format('d/m/Y'), $record['application_date']);
        $this->get(route('admin.job_applications.show', $application->id))
            ->assertOk()->assertSee($start->format('d/m/Y g:i A'));
        $this->get(route('admin.notifications.activities'))
            ->assertOk()->assertSee($start->format('d/m/Y'));

        $this->actAs($developerId, $developerRoleId);
        $this->get(route('admin.developer.activities.show', $activity->id))
            ->assertOk()->assertSee($start->format('d/m/Y H:i'));
        $this->get(route('admin.developer.activities.index'))
            ->assertOk()->assertSee($start->format('d/m/Y g:i A'));
        $this->get(route('admin.developer.notifications.index'))
            ->assertOk()->assertSee(now()->format('d/m/Y'));
        $this->assertDatabaseHas('developer_job_activities', [
            'id' => $activity->id, 'scheduled_start' => $start->format('Y-m-d H:i:s'),
        ]);

        $this->assertTrue(\Webkul\Admin\Support\DateDisplay::usesDayFirst('LGE'));
        $this->assertTrue(\Webkul\Admin\Support\DateDisplay::usesDayFirst('LGE – Jobs'));
        $this->assertTrue(\Webkul\Admin\Support\DateDisplay::usesDayFirst('Developer'));
        $this->assertFalse(\Webkul\Admin\Support\DateDisplay::usesDayFirst('SDR'));
    }

    public function test_developer_role_is_separate_and_activity_workflow_supports_multiple_rounds(): void
    {
        $migration = require base_path('packages/Webkul/Lead/src/Database/Migrations/2026_12_23_000004_create_developer_role_and_job_activities.php');
        $migration->up();
        $menuPermissionsMigration = require base_path('packages/Webkul/Lead/src/Database/Migrations/2026_12_23_000006_add_developer_workspace_menu_permissions.php');
        $menuPermissionsMigration->up();
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $existingRoleAssignments = DB::table('user_roles')->where('role_id', $developerRoleId)->orderBy('user_id')->pluck('user_id')->all();
        $migration->up();
        $this->assertSame(1, DB::table('roles')->where('name', 'Developer')->count());
        $this->assertSame($existingRoleAssignments, DB::table('user_roles')->where('role_id', $developerRoleId)->orderBy('user_id')->pluck('user_id')->all());
        $permissions = json_decode(DB::table('roles')->where('id', $developerRoleId)->value('permissions'), true);
        $this->assertContains('developer_dashboard', $permissions);
        $this->assertContains('developer_activities', $permissions);
        $this->assertContains('developer_activities_index', $permissions);
        $this->assertContains('developer_calendar', $permissions);
        $this->assertContains('developer_notifications', $permissions);
        $this->assertNotContains('dashboard', $permissions);
        $this->assertNotContains('job_applications', $permissions);

        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Activity LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Activity Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $this->actAs($lgeId, $jobsRoleId);

        $this->post(route('admin.job_applications.developer_activities.store', $application->id), [
            'type' => 'interview', 'title' => 'Technical Interview', 'assigned_developer_id' => $developerId,
            'scheduled_start' => now()->addDay()->format('Y-m-d H:i:s'), 'scheduled_end' => now()->addDay()->addHour()->format('Y-m-d H:i:s'),
            'meeting_location' => 'Room 1', 'instructions' => 'Discuss Laravel architecture.',
        ])->assertRedirect();
        $this->post(route('admin.job_applications.developer_activities.store', $application->id), [
            'type' => 'assessment', 'title' => 'Take-home assessment', 'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://example.test/assessment', 'deadline' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'instructions' => 'Build a small API.',
        ])->assertRedirect();

        $activities = DeveloperJobActivity::query()->where('job_application_id', $application->id)->orderBy('type')->get();
        $this->assertCount(2, $activities);
        $this->assertSame('new_application', $application->fresh()->bucket);
        $this->assertSame(2, DB::table('developer_job_activity_notifications')->where('recipient_user_id', $developerId)->count());
    }

    public function test_activity_forms_validate_and_persist_only_relevant_fields(): void
    {
        $jobsRoleId = $this->jobsRoleId();
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $lgeId = $this->makeUser('Dynamic Form LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Dynamic Form Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $this->actAs($lgeId, $jobsRoleId);
        $store = route('admin.job_applications.developer_activities.store', $application->id);
        $common = ['title' => 'Dynamic Form', 'assigned_developer_id' => $developerId];
        $interviewFields = [
            'scheduled_start' => now()->addDay()->toDateTimeString(),
            'scheduled_end' => now()->addDay()->addHour()->toDateTimeString(),
            'meeting_location' => 'Room 1',
            'meeting_url' => 'https://example.test/interview',
        ];
        $assessmentFields = [
            'assessment_url' => 'https://example.test/assessment',
            'deadline' => now()->addDays(2)->toDateTimeString(),
        ];

        $this->post($store, $common + ['type' => 'interview'] + $assessmentFields)
            ->assertSessionHasErrors(['scheduled_start', 'scheduled_end', 'meeting_location']);
        $this->post($store, $common + ['type' => 'assessment'] + $interviewFields)
            ->assertSessionHasErrors(['assessment_url', 'deadline']);
        $this->assertCount(0, $application->developerActivities()->get());

        $this->post($store, $common + ['type' => 'interview'] + $interviewFields + $assessmentFields)
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post($store, $common + ['type' => 'assessment'] + $assessmentFields + $interviewFields)
            ->assertSessionHasNoErrors()->assertRedirect();
        $interview = $application->developerActivities()->where('type', 'interview')->firstOrFail();
        $assessment = $application->developerActivities()->where('type', 'assessment')->firstOrFail();
        $this->assertNull($interview->deadline);
        $this->assertNull($interview->assessment_url);
        foreach (array_keys($interviewFields) as $field) {
            $this->assertNull($assessment->{$field});
        }

        $this->put(route('admin.job_applications.developer_activities.update', [$application->id, $interview->id]),
            $common + ['type' => 'assessment'] + $interviewFields + ['assessment_url' => 'not a URL', 'deadline' => 'not a date'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->put(route('admin.job_applications.developer_activities.update', [$application->id, $assessment->id]),
            $common + ['type' => 'interview'] + $assessmentFields + ['scheduled_start' => 'not a date'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('interview', $interview->fresh()->type);
        $this->assertSame('Room 1', $interview->fresh()->meeting_location);
        $this->assertNull($interview->fresh()->deadline);
        $this->assertNull($interview->fresh()->assessment_url);
        $this->assertSame('assessment', $assessment->fresh()->type);
        foreach (array_keys($interviewFields) as $field) {
            $this->assertNull($assessment->fresh()->{$field});
        }

        $this->put(route('admin.job_applications.developer_activities.update', [$application->id, $interview->id]),
            $common + ['type' => 'assessment'] + $assessmentFields)
            ->assertSessionHasErrors(['scheduled_start', 'scheduled_end']);
        $this->actAs($developerId, $developerRoleId);
        $this->put(route('admin.job_applications.developer_activities.update', [$application->id, $interview->id]),
            $common + $interviewFields)->assertUnauthorized();
    }

    public function test_developer_scope_reassignment_completion_and_parent_bucket_are_enforced(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Completion Responsible LGE', [$jobsRoleId]);
        $developerA = $this->makeUser('Assigned Developer A', [$developerRoleId]);
        $developerB = $this->makeUser('Assigned Developer B', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $service = app(DeveloperJobActivityService::class);
        $activity = $service->create($application, [
            'type' => 'interview', 'title' => 'Interview Round', 'assigned_developer_id' => $developerA,
            'scheduled_start' => now()->addHour(), 'scheduled_end' => now()->addHours(2),
        ], User::query()->findOrFail($lgeId));

        $this->actAs($developerB, $developerRoleId);
        $this->get(route('admin.developer.activities.show', $activity->id))->assertNotFound();
        $this->get(route('admin.job_applications.index'))->assertUnauthorized();
        $this->get(route('admin.job_applications.edit', $application->id))->assertForbidden();
        $this->put(route('admin.job_applications.update', $application->id), [
            'company_name' => 'Forged Developer Edit', 'position' => 'Changed', 'application_date' => now()->toDateString(), 'bucket' => 'won',
        ])->assertForbidden();
        $this->post(route('admin.job_applications.store'), [
            'company_name' => 'Forged Developer Application', 'position' => 'Changed', 'application_date' => now()->toDateString(),
        ])->assertUnauthorized();
        $this->postJson(route('admin.job_applications.transition', $application->id), ['bucket' => 'lost', 'loss_reason' => 'other'])->assertForbidden();

        DB::table('developer_job_activity_notifications')->insert([
            'developer_job_activity_id' => $activity->id, 'recipient_user_id' => $developerA,
            'event_key' => 'reminder-interview-15m-schedule-1-assignment-1', 'payload' => json_encode(['type' => 'reminder']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actAs($lgeId, $jobsRoleId);
        $service->update($activity, [
            'assigned_developer_id' => $developerB, 'title' => 'Interview Rescheduled',
            'scheduled_start' => now()->addDays(2), 'scheduled_end' => now()->addDays(2)->addHour(),
        ], User::query()->findOrFail($lgeId));
        $service->update($activity, [
            'scheduled_start' => now()->addDays(3), 'scheduled_end' => now()->addDays(3)->addHour(),
        ], User::query()->findOrFail($lgeId));
        $this->assertSame(1, $activity->fresh()->events()->where('event_type', 'rescheduled')->count());
        $this->assertSame(1, DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)->where('recipient_user_id', $developerB)->where('event_key', 'like', 'rescheduled-%')->count());
        $this->assertNotNull(DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)->where('recipient_user_id', $developerA)->where('event_key', 'like', 'reminder-%')->value('read_at'));
        $this->assertSame(1, DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)->where('recipient_user_id', $developerB)->where('event_key', 'like', 'assignment-%')->count());
        $this->actAs($developerA, $developerRoleId);
        $this->get(route('admin.developer.activities.show', $activity->id))->assertNotFound();
        $this->actAs($developerB, $developerRoleId);
        $this->get(route('admin.developer.activities.show', $activity->id))->assertOk()->assertSee('Interview Rescheduled');
        $this->put(route('admin.developer.activities.complete', $activity->id), [
            'notes' => 'Strong systems knowledge.', 'review' => 'Recommend for next round.', 'outcome' => 'recommend',
        ])->assertRedirect();
        $this->put(route('admin.developer.activities.complete', $activity->id), [
            'notes' => 'Repeated submit.', 'review' => 'Duplicate.', 'outcome' => 'hold',
        ])->assertRedirect();
        $fresh = $activity->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertSame($developerB, (int) $fresh->completed_by);
        $this->assertSame('Strong systems knowledge.', $fresh->notes);
        $this->assertSame('new_application', $application->fresh()->bucket);
        $this->assertSame(1, $fresh->events()->where('event_type', 'completed')->count());
        $this->assertSame(1, DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)->where('recipient_user_id', $lgeId)->where('event_key', 'completed')->count());
        $this->actAs($lgeId, $jobsRoleId);
        $this->get(route('admin.job_applications.show', $application->id))->assertOk()->assertSee('Strong systems knowledge.')->assertSee('Recommend for next round.');
    }

    public function test_completion_notification_goes_to_current_assigned_lge_and_never_historical_creator(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $previousLge = $this->makeUser('Previous Responsible LGE', [$jobsRoleId]);
        $currentLge = $this->makeUser('Current Responsible LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Current Recipient Developer', [$developerRoleId]);
        $application = $this->makeApplication($previousLge);
        DB::table('job_applications')->where('id', $application->id)->update(['assigned_user_id' => $previousLge]);
        $activity = app(DeveloperJobActivityService::class)->create($application->fresh(), [
            'type' => 'interview', 'title' => 'Ownership Transfer Interview', 'assigned_developer_id' => $developerId,
            'scheduled_start' => now()->addHour(), 'scheduled_end' => now()->addHours(2),
        ], User::query()->findOrFail($previousLge));

        DB::table('job_applications')->where('id', $application->id)->update(['assigned_user_id' => $currentLge]);
        $this->actAs($developerId, $developerRoleId);
        $this->put(route('admin.developer.activities.complete', $activity->id), [
            'notes' => 'Completed after handoff.', 'review' => 'Good.', 'outcome' => 'recommend',
        ])->assertRedirect();

        $this->assertSame($previousLge, (int) $activity->fresh()->created_by);
        $this->assertSame(1, DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)->where('recipient_user_id', $currentLge)->where('event_key', 'completed')->count());
        $this->assertSame(0, DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)->where('recipient_user_id', $previousLge)->where('event_key', 'completed')->count());
    }

    public function test_activity_notifications_cover_assignment_updates_and_lifecycle_in_both_inboxes(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $creatorId = $this->makeUser('Notification Creator', [$jobsRoleId]);
        $lgeId = $this->makeUser('Notification Owner', [$jobsRoleId]);
        $developerId = $this->makeUser('Notification Developer', [$developerRoleId]);
        $otherId = $this->makeUser('Unrelated Developer', [$developerRoleId]);
        $application = $this->makeApplication($creatorId);
        $application->update(['assigned_user_id' => $lgeId]);
        $this->actAs($lgeId, $jobsRoleId);
        $lge = User::query()->findOrFail($lgeId);
        $service = app(DeveloperJobActivityService::class);
        $activity = $service->create($application, [
            'type' => 'assessment', 'title' => 'Notification Assessment', 'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://example.test/task', 'deadline' => now()->addDay(),
        ], $lge);
        $notices = fn () => DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id);
        $this->assertSame(1, $notices()->where('recipient_user_id', $developerId)->where('event_key', 'like', 'assignment-%')->count());
        $service->update($activity, ['instructions' => 'Updated instructions', 'deadline' => $activity->deadline->format('Y-m-d\TH:i:s')], $lge);
        $service->update($activity, ['instructions' => 'Updated instructions'], $lge);
        $this->assertSame(1, $notices()->where('recipient_user_id', $developerId)->where('event_key', 'like', 'updated-%')->count());
        $this->assertSame(0, $notices()->where('event_key', 'like', 'rescheduled-%')->count());
        $service->update($activity, ['assessment_url' => 'https://example.test/new-task'], $lge);
        $this->assertSame(2, $notices()->where('recipient_user_id', $developerId)->where('event_key', 'like', 'updated-%')->count());
        $this->actAs($developerId, $developerRoleId);
        $this->get(route('admin.notifications.index'))->assertOk()->assertSee('Assessment assigned: Notification Assessment')->assertSee('Assessment updated: Notification Assessment');
        $this->put(route('admin.developer.activities.start', $activity->id))->assertRedirect();
        $this->put(route('admin.developer.activities.start', $activity->id))->assertRedirect();
        $completion = ['submission_url' => 'https://example.test/result', 'review' => 'Done', 'outcome' => 'recommend'];
        $this->put(route('admin.developer.activities.complete', $activity->id), $completion)->assertRedirect();
        $this->put(route('admin.developer.activities.complete', $activity->id), $completion)->assertRedirect();
        foreach (['started', 'completed'] as $event) {
            $this->assertSame(1, $notices()->where('recipient_user_id', $lgeId)->where('event_key', $event)->count());
            $this->assertSame(0, $notices()->where('recipient_user_id', $creatorId)->where('event_key', $event)->count());
        }
        $this->actAs($lgeId, $jobsRoleId);
        $this->get(route('admin.notifications.index'))->assertOk()->assertSee('Assessment started: Notification Assessment')->assertSee('Assessment completed: Notification Assessment');
        $this->actAs($otherId, $developerRoleId);
        $this->get(route('admin.notifications.index'))->assertOk()->assertDontSee('Notification Assessment');
    }

    public function test_queued_reminders_are_hidden_after_reschedule_reassignment_completion_or_cancellation(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Reminder Invalidation LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Reminder Invalidation Developer', [$developerRoleId]);
        $otherDeveloperId = $this->makeUser('Reminder New Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $service = app(DeveloperJobActivityService::class);
        $base = now(config('app.timezone'));
        $activities = [];
        foreach (['reschedule', 'reassign', 'complete', 'cancel'] as $case) {
            $activities[$case] = $service->create($application, [
                'type' => 'interview', 'title' => 'Reminder '.$case, 'assigned_developer_id' => $developerId,
                'scheduled_start' => $base->copy()->addMinutes(15), 'scheduled_end' => $base->copy()->addMinutes(45),
            ], User::query()->findOrFail($lgeId));
        }
        $this->travelTo($base);
        Artisan::call('developer-activities:send-reminders');
        $this->travelBack();
        $this->assertCount(4, $service->notificationsForDeveloper($developerId)->filter(fn ($row) => str_starts_with($row->event_key, 'reminder-')));

        $manager = User::query()->findOrFail($lgeId);
        $service->update($activities['reschedule'], [
            'scheduled_start' => $base->copy()->addDays(2), 'scheduled_end' => $base->copy()->addDays(2)->addHour(),
        ], $manager);
        $service->update($activities['reassign'], ['assigned_developer_id' => $otherDeveloperId], $manager);
        $this->actAs($developerId, $developerRoleId);
        $service->complete($activities['complete'], ['notes' => 'Done', 'review' => 'Reviewed', 'outcome' => 'recommend'], User::query()->findOrFail($developerId));
        $this->actAs($lgeId, $jobsRoleId);
        $service->cancel($activities['cancel'], User::query()->findOrFail($lgeId));

        $visible = $service->notificationsForDeveloper($developerId)->filter(fn ($row) => str_starts_with($row->event_key, 'reminder-'));
        $this->assertCount(0, $visible);
    }

    public function test_assessment_completion_and_reminder_command_are_idempotent_and_exclude_cancelled_work(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Reminder Responsible LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Reminder Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $base = now(config('app.timezone'));
        $service = app(DeveloperJobActivityService::class);
        $interview = $service->create($application, [
            'type' => 'interview', 'title' => 'Reminder Interview', 'assigned_developer_id' => $developerId,
            'scheduled_start' => $base->copy()->addMinutes(15), 'scheduled_end' => $base->copy()->addMinutes(45),
        ], User::query()->findOrFail($lgeId));
        $assessment = $service->create($application, [
            'type' => 'assessment', 'title' => 'Reminder Assessment', 'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://example.test/task', 'deadline' => $base->copy()->addDay(),
        ], User::query()->findOrFail($lgeId));
        $cancelled = $service->create($application, [
            'type' => 'interview', 'title' => 'Cancelled Reminder Interview', 'assigned_developer_id' => $developerId,
            'scheduled_start' => $base->copy()->addMinutes(15), 'scheduled_end' => $base->copy()->addMinutes(45),
        ], User::query()->findOrFail($lgeId));
        $service->cancel($cancelled, User::query()->findOrFail($lgeId));
        $completed = $service->create($application, [
            'type' => 'interview', 'title' => 'Completed Reminder Interview', 'assigned_developer_id' => $developerId,
            'scheduled_start' => $base->copy()->addMinutes(15), 'scheduled_end' => $base->copy()->addMinutes(45),
        ], User::query()->findOrFail($lgeId));
        DB::table('developer_job_activities')->where('id', $completed->id)->update(['status' => 'completed', 'completed_at' => $base, 'completed_by' => $developerId]);

        $this->travelTo($base);
        Artisan::call('developer-activities:send-reminders');
        Artisan::call('developer-activities:send-reminders');
        $this->travelBack();
        $reminders = DB::table('developer_job_activity_notifications')->where('recipient_user_id', $developerId)->where('event_key', 'like', 'reminder-%')->get();
        $this->assertCount(2, $reminders, json_encode($reminders->map(fn ($row) => ['activity_id' => $row->developer_job_activity_id, 'event_key' => $row->event_key])->all()));
        $this->assertSame(0, DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $cancelled->id)->where('event_key', 'like', 'reminder-%')->count());
        $this->assertSame(0, DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $completed->id)->where('event_key', 'like', 'reminder-%')->count());

        $this->actAs($developerId, $developerRoleId);
        $this->put(route('admin.developer.activities.complete', $assessment->id), [
            'submission_url' => 'https://example.test/submission', 'submission_notes' => 'Completed the required work.',
            'review' => 'Implementation notes and tests included.', 'outcome' => 'recommend',
        ])->assertRedirect();
        $this->assertSame('completed', $assessment->fresh()->status);
        $this->assertSame('https://example.test/submission', $assessment->fresh()->submission_url);
        $this->assertSame('new_application', $application->fresh()->bucket);
        $this->assertSame(1, DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $assessment->id)->where('recipient_user_id', $lgeId)->where('event_key', 'completed')->count());
    }

    public function test_active_role_separates_developer_workspace_from_job_applications(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $dualUserId = $this->makeUser('Dual Developer and LGE User', [$developerRoleId, $jobsRoleId]);
        $this->actAs($dualUserId, $jobsRoleId);
        $application = $this->makeApplication($dualUserId);
        $activity = app(DeveloperJobActivityService::class)->create($application, [
            'type' => 'assessment', 'title' => 'Private Developer Task', 'assigned_developer_id' => $dualUserId,
            'assessment_url' => 'https://example.test/task', 'deadline' => now()->addDay(),
        ], User::query()->findOrFail($dualUserId));

        $this->actAs($dualUserId, $developerRoleId);
        $dashboard = $this->get(route('admin.developer.dashboard'))
            ->assertOk()
            ->assertSee('Developer Dashboard')
            ->assertSee('My Activities')
            ->assertSee('My Calendar')
            ->assertSee('Notifications')
            ->assertDontSee('Sales Leads')
            ->assertDontSee('Job Applications');
        $this->assertSame(1, $this->countActiveDeveloperDesktopLinks($dashboard->getContent()));
        $activitiesPage = $this->get(route('admin.developer.activities.index'))->assertOk()->assertSee('My Activities');
        $this->assertSame(1, $this->countActiveDeveloperDesktopLinks($activitiesPage->getContent()));
        $this->assertStringContainsString('href="http://localhost/admin/developer/activities"', $activitiesPage->getContent());
        $calendarPage = $this->get(route('admin.developer.calendar', ['mode' => 'month']))->assertOk()->assertSee('My Calendar')->assertSee('Interviews and assessments')->assertSee('v-sdr-dashboard-calendar');
        $this->assertSame(1, $this->countActiveDeveloperDesktopLinks($calendarPage->getContent()));
        $notificationsPage = $this->get(route('admin.developer.notifications.index'))->assertOk()->assertSee('Notifications');
        $this->assertSame(1, $this->countActiveDeveloperDesktopLinks($notificationsPage->getContent()));
        $this->get(route('admin.job_applications.index'))->assertUnauthorized();
        $this->get(route('admin.developer.activities.show', $activity->id))->assertOk();

        $this->actAs($dualUserId, $jobsRoleId);
        $this->get(route('admin.job_applications.show', $application->id))->assertOk();
        $this->get(route('admin.job_applications.index'))
            ->assertOk()
            ->assertSee('Job Applications')
            ->assertDontSee('Developer Dashboard');
        $this->get(route('admin.developer.dashboard'))->assertUnauthorized();
        $this->get(route('admin.developer.activities.show', $activity->id))->assertUnauthorized();
    }

    public function test_developer_dashboard_calendar_api_returns_only_the_current_developers_job_activities(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Calendar API LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Calendar API Developer', [$developerRoleId]);
        $otherDeveloperId = $this->makeUser('Other Calendar Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $base = now(config('app.timezone'))->startOfDay();
        $service = app(DeveloperJobActivityService::class);
        $assigned = $service->create($application, [
            'type' => 'interview', 'title' => 'Developer Calendar API Interview', 'assigned_developer_id' => $developerId,
            'scheduled_start' => $base->copy()->addHours(10), 'scheduled_end' => $base->copy()->addHours(11),
        ], User::query()->findOrFail($lgeId));
        $service->create($application, [
            'type' => 'assessment', 'title' => 'Other Developer Private Assessment', 'assigned_developer_id' => $otherDeveloperId,
            'assessment_url' => 'https://example.test/private', 'deadline' => $base->copy()->addHours(15),
        ], User::query()->findOrFail($lgeId));

        $this->actAs($developerId, $developerRoleId);
        $response = $this->get(route('admin.dashboard.calendar_events', [
            'variant' => 'developer', 'view_type' => 'day', 'date' => $base->toDateString(),
        ]))->assertOk()->assertJsonPath('events.0.activity_id', $assigned->id);
        $this->assertCount(1, $response->json('events'));
        $this->assertSame('Developer Calendar API Interview', $response->json('events.0.title'));

        $this->actAs($otherDeveloperId, $developerRoleId);
        $this->get(route('admin.dashboard.calendar_events', [
            'variant' => 'developer', 'view_type' => 'day', 'date' => $base->toDateString(),
        ]))->assertOk()->assertJsonMissing(['title' => 'Developer Calendar API Interview']);
    }

    public function test_dashboard_counts_distinct_completed_applications_and_keeps_sales_metrics_separate(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Metrics LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Metrics Developer', [$developerRoleId]);
        $wonApp = $this->makeApplication($lgeId);
        $lostApp = $this->makeApplication($lgeId);
        $service = app(DeveloperJobActivityService::class);
        $wonFirst = $service->create($wonApp, ['type' => 'interview', 'title' => 'Won Interview One', 'assigned_developer_id' => $developerId, 'scheduled_start' => now(), 'scheduled_end' => now()->addHour()], User::query()->findOrFail($lgeId));
        $wonSecond = $service->create($wonApp, ['type' => 'assessment', 'title' => 'Won Assessment Two', 'assigned_developer_id' => $developerId, 'assessment_url' => 'https://example.test/a', 'deadline' => now()->addDay()], User::query()->findOrFail($lgeId));
        $lostActivity = $service->create($lostApp, ['type' => 'interview', 'title' => 'Lost Interview', 'assigned_developer_id' => $developerId, 'scheduled_start' => now(), 'scheduled_end' => now()->addHour()], User::query()->findOrFail($lgeId));
        $cancelledActivity = $service->create($wonApp, ['type' => 'interview', 'title' => 'Cancelled Performance Interview', 'assigned_developer_id' => $developerId, 'scheduled_start' => now(), 'scheduled_end' => now()->addHour()], User::query()->findOrFail($lgeId));
        DB::table('developer_job_activities')->where('id', $cancelledActivity->id)->update(['status' => 'cancelled', 'completed_at' => now(), 'completed_by' => $developerId]);
        app(JobApplicationService::class)->update($wonApp, ['bucket' => 'won']);
        app(JobApplicationService::class)->update($lostApp, ['bucket' => 'lost']);

        $this->actAs($developerId, $developerRoleId);
        $this->put(route('admin.developer.activities.complete', $wonFirst->id), ['notes' => 'Interview done', 'review' => 'Good', 'outcome' => 'recommend'])->assertRedirect();
        $this->put(route('admin.developer.activities.complete', $wonSecond->id), ['submission_notes' => 'Assessment done', 'review' => 'Good work', 'outcome' => 'recommend'])->assertRedirect();
        $this->put(route('admin.developer.activities.complete', $lostActivity->id), ['notes' => 'Interview done', 'review' => 'No hire', 'outcome' => 'reject'])->assertRedirect();

        $this->get(route('admin.developer.dashboard'))
            ->assertOk()->assertSee('Applications Worked')->assertSee('Won Applications')
            ->assertSee('Lost Applications')->assertSee('50%');
        $this->assertSame(2, (int) DeveloperJobActivity::query()->where('assigned_developer_id', $developerId)->where('status', 'completed')->distinct()->count('job_application_id'));
        $this->assertSame(2, (int) DeveloperJobActivity::query()->where('assigned_developer_id', $developerId)->where('status', 'completed')->distinct()->count('job_application_id'));
    }

    public function test_developer_today_schedule_prioritizes_overdue_then_scheduled_and_hides_completed(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Today Schedule LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Today Schedule Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $service = app(DeveloperJobActivityService::class);
        $now = now(config('app.timezone'));

        $overdueInterview = $service->create($application, [
            'type' => 'interview', 'title' => 'Priority Overdue Interview', 'assigned_developer_id' => $developerId,
            'scheduled_start' => $now->copy()->subHours(2), 'scheduled_end' => $now->copy()->subHour(),
        ], User::query()->findOrFail($lgeId));

        $overdueAssessment = $service->create($application, [
            'type' => 'assessment', 'title' => 'Priority Overdue Assessment', 'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://example.test/overdue', 'deadline' => $now->copy()->subMinutes(30),
        ], User::query()->findOrFail($lgeId));

        $scheduledInterview = $service->create($application, [
            'type' => 'interview', 'title' => 'Scheduled Interview Today', 'assigned_developer_id' => $developerId,
            'scheduled_start' => $now->copy()->addHour(), 'scheduled_end' => $now->copy()->addHours(2),
        ], User::query()->findOrFail($lgeId));

        $completedInterview = $service->create($application, [
            'type' => 'interview', 'title' => 'Completed Interview Must Be Hidden', 'assigned_developer_id' => $developerId,
            'scheduled_start' => $now->copy()->subHours(3), 'scheduled_end' => $now->copy()->subHours(2),
        ], User::query()->findOrFail($lgeId));
        DB::table('developer_job_activities')->where('id', $completedInterview->id)->update([
            'status' => 'completed', 'completed_at' => $now, 'completed_by' => $developerId,
        ]);

        $this->actAs($developerId, $developerRoleId);
        $response = $this->get(route('admin.developer.dashboard'))->assertOk()
            ->assertSee('Priority Overdue Interview')
            ->assertSee('Priority Overdue Assessment')
            ->assertSee('Scheduled Interview Today');

        $content = $response->getContent();
        $schedule = substr($content, strpos($content, '<h2 class="text-lg font-semibold text-gray-800 dark:text-white">Today\'s Schedule</h2>'));
        $schedule = substr($schedule, 0, strpos($schedule, '<h2 class="text-lg font-semibold text-gray-800 dark:text-white">Activity Summary</h2>'));
        $this->assertStringNotContainsString('Completed Interview Must Be Hidden', $schedule);
        $this->assertLessThan(strpos($schedule, 'Scheduled Interview Today'), strpos($schedule, 'Priority Overdue Interview'));
        $this->assertLessThan(strpos($schedule, 'Scheduled Interview Today'), strpos($schedule, 'Priority Overdue Assessment'));
    }

    public function test_administrator_can_manage_developer_activities_under_any_application(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $unrelatedRoleId = $this->makeRole('Unrelated Role With Job Edit', ['job_applications', 'job_applications.view', 'job_applications.edit']);
        $unrelatedId = $this->makeUser('Unrelated Job Editor', [$unrelatedRoleId]);
        $unrelatedApplication = $this->makeApplication($unrelatedId);
        $this->actAs($unrelatedId, $unrelatedRoleId);
        $this->post(route('admin.job_applications.developer_activities.store', $unrelatedApplication->id), [
            'type' => 'assessment', 'title' => 'Must not assign', 'assigned_developer_id' => $this->makeUser('Blocked Target Developer', [$developerRoleId]),
            'assessment_url' => 'https://example.test/blocked', 'deadline' => now()->addDay()->format('Y-m-d H:i:s'),
        ])->assertForbidden();

        $adminRoleId = $this->makeRole('Developer Activity Administrator', [], 'all');
        $adminId = $this->makeUser('Activity Admin', [$adminRoleId]);
        $developerId = $this->makeUser('Admin Assigned Developer', [$developerRoleId]);
        $application = $this->makeApplication($adminId);
        $this->actAs($adminId, $adminRoleId);

        $this->post(route('admin.job_applications.developer_activities.store', $application->id), [
            'type' => 'assessment', 'title' => 'Admin Assigned Assessment', 'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://example.test/admin-assessment', 'deadline' => now()->addDay()->format('Y-m-d H:i:s'),
        ])->assertRedirect();

        $activity = DeveloperJobActivity::query()->where('job_application_id', $application->id)->firstOrFail();
        $this->assertSame($adminId, (int) $activity->created_by);
        $this->assertSame($developerId, (int) $activity->assigned_developer_id);
        $this->get(route('admin.developer.activities.show', $activity->id))->assertOk()->assertSee('Admin Assigned Assessment');
    }

    public function test_my_activities_search_filters_pagination_and_empty_state_are_assignment_scoped(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('My Activities LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('My Activities Developer', [$developerRoleId]);
        $otherDeveloperId = $this->makeUser('Other My Activities Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        DB::table('job_applications')->where('id', $application->id)->update(['company_name' => 'Pagination Search Company', 'position' => 'Backend Engineer']);
        $service = app(DeveloperJobActivityService::class);
        for ($index = 1; $index <= 21; $index++) {
            $service->create($application->fresh(), [
                'type' => 'interview', 'title' => 'Paged Activity '.$index, 'assigned_developer_id' => $developerId,
                'scheduled_start' => now()->addDays($index), 'scheduled_end' => now()->addDays($index)->addHour(),
            ], User::query()->findOrFail($lgeId));
        }
        $assessment = $service->create($application->fresh(), [
            'type' => 'assessment', 'title' => 'Searchable Assessment', 'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://example.test/task', 'deadline' => now()->addDays(30),
        ], User::query()->findOrFail($lgeId));
        $other = $service->create($application->fresh(), [
            'type' => 'interview', 'title' => 'Other Developer Private Activity', 'assigned_developer_id' => $otherDeveloperId,
            'scheduled_start' => now()->addDays(40), 'scheduled_end' => now()->addDays(40)->addHour(),
        ], User::query()->findOrFail($lgeId));

        $this->actAs($developerId, $developerRoleId);
        $this->get(route('admin.developer.activities.index', ['filter' => 'assessments', 'search' => 'Pagination Search Company']))
            ->assertOk()->assertSee('Searchable Assessment')->assertDontSee('Paged Activity 1')->assertDontSee('Other Developer Private Activity');
        $this->get(route('admin.developer.activities.index', ['filter' => 'interviews', 'page' => 2]))
            ->assertOk()->assertSee('Paged Activity 21')->assertDontSee('Searchable Assessment')->assertDontSee('Other Developer Private Activity');

        $emptyDeveloper = $this->makeUser('Empty My Activities Developer', [$developerRoleId]);
        $this->actAs($emptyDeveloper, $developerRoleId);
        $this->get(route('admin.developer.activities.index'))->assertOk()->assertSee('No assigned activities yet.');
        $this->assertDatabaseHas('developer_job_activities', ['id' => $assessment->id, 'assigned_developer_id' => $developerId]);
        $this->assertDatabaseHas('developer_job_activities', ['id' => $other->id, 'assigned_developer_id' => $otherDeveloperId]);
    }

    public function test_developer_can_read_full_application_history_while_currently_assigned_and_loses_access_after_handoff(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Read Only History LGE', [$jobsRoleId]);
        $developerA = $this->makeUser('History Developer A', [$developerRoleId]);
        $developerB = $this->makeUser('History Developer B', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        DB::table('job_applications')->where('id', $application->id)->update(['remarks' => 'CONFIDENTIAL LGE INTERNAL REMARK']);
        $service = app(DeveloperJobActivityService::class);
        $ownActivity = $service->create($application, [
            'type' => 'interview', 'title' => 'Developer A Current Round', 'assigned_developer_id' => $developerA,
            'scheduled_start' => now()->addHour(), 'scheduled_end' => now()->addHours(2),
        ], User::query()->findOrFail($lgeId));
        $otherActivity = $service->create($application, [
            'type' => 'assessment', 'title' => 'Developer B Previous Assessment', 'assigned_developer_id' => $developerB,
            'assessment_url' => 'https://example.test/task', 'deadline' => now()->addDay(),
        ], User::query()->findOrFail($lgeId));
        $service->complete($otherActivity, ['submission_notes' => 'B submitted the solution.', 'review' => 'Feedback authored by B.', 'outcome' => 'hold'], User::query()->findOrFail($developerB));

        $this->actAs($developerA, $developerRoleId);
        $this->get(route('admin.developer.applications.show', $application->id))->assertOk()
            ->assertSee('Developer A Current Round')->assertSee('Developer B Previous Assessment')
            ->assertSee('History Developer B')->assertSee('Feedback authored by B.')
            ->assertDontSee('CONFIDENTIAL LGE INTERNAL REMARK');
        $this->get(route('admin.developer.activities.show', $otherActivity->id))->assertNotFound();

        $this->actAs($lgeId, $jobsRoleId);
        $service->update($ownActivity, ['assigned_developer_id' => $developerB], User::query()->findOrFail($lgeId));
        $this->actAs($developerA, $developerRoleId);
        $this->get(route('admin.developer.applications.show', $application->id))->assertNotFound();
        $this->get(route('admin.developer.activities.show', $ownActivity->id))->assertNotFound();

        $this->assertDatabaseHas('developer_job_activities', [
            'id' => $otherActivity->id, 'status' => 'completed', 'submission_notes' => 'B submitted the solution.', 'review' => 'Feedback authored by B.',
        ]);
        $this->assertSame(1, $otherActivity->fresh()->events()->where('event_type', 'completed')->count());
    }

    public function test_activity_start_is_locked_audited_and_rejects_terminal_statuses(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Start Activity LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Start Activity Developer', [$developerRoleId]);
        $otherDeveloperId = $this->makeUser('Unauthorized Start Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $service = app(DeveloperJobActivityService::class);
        $scheduled = $service->create($application, [
            'type' => 'interview', 'title' => 'Startable Activity', 'assigned_developer_id' => $developerId,
            'scheduled_start' => now()->addHour(), 'scheduled_end' => now()->addHours(2),
        ], User::query()->findOrFail($lgeId));
        $cancelled = $service->create($application, [
            'type' => 'assessment', 'title' => 'Cancelled Start Activity', 'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://example.test/task', 'deadline' => now()->addDay(),
        ], User::query()->findOrFail($lgeId));
        $service->cancel($cancelled, User::query()->findOrFail($lgeId));

        $this->actAs($otherDeveloperId, $developerRoleId);
        $this->put(route('admin.developer.activities.start', $scheduled->id))->assertNotFound();
        $this->actAs($developerId, $developerRoleId);
        $this->put(route('admin.developer.activities.start', $scheduled->id))->assertRedirect();
        $this->put(route('admin.developer.activities.start', $scheduled->id))->assertRedirect();
        $this->assertSame('in_progress', $scheduled->fresh()->status);
        $this->assertSame(1, $scheduled->fresh()->events()->where('event_type', 'started')->count());
        $this->assertSame($developerId, (int) $scheduled->fresh()->events()->where('event_type', 'started')->value('actor_user_id'));
        $this->put(route('admin.developer.activities.start', $cancelled->id))->assertStatus(409);
        $service->complete($scheduled->fresh(), ['notes' => 'Done.', 'review' => 'Reviewed.', 'outcome' => 'recommend'], User::query()->findOrFail($developerId));
        $this->put(route('admin.developer.activities.start', $scheduled->id))->assertStatus(409);
        $this->assertSame(1, $scheduled->fresh()->events()->where('event_type', 'started')->count());
    }

    public function test_notification_inbox_and_read_actions_are_recipient_scoped(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Notification Inbox LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Notification Inbox Developer', [$developerRoleId]);
        $otherDeveloperId = $this->makeUser('Other Notification Inbox Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $activity = app(DeveloperJobActivityService::class)->create($application, [
            'type' => 'assessment', 'title' => 'Inbox Assessment', 'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://example.test/task', 'deadline' => now()->addDay(),
        ], User::query()->findOrFail($lgeId));
        $notificationId = (int) DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $activity->id)->where('recipient_user_id', $developerId)->value('id');

        $this->actAs($developerId, $developerRoleId);
        $this->get(route('admin.developer.notifications.index'))->assertOk()->assertSee('Inbox Assessment')->assertSee('Unread');
        $this->patch(route('admin.developer.notifications.read', $notificationId))->assertRedirect();
        $this->assertNotNull(DB::table('developer_job_activity_notifications')->where('id', $notificationId)->value('read_at'));

        $secondActivity = app(DeveloperJobActivityService::class)->create($application, [
            'type' => 'interview', 'title' => 'Second Inbox Activity', 'assigned_developer_id' => $developerId,
            'scheduled_start' => now()->addDays(2), 'scheduled_end' => now()->addDays(2)->addHour(),
        ], User::query()->findOrFail($lgeId));
        $this->patch(route('admin.developer.notifications.read_all'))->assertRedirect();
        $this->assertNotNull(DB::table('developer_job_activity_notifications')->where('developer_job_activity_id', $secondActivity->id)->where('recipient_user_id', $developerId)->value('read_at'));

        $this->actAs($otherDeveloperId, $developerRoleId);
        $this->patch(route('admin.developer.notifications.read', $notificationId))->assertRedirect();
        $this->assertSame($developerId, (int) DB::table('developer_job_activity_notifications')->where('id', $notificationId)->value('recipient_user_id'));
        $this->assertDatabaseHas('developer_job_activity_notifications', ['id' => $notificationId]);
    }

    public function test_notification_inbox_loads_ten_initially_then_five_per_scroll_batch(): void
    {
        $developerRoleId = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $jobsRoleId = $this->jobsRoleId();
        $lgeId = $this->makeUser('Infinite Inbox LGE', [$jobsRoleId]);
        $developerId = $this->makeUser('Infinite Inbox Developer', [$developerRoleId]);
        $application = $this->makeApplication($lgeId);
        $activity = app(DeveloperJobActivityService::class)->create($application, [
            'type' => 'assessment', 'title' => 'Infinite Inbox Activity', 'assigned_developer_id' => $developerId,
            'assessment_url' => 'https://example.test/infinite', 'deadline' => now()->addDay(),
        ], User::query()->findOrFail($lgeId));

        for ($index = 1; $index <= 16; $index++) {
            DB::table('developer_job_activity_notifications')->insert([
                'developer_job_activity_id' => $activity->id,
                'recipient_user_id' => $developerId,
                'event_key' => 'inbox-test-'.$index,
                'payload' => json_encode(['type' => 'inbox_test', 'title' => 'Inbox item '.$index]),
                'created_at' => now()->subMinutes($index),
                'updated_at' => now()->subMinutes($index),
            ]);
        }

        $this->actAs($developerId, $developerRoleId);
        $initial = $this->get(route('admin.developer.notifications.index'))->assertOk();
        $initial->assertSee('Inbox item 9')->assertDontSee('Inbox item 10');
        $firstCursor = $initial->viewData('next');
        $this->assertCount(10, $initial->viewData('page'));

        $second = $this->getJson(route('admin.developer.notifications.index', ['cursor' => $firstCursor]))
            ->assertOk()->assertJsonPath('has_more', true);
        $this->assertSame(5, substr_count($second->json('html'), 'class="flex min-w-0 flex-wrap items-center justify-between'));
        $this->assertStringContainsString('Inbox item 10', $second->json('html'));
        $this->assertStringContainsString('Inbox item 14', $second->json('html'));
        $secondCursor = $second->json('next_cursor');

        $third = $this->getJson(route('admin.developer.notifications.index', ['cursor' => $secondCursor]))
            ->assertOk()->assertJsonPath('has_more', false);
        $this->assertStringContainsString('Inbox item 15', $third->json('html'));
        $this->assertStringContainsString('Inbox item 16', $third->json('html'));
    }

    public function test_job_buckets_and_table_follow_latest_activity_without_leaking_other_users_records(): void
    {
        $jobsRole = $this->jobsRoleId();
        $developerRole = (int) DB::table('roles')->where('name', 'Developer')->value('id');
        $lgeId = $this->makeUser('Recency LGE', [$jobsRole]);
        $otherLgeId = $this->makeUser('Recency unrelated LGE', [$jobsRole]);
        $developerId = $this->makeUser('Recency Developer', [$developerRole]);
        $lge = User::query()->findOrFail($lgeId);
        $developer = User::query()->findOrFail($developerId);
        $service = app(JobApplicationService::class);
        $activityService = app(DeveloperJobActivityService::class);

        try {
            $this->travelTo(now()->subDays(8));
            $older = $this->makeApplication($lgeId);
            $this->travel(1)->days();
            $newer = $this->makeApplication($lgeId);
            $this->travel(1)->days();
            $hidden = $this->makeApplication($otherLgeId);
            $target = $this->makeApplication($lgeId);
            $service->update($target, ['bucket' => 'interview']);
            $this->actAs($lgeId, $jobsRole);

            $pipelineIds = function (string $bucket): array {
                $response = $this->getJson(route('admin.job_applications.index', ['view_type' => 'kanban', 'pipeline_data' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
                return collect($response->json('buckets.'.$bucket))->pluck('id')->map(fn ($id) => (int) $id)->all();
            };
            $this->assertSame([$newer->id, $older->id], $pipelineIds('new_application'));

            $this->travel(1)->days();
            $olderActivity = $activityService->create($older, [
                'type' => 'assessment', 'title' => 'Older application activity',
                'assigned_developer_id' => $developerId, 'assessment_url' => 'https://example.test/assessment',
                'deadline' => now()->addDays(3),
            ], $lge);
            $this->assertSame([$older->id, $newer->id], $pipelineIds('new_application'));
            $this->assertSame([$target->id], $pipelineIds('interview'));

            $table = $this->get(route('admin.job_applications.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
            $this->assertSame([$older->id, $target->id, $newer->id], collect($table->json('records'))->pluck('id')->map(fn ($id) => (int) $id)->all());
            $this->get(route('admin.job_applications.index', ['view_type' => 'kanban']))->assertOk()
                ->assertViewHas('kanbanApplications', fn ($buckets) => $buckets['new_application']->pluck('id')->all() === [$older->id, $newer->id]);

            $this->travel(1)->days();
            $service->update($newer, ['company_name' => 'Edited newer application']);
            $this->assertSame([$newer->id, $older->id], $pipelineIds('new_application'));

            $this->travel(1)->days();
            $activityService->markAllNotificationsRead($developer);
            $this->assertSame([$newer->id, $older->id], $pipelineIds('new_application'));

            $this->travel(1)->days();
            $activityService->start($olderActivity, $developer);
            $this->assertSame([$older->id, $newer->id], $pipelineIds('new_application'));

            $this->travel(1)->days();
            $service->transition($older, 'interview', [
                'activity_title' => 'Transition interview', 'assigned_developer_id' => $developerId,
                'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHour(),
            ], $lge);
            $this->assertSame([$older->id, $target->id], $pipelineIds('interview'));
            $this->assertSame([$newer->id], $pipelineIds('new_application'));
            $this->assertNotContains($hidden->id, $pipelineIds('new_application'));
        } finally {
            $this->travelBack();
        }
    }

    private function makeRole(string $name, array $permissions, string $type = 'custom'): int
    {
        return (int) DB::table('roles')->insertGetId(['name' => $name.' '.uniqid(), 'permission_type' => $type, 'permissions' => json_encode($permissions), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function jobsRoleId(): int
    {
        return (int) DB::table('roles')->where('name', 'LGE – Jobs')->value('id');
    }

    private function countActiveDeveloperDesktopLinks(string $html): int
    {
        // The mobile drawer has its own active link inside a Vue template.
        // Scope the assertion to the rendered desktop navigation only.
        $this->assertSame(1, preg_match('~<aside\b[^>]*\bdata-desktop-sidebar\b[^>]*>(.*?)</aside>~s', $html, $sidebar));
        preg_match_all(
            '~<a(?=[^>]*href="http://localhost/admin/developer(?:/[^"?]*)?")(?=[^>]*\sclass="[^"]*bg-brandColor)(?=[^>]*\saria-current="page")[^>]*>~s',
            $sidebar[1],
            $matches,
        );

        return count($matches[0]);
    }

    private function makeUser(string $name, array $roles): int
    {
        $roles = array_values(array_unique(array_map('intval', $roles)));
        $id = (int) DB::table('users')->insertGetId(['name' => $name.' '.uniqid(), 'email' => 'developer-flow-'.uniqid().'@example.test', 'password' => bcrypt('test'), 'status' => 1, 'role_id' => $roles[0], 'view_permission' => 'personal', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($roles as $roleId) {
            DB::table('user_roles')->insert(['user_id' => $id, 'role_id' => $roleId, 'is_tl' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function makeApplication(int $creatorId): JobApplication
    {
        return JobApplicationFixture::create(['company_name' => 'Developer Test Company', 'position' => 'Laravel Engineer', 'application_date' => now()->toDateString()], $creatorId);
    }

    private function actAs(int $userId, int $roleId): void
    {
        $this->actingAs(User::query()->findOrFail($userId), 'user')->withSession([ActiveRoleService::SESSION_KEY => $roleId]);
    }
}
