<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobSeeker;
use App\Models\JobSeekerEducation;
use App\Models\JobSeekerExperience;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployerTalentProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $employerUser;

    private Employer $employer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employerUser = User::create([
            'name' => 'Talent Profile Owner',
            'email' => 'talent-profile-owner@example.test',
            'password' => 'password123',
            'role' => 'employer',
            'status' => true,
        ]);
        $this->employer = Employer::create([
            'user_id' => $this->employerUser->id,
            'company_name' => 'Talent Profile Company',
        ]);
    }

    public function test_searchable_profile_views_are_recorded_once_per_company_per_day_and_notified(): void
    {
        $candidateUser = User::create([
            'name' => 'Discoverable Profile',
            'email' => 'discoverable-profile@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
        $candidate = JobSeeker::create([
            'user_id' => $candidateUser->id,
            'status' => true,
            'profile_searchable' => true,
            'professional_title' => 'Software Developer',
            'years_experience' => 3,
            'skills' => ['PHP', 'Vue'],
            'languages' => ['English'],
            'bio' => 'A sample candidate profile.',
        ]);
        JobSeekerExperience::create([
            'job_seeker_id' => $candidate->id,
            'job_title' => 'Developer',
            'employer_name' => 'Previous Company',
            'started_on' => '2022-01-01',
            'is_current' => true,
        ]);
        JobSeekerEducation::create([
            'job_seeker_id' => $candidate->id,
            'institution' => 'Sample University',
            'qualification' => 'BSc',
            'field_of_study' => 'Computer Science',
        ]);

        $profileUrl = "/api/employer/talent/{$candidate->id}/profile";
        $this->actingAs($this->employerUser)
            ->getJson($profileUrl)
            ->assertOk()
            ->assertJsonPath('candidate.name', 'Discoverable Profile')
            ->assertJsonPath('candidate.title', 'Software Developer')
            ->assertJsonPath('candidate.experiences.0.employer_name', 'Previous Company')
            ->assertJsonPath('candidate.educations.0.institution', 'Sample University');

        $this->getJson($profileUrl)->assertOk();
        $this->assertDatabaseCount('job_seeker_profile_views', 1);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $candidateUser->id,
            'title' => 'Your profile was viewed',
            'message' => 'Talent Profile Company viewed your profile.',
            'category' => 'profile_view',
            'action_url' => '/profile#profile-views',
        ]);
        $this->assertDatabaseCount('notifications', 1);

        $this->actingAs($candidateUser)
            ->getJson('/api/job-seeker/profile-views')
            ->assertOk()
            ->assertJsonPath('views.0.company_name', 'Talent Profile Company')
            ->assertJsonPath('views.0.view_count', 1)
            ->assertJsonMissingPath('views.0.viewed_at');

        $this->travel(1)->day();
        $this->actingAs($this->employerUser)->getJson($profileUrl)->assertOk();
        $this->assertDatabaseCount('job_seeker_profile_views', 2);
        $this->assertDatabaseCount('notifications', 2);
        $this->actingAs($candidateUser)
            ->getJson('/api/job-seeker/profile-views')
            ->assertJsonPath('views.0.view_count', 2);
        $this->travelBack();
    }

    public function test_unsearchable_profile_is_visible_only_to_employer_with_candidate_application(): void
    {
        $candidateUser = User::create([
            'name' => 'Applicant Profile',
            'email' => 'applicant-profile@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
        $candidate = JobSeeker::create([
            'user_id' => $candidateUser->id,
            'status' => true,
            'profile_searchable' => false,
        ]);
        $job = Job::create([
            'employer_id' => $this->employer->id,
            'title' => 'Developer',
            'description' => 'A published position.',
            'location' => 'Yangon',
            'category' => 'Technology',
            'employment_type' => 'full_time',
            'status' => 'published',
            'posted_at' => now(),
        ]);
        Application::create([
            'job_id' => $job->id,
            'job_seeker_id' => $candidate->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $profileUrl = "/api/employer/talent/{$candidate->id}/profile";
        $this->actingAs($candidateUser)->getJson($profileUrl)->assertForbidden();
        $this->actingAs($this->employerUser)->getJson($profileUrl)->assertOk();

        $otherEmployerUser = User::create([
            'name' => 'Other Employer',
            'email' => 'other-employer@example.test',
            'password' => 'password123',
            'role' => 'employer',
            'status' => true,
        ]);
        Employer::create(['user_id' => $otherEmployerUser->id, 'company_name' => 'Other Company']);
        $this->actingAs($otherEmployerUser)->getJson($profileUrl)->assertNotFound();

        $this->assertDatabaseCount('job_seeker_profile_views', 1);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_employer_profile_page_receives_candidate_id_and_rejects_non_employers(): void
    {
        $candidateUser = User::create([
            'name' => 'Page Candidate',
            'email' => 'page-candidate@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
        $candidate = JobSeeker::create([
            'user_id' => $candidateUser->id,
            'status' => true,
            'profile_searchable' => true,
        ]);

        $this->actingAs($this->employerUser)
            ->get("/employer/talent/{$candidate->id}")
            ->assertOk()
            ->assertViewHas('authBootstrap.page', 'talent-profile')
            ->assertViewHas('authBootstrap.jobSeekerId', $candidate->id);

        $this->actingAs($candidateUser)->get("/employer/talent/{$candidate->id}")->assertForbidden();
    }
}
