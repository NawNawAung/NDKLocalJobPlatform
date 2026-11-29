<?php

namespace Tests\Feature;

use App\Models\JobSeeker;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobSeekerProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_seeker_can_save_profile_fields_and_collections_through_json(): void
    {
        $user = User::create([
            'name' => 'Original Name',
            'email' => 'original@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
        $seeker = JobSeeker::create(['user_id' => $user->id, 'status' => true]);

        $this->actingAs($user)->postJson('/profile', [
            '_method' => 'PATCH',
            'name' => 'Updated Name',
            'email' => 'updated@example.test',
            'phone' => '09123456789',
            'skills_text' => 'Laravel, Vue.js',
            'languages_text' => 'Burmese, English',
            'job_alerts_enabled' => '1',
            'profile_searchable' => '0',
            'experiences' => [
                [
                    'job_title' => 'Developer',
                    'employer_name' => 'Example Company',
                    'is_current' => '1',
                ]
            ],
            'educations' => [
                [
                    'institution' => 'Example University',
                    'qualification' => 'BSc Computer Science',
                ]
            ],
        ])->assertOk()
            ->assertJsonPath('message', 'Your profile has been saved.')
            ->assertJsonPath('profile.user.name', 'Updated Name')
            ->assertJsonPath('profile.phone', '09123456789')
            ->assertJsonPath('profile.skills.0', 'Laravel')
            ->assertJsonPath('profile.experiences.0.job_title', 'Developer')
            ->assertJsonPath('profile.educations.0.institution', 'Example University');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Updated Name', 'email' => 'updated@example.test']);
        $this->assertDatabaseHas('job_seekers', ['id' => $seeker->id, 'phone' => '09123456789', 'job_alerts_enabled' => true]);
        $this->assertDatabaseHas('job_seeker_experiences', ['job_seeker_id' => $seeker->id, 'job_title' => 'Developer']);
        $this->assertDatabaseHas('job_seeker_educations', ['job_seeker_id' => $seeker->id, 'institution' => 'Example University']);
    }

    public function test_profile_update_returns_field_validation_errors_as_json(): void
    {
        $user = User::create([
            'name' => 'Job Seeker',
            'email' => 'seeker@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
        JobSeeker::create(['user_id' => $user->id, 'status' => true]);

        $this->actingAs($user)->postJson('/profile', [
            '_method' => 'PATCH',
            'name' => '',
            'email' => 'invalid-email',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email']);
    }

    public function test_job_seeker_can_save_multiple_job_preferences(): void
    {
        $user = User::create([
            'name' => 'Preference Candidate',
            'email' => 'preferences@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
        $seeker = JobSeeker::create(['user_id' => $user->id, 'status' => true]);

        $this->actingAs($user)->postJson('/profile', [
            '_method' => 'PATCH',
            'name' => $user->name,
            'email' => $user->email,
            'desired_job_titles' => ['Software Engineer', 'QA Engineer'],
            'preferred_employment_types' => ['full_time', 'contract'],
            'preferred_work_modes' => ['remote', 'hybrid'],
        ])->assertOk()
            ->assertJsonPath('profile.desired_job_titles', ['Software Engineer', 'QA Engineer'])
            ->assertJsonPath('profile.preferred_employment_types', ['full_time', 'contract'])
            ->assertJsonPath('profile.preferred_work_modes', ['remote', 'hybrid']);

        $this->assertSame(['Software Engineer', 'QA Engineer'], $seeker->fresh()->desired_job_titles);
        $this->assertSame(['full_time', 'contract'], $seeker->fresh()->preferred_employment_types);
        $this->assertSame(['remote', 'hybrid'], $seeker->fresh()->preferred_work_modes);
        $this->assertDatabaseHas('job_seekers', [
            'id' => $seeker->id,
            'desired_job_title' => 'Software Engineer',
            'employment_type' => 'full_time',
            'work_mode' => 'remote',
        ]);
    }

    public function test_validation_errors_follow_the_selected_myanmar_language(): void
    {
        $user = User::create([
            'name' => 'Job Seeker',
            'email' => 'seeker-myanmar@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
        JobSeeker::create(['user_id' => $user->id, 'status' => true]);

        $response = $this->withCredentials()
            ->withUnencryptedCookie('ndk_language', 'my')
            ->actingAs($user)
            ->postJson('/profile', [
                '_method' => 'PATCH',
                'name' => '',
                'email' => 'seeker-myanmar@example.test',
            ]);

        $response->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'အမည် ကို ဖြည့်သွင်းရန် လိုအပ်ပါသည်။');
    }

    public function test_job_seeker_can_save_separate_shared_hard_and_soft_skills(): void
    {
        $user = User::create([
            'name' => 'Skills Candidate',
            'email' => 'skills@example.test',
            'password' => 'password123',
            'role' => 'job_seeker',
            'status' => true,
        ]);
        $seeker = JobSeeker::create(['user_id' => $user->id, 'status' => true]);
        $hard = Skill::create(['name' => 'Feature Testing Framework', 'type' => 'hard', 'created_by_job_seeker_id' => $seeker->id, 'is_active' => true]);
        $soft = Skill::create(['name' => 'Active Listening', 'type' => 'soft', 'created_by_job_seeker_id' => $seeker->id, 'is_active' => true]);

        $this->actingAs($user)->postJson('/profile', [
            '_method' => 'PATCH',
            'name' => $user->name,
            'email' => $user->email,
            'skills_catalog_submitted' => '1',
            'hard_skill_ids' => [$hard->id],
            'soft_skill_ids' => [$soft->id],
        ])->assertOk()
            ->assertJsonPath('profile.hard_skills.0.name', 'Feature Testing Framework')
            ->assertJsonPath('profile.soft_skills.0.name', 'Active Listening')
            ->assertJsonPath('profile.skills.0', 'Active Listening')
            ->assertJsonPath('profile.skills.1', 'Feature Testing Framework');

        $this->assertDatabaseHas('job_seeker_skill', ['job_seeker_id' => $seeker->id, 'skill_id' => $hard->id]);
        $this->assertDatabaseHas('job_seeker_skill', ['job_seeker_id' => $seeker->id, 'skill_id' => $soft->id]);
    }
}
