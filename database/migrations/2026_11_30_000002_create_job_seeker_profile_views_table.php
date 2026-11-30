<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_seeker_profile_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_seeker_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employer_id')->constrained()->cascadeOnDelete();
            $table->date('viewed_on');
            $table->timestamps();
            $table->unique(['job_seeker_id', 'employer_id', 'viewed_on']);
            $table->index(['job_seeker_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_seeker_profile_views');
    }
};
