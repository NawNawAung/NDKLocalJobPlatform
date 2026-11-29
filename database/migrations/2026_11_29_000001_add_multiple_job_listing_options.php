<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->json('employment_types')->nullable();
            $table->json('experience_levels')->nullable();
            $table->json('work_modes')->nullable();
        });

        DB::table('job_listings')->select(['id', 'employment_type', 'experience_level', 'work_mode'])->orderBy('id')->each(function ($job) {
            DB::table('job_listings')->where('id', $job->id)->update([
                'employment_types' => filled($job->employment_type) ? json_encode([$job->employment_type], JSON_THROW_ON_ERROR) : null,
                'experience_levels' => filled($job->experience_level) ? json_encode([$job->experience_level], JSON_THROW_ON_ERROR) : null,
                'work_modes' => filled($job->work_mode) ? json_encode([$job->work_mode], JSON_THROW_ON_ERROR) : null,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn(['employment_types', 'experience_levels', 'work_modes']);
        });
    }
};
