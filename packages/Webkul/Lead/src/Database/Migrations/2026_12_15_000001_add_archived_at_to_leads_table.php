<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('deleted_at')->index();
            $table->unsignedInteger('archive_attempt_baseline')->default(0)->after('archived_at');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['archived_at', 'archive_attempt_baseline']);
        });
    }
};
