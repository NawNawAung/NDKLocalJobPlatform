<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobSeeker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedJobsTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $name, string $role): User
    {
        return User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
            'password' => 'password123',
            'role' => $role,
            'status' => true,
        ]);
    }

    private function listing(Employer $employer, string $title, string $status = 'published'): Job
    {
        return Job::create([
            'employer_id' => $employer->id,
            'title' => $title,
            'description' => 'A job description.',
            'location' => 'Yangon',
            'category' => 'Technology',
            'employment_type' => 'full_time',
            'status' => $status,
        ]);
    }

    public function test_job_seeker_can_view_only_their_saved_jobs_and_remove_unavailable_listings(): void
    {
        $employerUser = $this->account('Company Contact', 'employer');
        $employer = Employer::create(['user_id' => $employerUser->id, 'company_name' => 'Example Co']);
        $seekerUser = $this->account('Job Seeker', 'job_seeker');
        $seeker = JobSeeker::create(['user_id' => $seekerUser->id, 'status' => true]);
        $otherSeekerUser = $this->account('Other Seeker', 'job_seeker');
        $otherSeeker = JobSeeker::create(['user_id' => $otherSeekerUser->id, 'status' => true]);
        $publishedJob = $this->listing($employer, 'Available Developer');
        $closedJob = $this->listing($employer, 'Closed Designer', 'closed');
        $deletedJob = $this->listing($employer, 'Removed Analyst');

        $seeker->saveJob($publishedJob);
        $seeker->saveJob($closedJob);
        $seeker->saveJob($deletedJob);
        Application::create([
            'job_id' => $publishedJob->id,
            'job_seeker_id' => $seeker->id,
            'status' => 'shortlisted',
            'submitted_at' => now(),
        ]);
        $otherJob = $this->listing($employer, 'Private Listing');
        $otherSeeker->saveJob($otherJob);
        $deletedJob->delete();

        $response = $this->actingAs($seekerUser)->getJson('/api/job-seeker/saved-jobs')->assertOk();
        $savedJobs = collect($response->json('saved_jobs'))->keyBy('job_id');

        $this->assertCount(3, $savedJobs);
        $this->assertTrue($savedJobs[$publishedJob->id]['available']);
        $this->assertSame('Available Developer', $savedJobs[$publishedJob->id]['job']['title']);
        $this->assertSame('published', $savedJobs[$publishedJob->id]['job']['status']);
        $this->assertSame('shortlisted', $savedJobs[$publishedJob->id]['job']['application_status']);
        $this->assertFalse($savedJobs[$closedJob->id]['available']);
        $this->assertNull($savedJobs[$deletedJob->id]['job']);
        $this->assertArrayNotHasKey($otherJob->id, $savedJobs->all());

        $this->actingAs($seekerUser)->deleteJson("/api/jobs/{$closedJob->id}/save")->assertOk();
        $this->assertDatabaseMissing('saved_jobs', ['job_seeker_id' => $seeker->id, 'job_id' => $closedJob->id]);
        $this->actingAs($seekerUser)->getJson('/api/job-seeker/saved-jobs')->assertOk()->assertJsonCount(2, 'saved_jobs');
    }

    public function test_saved_job_list_requires_authentication_and_job_seeker_role(): void
    {
        $this->getJson('/api/job-seeker/saved-jobs')->assertUnauthorized();

        $employerUser = $this->account('Company Contact', 'employer');
        $this->actingAs($employerUser)->getJson('/api/job-seeker/saved-jobs')->assertForbidden();
    }

    public function test_saved_jobs_page_is_available_only_to_job_seekers(): void
    {
        $seekerUser = $this->account('Job Seeker', 'job_seeker');
        JobSeeker::create(['user_id' => $seekerUser->id, 'status' => true]);
        $this->actingAs($seekerUser)->get('/profile/saved-jobs')->assertOk()->assertSee('saved-jobs');

        $employerUser = $this->account('Company Contact', 'employer');
        $this->actingAs($employerUser)->get('/profile/saved-jobs')->assertForbidden();
    }
}
