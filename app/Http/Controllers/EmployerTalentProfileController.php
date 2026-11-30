<?php

namespace App\Http\Controllers;

use App\Models\Employer;
use App\Models\JobSeeker;
use App\Models\JobSeekerProfileView;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EmployerTalentProfileController extends Controller
{
    public function show(Request $request, int $jobSeekerId): JsonResponse
    {
        $employer = $this->employer($request);
        $candidate = JobSeeker::query()
            ->where('status', true)
            ->whereHas('user', fn ($query) => $query->where('status', true))
            ->with(['user:id,name,email', 'region:id,name', 'township:id,name', 'experiences', 'educations', 'hardSkills:id,name', 'softSkills:id,name'])
            ->findOrFail($jobSeekerId);
        $isApplicant = $candidate->applications()
            ->whereHas('job', fn ($query) => $query->where('employer_id', $employer->id))
            ->exists();

        abort_unless($candidate->profile_searchable || $isApplicant, 404);

        $view = JobSeekerProfileView::query()->firstOrCreate([
            'job_seeker_id' => $candidate->id,
            'employer_id' => $employer->id,
            'viewed_on' => today()->toDateString(),
        ]);

        if ($view->wasRecentlyCreated) {
            Notification::sendNotification(
                $candidate->user,
                'Your profile was viewed',
                "{$employer->company_name} viewed your profile.",
                null,
                'profile_view',
                '/profile#profile-views',
            );
        }

        return response()->json([
            'candidate' => $this->candidateData($candidate, "/api/employer/talent/{$candidate->id}/resume"),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'job_seeker' && $request->user()->jobSeeker, 403);

        $candidate = $request->user()->jobSeeker()
            ->with(['user:id,name,email', 'region:id,name', 'township:id,name', 'experiences', 'educations', 'hardSkills:id,name', 'softSkills:id,name'])
            ->firstOrFail();

        return response()->json([
            'candidate' => $this->candidateData($candidate, '/profile/resume'),
        ]);
    }

    public function views(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'job_seeker' && $request->user()->jobSeeker, 403);

        $views = $request->user()->jobSeeker->profileViews()
            ->with('employer:id,company_name')
            ->latest()
            ->get()
            ->groupBy('employer_id')
            ->map(fn ($companyViews) => [
                'company_name' => $companyViews->first()->employer?->company_name ?? 'Employer',
                'view_count' => $companyViews->count(),
            ])
            ->values();

        return response()->json(['views' => $views]);
    }

    private function employer(Request $request): Employer
    {
        abort_unless($request->user()->status && $request->user()->role === 'employer' && $request->user()->employer, 403);

        return $request->user()->employer;
    }

    private function candidateData(JobSeeker $candidate, string $cvUrl): array
    {
        $hardSkills = $candidate->hardSkills->pluck('name')->values();
        $softSkills = $candidate->softSkills->pluck('name')->values();
        $classifiedSkillNames = $hardSkills->merge($softSkills)
            ->map(fn (string $name) => mb_strtolower(trim($name)))
            ->all();
        $otherSkills = collect($candidate->skills ?? [])
            ->filter(fn ($name) => is_string($name) && trim($name) !== '' && ! in_array(mb_strtolower(trim($name)), $classifiedSkillNames, true))
            ->values();

        return [
            'id' => $candidate->id,
            'name' => $candidate->user?->name,
            'email' => $candidate->user?->email,
            'title' => $candidate->professional_title ?: collect($candidate->desired_job_titles ?: [$candidate->desired_job_title])->filter()->join(', '),
            'experience' => $candidate->years_experience,
            'hard_skills' => $hardSkills,
            'soft_skills' => $softSkills,
            'other_skills' => $otherSkills,
            'languages' => $candidate->languages ?? [],
            'bio' => $candidate->bio,
            'location' => collect([$candidate->township?->name, $candidate->region?->name])->filter()->join(', '),
            'profile_photo_url' => $candidate->profile_photo_path ? Storage::disk('public')->url($candidate->profile_photo_path) : null,
            'cv_url' => filled($candidate->cv_path) ? $cvUrl : null,
            'desired_job_titles' => $candidate->desired_job_titles ?: array_values(array_filter([$candidate->desired_job_title])),
            'employment_types' => $candidate->preferred_employment_types ?: array_values(array_filter([$candidate->employment_type])),
            'work_modes' => $candidate->preferred_work_modes ?: array_values(array_filter([$candidate->work_mode])),
            'availability' => $candidate->availability,
            'portfolio_url' => $candidate->portfolio_url,
            'social_links' => $candidate->social_links ?? [],
            'experiences' => $candidate->experiences->map(fn ($experience) => [
                'job_title' => $experience->job_title,
                'employer_name' => $experience->employer_name,
                'location' => $experience->location,
                'started_on' => $experience->started_on?->toDateString(),
                'ended_on' => $experience->ended_on?->toDateString(),
                'is_current' => $experience->is_current,
                'description' => $experience->description,
            ])->values(),
            'educations' => $candidate->educations->map(fn ($education) => [
                'institution' => $education->institution,
                'qualification' => $education->qualification,
                'field_of_study' => $education->field_of_study,
                'started_year' => $education->started_year,
                'graduated_year' => $education->graduated_year,
                'description' => $education->description,
            ])->values(),
        ];
    }
}
