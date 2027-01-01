<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_show')->default(false);
            $table->timestamps();
        });

        Schema::table('job_applications', function (Blueprint $table) {
            $table->foreignId('job_source_id')
                ->nullable()
                ->after('application_url')
                ->constrained('job_sources')
                ->nullOnDelete();
        });

        $defaults = [
            'LinkedIn',
            'Indeed',
            'Glassdoor',
            'Wellfound',
            'Company Website',
            'Referral',
        ];

        $now = now();

        foreach ($defaults as $index => $name) {
            DB::table('job_sources')->insert([
                'name'       => $name,
                'sort_order' => $index + 1,
                'is_show'    => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropForeign(['job_source_id']);
            $table->dropColumn('job_source_id');
        });

        Schema::dropIfExists('job_sources');
    }
};
