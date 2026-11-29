<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('job_seekers', function (Blueprint $table) {
            $table->json('desired_job_titles')->nullable();
            $table->json('preferred_employment_types')->nullable();
            $table->json('preferred_work_modes')->nullable();
        });

        DB::table('job_seekers')->select(['id', 'desired_job_title', 'employment_type', 'work_mode'])->orderBy('id')->each(function ($seeker) {
            DB::table('job_seekers')->where('id', $seeker->id)->update([
                'desired_job_titles' => filled($seeker->desired_job_title) ? json_encode([$seeker->desired_job_title], JSON_THROW_ON_ERROR) : null,
                'preferred_employment_types' => filled($seeker->employment_type) ? json_encode([$seeker->employment_type], JSON_THROW_ON_ERROR) : null,
                'preferred_work_modes' => filled($seeker->work_mode) ? json_encode([$seeker->work_mode], JSON_THROW_ON_ERROR) : null,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('job_seekers', function (Blueprint $table) {
            $table->dropColumn(['desired_job_titles', 'preferred_employment_types', 'preferred_work_modes']);
        });
    }
};