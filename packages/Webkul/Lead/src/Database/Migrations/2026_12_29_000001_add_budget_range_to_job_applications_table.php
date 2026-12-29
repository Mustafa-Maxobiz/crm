<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->decimal('budget_min', 14, 2)->nullable()->after('application_date');
            $table->decimal('budget_max', 14, 2)->nullable()->after('budget_min');
            $table->string('budget_currency', 3)->nullable()->after('budget_max');
        });
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropColumn(['budget_min', 'budget_max', 'budget_currency']);
        });
    }
};
