<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_activity_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('recipient_user_id');
            $table->foreign('recipient_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('kind', 32);
            $table->unsignedBigInteger('reference_id');
            $table->dateTime('scheduled_at');
            $table->unsignedInteger('version')->default(0);
            $table->json('payload');
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
            $table->unique(['recipient_user_id', 'kind', 'reference_id', 'scheduled_at', 'version'], 'crm_notice_once');
            $table->index(['recipient_user_id', 'created_at', 'id'], 'crm_notice_history');
            $table->index(['recipient_user_id', 'read_at'], 'crm_notice_unread');
        });

        // Retain the existing evidence of acknowledged call/meeting reminders.
        // The old table did not store their original title or schedule snapshot.
        DB::table('activity_notification_reads')->whereNotNull('read_at')
            ->join('activities', 'activities.id', '=', 'activity_notification_reads.activity_id')
            ->select('activity_notification_reads.*', 'activities.type', 'activities.schedule_from')
            ->chunkById(200, function ($rows) {
                $notices = [];
                foreach ($rows as $row) {
                    $schedule = $row->schedule_from ? \Carbon\Carbon::parse($row->schedule_from) : null;
                    $read = \Carbon\Carbon::parse($row->read_at);
                    $matchesSchedule = $schedule && abs($read->diffInSeconds($schedule, false)) <= 900;
                    $notices[] = [
                        'recipient_user_id' => $row->user_id,
                        'kind' => $matchesSchedule ? 'activity-'.$row->reminder_type : 'legacy-activity',
                        'reference_id' => $row->activity_id,
                        'scheduled_at' => $matchesSchedule ? $schedule : $read,
                        'version' => $matchesSchedule ? 0 : $row->id,
                        'payload' => json_encode(['type' => $row->type, 'title' => 'Previously acknowledged activity reminder']),
                        'read_at' => $row->read_at,
                        'created_at' => $row->created_at ?? $row->read_at,
                        'updated_at' => $row->updated_at ?? $row->read_at,
                    ];
                }
                DB::table('crm_activity_notifications')->insertOrIgnore($notices);
            }, 'activity_notification_reads.id', 'id');
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_activity_notifications');
    }
};
