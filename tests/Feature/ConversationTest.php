<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobSeeker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_applications_to_the_same_employer_share_one_conversation_with_all_job_context(): void
    {
        $employerUser = User::create([
            'name' => 'Employer',
            'email' => 'employer@example.test',
            'password' => 'password123',
            'role' => 'employer',
            'status' => true,
        ]);
        $employer = Employer::create(['user_id' => $employerUser->id, 'company_name' => 'Example Company']);

        $candidateUser = User::create([
            'name' => 'Candidate',
            'email' => 'candidate@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
        $candidate = JobSeeker::create(['user_id' => $candidateUser->id, 'status' => true]);

        $firstJob = $this->job($employer, 'Product Designer');
        $secondJob = $this->job($employer, 'UX Researcher');
        $firstApplication = $candidate->applyForJob($firstJob);
        $secondApplication = $candidate->applyForJob($secondJob);

        $conversation = Conversation::firstOrFail();
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_applications', 2);

        $this->actingAs($candidateUser)
            ->getJson('/api/conversations')
            ->assertOk()
            ->assertJsonCount(1, 'conversations')
            ->assertJsonPath('conversations.0.applications.0.job_title', 'Product Designer')
            ->assertJsonPath('conversations.0.applications.1.job_title', 'UX Researcher');

        $this->actingAs($employerUser)
            ->postJson("/api/applications/{$secondApplication->id}/conversation")
            ->assertCreated()
            ->assertJsonPath('conversation.id', $conversation->id)
            ->assertJsonPath('conversation.applications.0.job_title', 'Product Designer')
            ->assertJsonPath('conversation.applications.1.job_title', 'UX Researcher');

        $this->actingAs($candidateUser)
            ->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'Hello about both roles.'])
            ->assertCreated();

        $this->actingAs($employerUser)
            ->getJson("/api/conversations/{$conversation->id}/messages")
            ->assertOk()
            ->assertJsonPath('messages.0.body', 'Hello about both roles.');

        $this->assertSame([$firstApplication->id, $secondApplication->id], $conversation->applications()->pluck('applications.id')->all());

        $otherEmployerUser = User::create([
            'name' => 'Another Employer',
            'email' => 'another-employer@example.test',
            'password' => 'password123',
            'role' => 'employer',
            'status' => true,
        ]);
        $otherEmployer = Employer::create(['user_id' => $otherEmployerUser->id, 'company_name' => 'Another Company']);
        $candidate->applyForJob($this->job($otherEmployer, 'Backend Developer'));

        $this->assertDatabaseCount('conversations', 2);
        $this->assertDatabaseCount('conversation_applications', 3);
    }

    private function job(Employer $employer, string $title): Job
    {
        return Job::create([
            'employer_id' => $employer->id,
            'title' => $title,
            'description' => 'A role at Example Company.',
            'location' => 'Yangon',
            'category' => 'Technology',
            'status' => 'published',
        ]);
    }
}
