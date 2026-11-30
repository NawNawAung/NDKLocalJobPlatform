<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_seeker_profile_views')) {
            Schema::create('job_seeker_profile_views', function (Blueprint $table) {
                $table->id();
                $table->foreignId('job_seeker_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
                $table->date('viewed_on');
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('job_seeker_profile_views', ['job_seeker_id', 'employer_id', 'viewed_on'], 'unique')) {
            Schema::table('job_seeker_profile_views', function (Blueprint $table) {
                $table->unique(['job_seeker_id', 'employer_id', 'viewed_on'], 'profile_views_daily_unique');
            });
        }

        if (! Schema::hasIndex('job_seeker_profile_views', ['job_seeker_id', 'created_at'])) {
            Schema::table('job_seeker_profile_views', function (Blueprint $table) {
                $table->index(['job_seeker_id', 'created_at'], 'profile_views_seeker_created_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_seeker_profile_views');
    }
};
