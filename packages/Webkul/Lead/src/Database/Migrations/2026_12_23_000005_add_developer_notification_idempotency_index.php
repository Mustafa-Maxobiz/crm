<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('developer_job_activity_notifications')) {
            return;
        }

        $columns = ['developer_job_activity_id', 'recipient_user_id', 'event_key'];
        $exists = collect(Schema::getIndexes('developer_job_activity_notifications'))
            ->contains(fn ($index) => ($index['unique'] ?? false) && ($index['columns'] ?? []) === $columns);

        if (! $exists) {
            Schema::table('developer_job_activity_notifications', function (Blueprint $table) use ($columns) {
                $table->unique($columns, 'dev_activity_notification_once');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('developer_job_activity_notifications') && Schema::hasIndex('developer_job_activity_notifications', 'dev_activity_notification_once')) {
            Schema::table('developer_job_activity_notifications', function (Blueprint $table) {
                $table->dropUnique('dev_activity_notification_once');
            });
        }
    }
};
