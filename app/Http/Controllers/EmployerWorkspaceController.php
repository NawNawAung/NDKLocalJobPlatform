<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Interview;
use App\Models\Job;
use App\Models\JobCategory;
use App\Models\JobSeeker;
use App\Models\Notification;
use App\Models\Township;
use App\Services\EmployerEntitlementService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class EmployerWorkspaceController extends Controller
{
    public function __construct(private readonly EmployerEntitlementService $entitlements) {}

    private function employer(Request $request)
    {
        abort_unless($request->user()->status && $request->user()->role === 'employer' && $request->user()->employer, 403);

        return $request->user()->employer;
    }

    public function dashboard(Request $request): JsonResponse
    {
        $employer = $this->employer($request);
        $employer->loadMissing(['region:id,name', 'township:id,name']);
        $jobs = $employer->jobs()->withCount('applications')->with(['township:id,region_id,name', 'township.region:id,name'])->latest()->get();
        $applications = Application::query()->whereHas('job', fn ($query) => $query->where('employer_id', $employer->id));
        $interviews = Interview::query()->where('employer_id', $employer->id)->where('status', 'scheduled')
            ->where('interview_at', '>=', now())->with(['application.job:id,title', 'application.jobSeeker.user:id,name'])
            ->orderBy('interview_at')->limit(6)->get();
        $recentApplicants = Application::query()->whereHas('job', fn ($query) => $query->where('employer_id', $employer->id))
            ->with(['job:id,title', 'jobSeeker.user:id,name,email', 'jobSeeker:id,user_id,professional_title,years_experience,skills,cv_path'])
            ->latest('submitted_at')->limit(6)->get();

        return response()->json([
            'billing' => [
                'plan_name' => $this->entitlements->currentPlan($employer)?->name ?? 'Free',
                'active_job_limit' => (int) $this->entitlements->value($employer, 'max_active_jobs', 1),
                'application_cv_limit' => (int) $this->entitlements->value($employer, 'candidate_cv_downloads', 0),
                'application_cv_used' => $this->entitlements->usage($employer, 'candidate_cv_downloads', 'application'),
            ],
            'profile' => [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'company_name' => $employer->company_name,
                'company_description' => $employer->company_description,
                'location' => $employer->location,
                'website_url' => $employer->website_url,
                'social_links' => $employer->social_links ?? [],
                'region' => $employer->region?->name,
                'township' => $employer->township?->name,
                'is_verified' => $employer->is_verified,
                'verification_status' => $employer->verification_status ?? ($employer->is_verified ? 'verified' : 'unverified'),
            ],
            'stats' => [
                'active_jobs' => Job::published()->where('employer_id', $employer->id)->count(),
                'total_applications' => (clone $applications)->whereNotIn('status', ['withdrawn'])->count(),
                'in_review' => (clone $applications)->whereIn('status', ['submitted', 'reviewing', 'shortlisted'])->count(),
                'interviews_upcoming' => Interview::where('employer_id', $employer->id)->where('status', 'scheduled')->where('interview_at', '>=', now())->count(),
            ],
            'jobs' => $jobs->map(fn (Job $job) => [
                'id' => $job->id, 'title' => $job->title, 'location' => $job->location,
                'region_id' => $job->township?->region_id, 'township_id' => $job->township_id,
                'township' => $job->township?->name, 'status' => $job->status,
                'posted_at' => $job->posted_at?->toIso8601String(), 'applications_count' => $job->applications_count,
                'employment_type' => $job->employment_type, 'category' => $job->category, 'category_id' => $job->category_id,
                'experience_level' => $job->experience_level, 'work_mode' => $job->work_mode,
                'employment_types' => $job->employment_types ?? ($job->employment_type ? [$job->employment_type] : []),
                'experience_levels' => $job->experience_levels ?? ($job->experience_level ? [$job->experience_level] : []),
                'work_modes' => $job->work_modes ?? ($job->work_mode ? [$job->work_mode] : []),
                'salary_min' => $job->salary_min, 'salary_max' => $job->salary_max,
                'application_deadline' => $job->application_deadline?->format('Y-m-d'),
                'is_expired' => $job->application_deadline?->isBefore(today()) ?? false,
                'description' => $job->description, 'requirements' => $job->requirements,
            ]),
            'recent_applicants' => $recentApplicants->map(fn (Application $application) => [
                'id' => $application->id, 'status' => $application->status,
                'submitted_at' => $application->submitted_at?->toIso8601String(), 'job_id' => $application->job_id,
                'job_title' => $application->job?->title, 'name' => $application->jobSeeker?->user?->name,
                'professional_title' => $application->jobSeeker?->professional_title,
                'years_experience' => $application->jobSeeker?->years_experience,
            ]),
            'upcoming_interviews' => $interviews->map(fn (Interview $interview) => [
                'id' => $interview->id, 'interview_at' => $interview->interview_at?->toIso8601String(),
                'type' => $interview->interview_type, 'job_title' => $interview->application?->job?->title,
                'candidate_name' => $interview->application?->jobSeeker?->user?->name,
            ]),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $employer = $this->employer($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($request->user()->id)],
            'company_name' => ['required', 'string', 'max:255'],
            'company_description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:255'],
            'website_url' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links' => ['nullable', 'array:linkedin,github,facebook,instagram,x'],
            'social_links.linkedin' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links.github' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links.facebook' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links.instagram' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links.x' => ['nullable', 'url:http,https', 'max:2048'],
        ]);
        $request->user()->update(['name' => $data['name'], 'email' => $data['email']]);
        $data['social_links'] = collect($data['social_links'] ?? [])->filter()->all() ?: null;
        $employer->update(collect($data)->only(['company_name', 'company_description', 'location', 'website_url', 'social_links'])->all());

        return response()->json(['message' => 'Company profile updated.']);
    }

    public function requestVerification(Request $request): JsonResponse
    {
        $employer = $this->employer($request);
        if ($employer->is_verified) {
            return response()->json(['message' => 'This employer is already verified.']);
        }
        $employer->update(['verification_status' => 'pending', 'verification_requested_at' => now(), 'verification_notes' => null]);

        return response()->json(['message' => 'Verification request submitted for review.']);
    }

    public function candidates(Request $request): JsonResponse
    {
        $employer = $this->employer($request);
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'job_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(Application::STATUSES)],
        ]);
        $applications = Application::query()->whereHas('job', fn ($query) => $query->where('employer_id', $employer->id))
            ->with(['job:id,title', 'jobSeeker.user:id,name,email', 'jobSeeker:id,user_id,professional_title,years_experience,skills,languages,cv_path,region_id,township_id,portfolio_url,social_links', 'jobSeeker.region:id,name', 'jobSeeker.township:id,name'])
            ->when($data['job_id'] ?? null, fn ($query, $id) => $query->where('job_id', $id))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['search'] ?? null, function ($query, $search) {
                $query->where(function ($matches) use ($search) {
                    $matches->whereHas('jobSeeker.user', fn ($user) => $user->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('jobSeeker', fn ($seeker) => $seeker->where('professional_title', 'like', "%{$search}%"));
                });
            })->latest('submitted_at')->paginate(30);

        return response()->json([
            'jobs' => $employer->jobs()->orderBy('title')->get(['id', 'title']),
            'applications' => $applications->through(fn (Application $application) => [
                'id' => $application->id, 'job_id' => $application->job_id, 'job_title' => $application->job?->title,
                'status' => $application->status, 'submitted_at' => $application->submitted_at?->toIso8601String(),
                'cover_letter' => $application->cover_letter,
                'candidate' => [
                    'id' => $application->jobSeeker?->id,
                    'name' => $application->jobSeeker?->user?->name,
                    'user_id' => $application->jobSeeker?->user_id,
                    'email' => $application->jobSeeker?->user?->email,
                    'title' => $application->jobSeeker?->professional_title,
                    'experience' => $application->jobSeeker?->years_experience,
                    'skills' => $application->jobSeeker?->skills ?? [],
                    'portfolio_url' => $application->jobSeeker?->portfolio_url,
                    'social_links' => $application->jobSeeker?->social_links ?? [],
                    'location' => collect([$application->jobSeeker?->township?->name, $application->jobSeeker?->region?->name])->filter()->join(', '),
                    'has_cv' => filled($application->jobSeeker?->cv_path) || filled($application->cv_path),
                ],
            ]),
        ]);
    }

    public function createJob(Request $request): JsonResponse
    {
        $employer = $this->employer($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:20000'],
            'requirements' => ['nullable', 'string', 'max:20000'],
            'location' => ['nullable', 'string', 'max:255'],
            'township_id' => [
                'nullable',
                'integer',
                Rule::exists('townships', 'id')->where(fn ($query) => $query->where('region_id', $request->input('region_id'))),
            ],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'category_id' => ['required_without:category', 'nullable', 'integer', Rule::exists('job_categories', 'id')->where('is_active', true)],
            'category' => ['required_without:category_id', 'nullable', 'string', 'max:100'],
            'employment_type' => ['nullable', Rule::in(['full_time', 'part_time', 'contract', 'temporary', 'internship'])],
            'experience_level' => ['nullable', Rule::in(['entry', 'junior', 'mid', 'senior', 'lead', 'executive'])],
            'work_mode' => ['nullable', Rule::in(['on_site', 'hybrid', 'remote'])],
            'employment_types' => ['required', 'array', 'min:1', 'max:5'],
            'employment_types.*' => [Rule::in(['full_time', 'part_time', 'contract', 'temporary', 'internship'])],
            'experience_levels' => ['nullable', 'array', 'max:6'],
            'experience_levels.*' => [Rule::in(['entry', 'junior', 'mid', 'senior', 'lead', 'executive'])],
            'work_modes' => ['required', 'array', 'min:1', 'max:3'],
            'work_modes.*' => [Rule::in(['on_site', 'hybrid', 'remote'])],
            'salary_min' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'salary_max' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'application_deadline' => ['nullable', 'date', 'after:today'],
        ]);
        $category = isset($data['category_id'])
            ? JobCategory::where('is_active', true)->findOrFail($data['category_id'])
            : JobCategory::where('is_active', true)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['category']))])->firstOrFail();
        $data['category_id'] = $category->id;
        $data['category'] = $category->name;
        $data['employment_type'] = $data['employment_types'][0];
        $data['experience_level'] = $data['experience_levels'][0] ?? null;
        $data['work_mode'] = $data['work_modes'][0];
        if ($data['work_modes'] === ['remote']) {
            $data['township_id'] = null;
            $data['location'] = 'Remote';
        } else {
            abort_unless(isset($data['township_id']), 422, 'Choose a region and township for this job.');
            $township = Township::with('region:id,name')->findOrFail($data['township_id']);
            $data['location'] = collect([$township->name, $township->region?->name])->filter()->join(', ');
        }
        unset($data['region_id']);
        if (isset($data['salary_min'], $data['salary_max']) && $data['salary_min'] > $data['salary_max']) {
            return response()->json(['message' => 'Maximum salary must be at least the minimum salary.'], 422);
        }
        $jobLimit = (int) $this->entitlements->value($employer, 'max_active_jobs', 1);
        if ($jobLimit >= 0 && Job::published()->where('employer_id', $employer->id)->count() >= $jobLimit) {
            return response()->json([
                'message' => "Your current plan allows {$jobLimit} active job listing(s). Upgrade your plan or close an active listing to publish another job.",
                'upgrade_required' => true,
            ], 402);
        }
        $job = $employer->postJob([...$data, 'status' => 'published', 'posted_at' => now(), 'salary_currency' => 'MMK']);
        $this->notifyJobAlertSubscribers($job);

        return response()->json(['message' => 'Job published.', 'job' => $job], 201);
    }

    public function updateJob(Request $request, Job $job): JsonResponse
    {
        $employer = $this->employer($request);
        abort_unless($job->employer_id === $employer->id, 404);
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string', 'max:20000'],
            'requirements' => ['nullable', 'string', 'max:20000'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'township_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('townships', 'id')->where(fn ($query) => $query->where('region_id', $request->input('region_id'))),
            ],
            'region_id' => ['sometimes', 'nullable', 'integer', 'exists:regions,id'],
            'category_id' => ['sometimes', 'required', 'integer', Rule::exists('job_categories', 'id')->where('is_active', true)],
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'employment_type' => ['sometimes', Rule::in(['full_time', 'part_time', 'contract', 'temporary', 'internship'])],
            'experience_level' => ['nullable', Rule::in(['entry', 'junior', 'mid', 'senior', 'lead', 'executive'])],
            'work_mode' => ['nullable', Rule::in(['on_site', 'hybrid', 'remote'])],
            'employment_types' => ['sometimes', 'array', 'min:1', 'max:5'],
            'employment_types.*' => [Rule::in(['full_time', 'part_time', 'contract', 'temporary', 'internship'])],
            'experience_levels' => ['sometimes', 'nullable', 'array', 'max:6'],
            'experience_levels.*' => [Rule::in(['entry', 'junior', 'mid', 'senior', 'lead', 'executive'])],
            'work_modes' => ['sometimes', 'array', 'min:1', 'max:3'],
            'work_modes.*' => [Rule::in(['on_site', 'hybrid', 'remote'])],
            'salary_min' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'salary_max' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'application_deadline' => ['nullable', 'date', 'after:today'],
            'status' => ['sometimes', Rule::in(['published', 'paused', 'closed', 'draft'])],
        ]);
        if (array_key_exists('category_id', $data) || array_key_exists('category', $data)) {
            $category = isset($data['category_id']) ? JobCategory::findOrFail($data['category_id']) : JobCategory::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['category']))])->first();
            abort_unless($category, 422, 'Choose a valid job category.');
            abort_if(! $category->is_active && $category->id !== $job->category_id, 422, 'New listings must use an active category.');
            $data['category_id'] = $category->id;
            $data['category'] = $category->name;
        }
        $nextStatus = $data['status'] ?? $job->status;
        $nextExpiry = array_key_exists('application_deadline', $data) ? $data['application_deadline'] : $job->application_deadline;
        $willBeActive = $nextStatus === 'published' && (! $nextExpiry || ! Carbon::parse($nextExpiry)->isBefore(today()));
        $isActive = $job->status === 'published' && (! $job->application_deadline || ! $job->application_deadline->isBefore(today()));
        if ($willBeActive && ! $isActive) {
            $jobLimit = (int) $this->entitlements->value($employer, 'max_active_jobs', 1);
            $activeJobs = Job::published()->where('employer_id', $employer->id)->where('id', '!=', $job->id)->count();
            abort_if($jobLimit >= 0 && $activeJobs >= $jobLimit, 402, "Your plan allows {$jobLimit} active job listing(s). Upgrade your plan or close an active listing to publish this one.");
        }
        if (isset($data['salary_min'], $data['salary_max']) && $data['salary_min'] > $data['salary_max']) {
            return response()->json(['message' => 'Maximum salary must be at least the minimum salary.'], 422);
        }
        if (array_key_exists('employment_types', $data)) {
            $data['employment_type'] = $data['employment_types'][0] ?? null;
        }
        if (array_key_exists('experience_levels', $data)) {
            $data['experience_level'] = $data['experience_levels'][0] ?? null;
        }
        if (array_key_exists('work_modes', $data)) {
            $data['work_mode'] = $data['work_modes'][0] ?? null;
        }
        $nextWorkMode = $data['work_modes'][0] ?? $data['work_mode'] ?? $job->work_mode;
        $remoteOnly = isset($data['work_modes'])
            ? $data['work_modes'] === ['remote']
            : $nextWorkMode === 'remote';
        if ($remoteOnly) {
            $data['township_id'] = null;
            $data['location'] = 'Remote';
        } elseif (array_key_exists('township_id', $data)) {
            if ($data['township_id']) {
                $township = Township::with('region:id,name')->findOrFail($data['township_id']);
                $data['location'] = collect([$township->name, $township->region?->name])->filter()->join(', ');
            } else {
                $data['location'] = null;
            }
        } elseif (array_key_exists('region_id', $data) && $job->township_id) {
            $township = Township::with('region:id,name')->findOrFail($job->township_id);
            if ((int) $township->region_id !== (int) $data['region_id']) {
                $data['township_id'] = null;
                $data['location'] = null;
            }
        }
        unset($data['region_id']);
        $job->update($data);

        return response()->json(['message' => 'Job updated.', 'job' => $job->fresh()]);
    }

    public function deleteJob(Request $request, Job $job): JsonResponse
    {
        abort_unless($job->employer_id === $this->employer($request)->id, 404);
        $job->delete();

        return response()->json(['message' => 'Job removed.']);
    }

    public function updateApplication(Request $request, Application $application): JsonResponse
    {
        $employer = $this->employer($request);
        abort_unless($application->job()->where('employer_id', $employer->id)->exists(), 404);
        $data = $request->validate(['status' => ['required', Rule::in(['reviewing', 'shortlisted', 'interview', 'offered', 'hired', 'rejected'])]]);
        $application->updateStatus($data['status']);
        Notification::sendNotification($application->jobSeeker->user, 'Application update', "Your application for {$application->job->title} is now {$data['status']}.", null, 'application', '/profile');

        return response()->json(['message' => 'Application status updated.', 'status' => $application->status]);
    }

    public function downloadResume(Request $request, Application $application)
    {
        $employer = $this->employer($request);
        abort_unless($application->job()->where('employer_id', $employer->id)->exists(), 404);
        $path = $application->cv_path ?: $application->jobSeeker?->cv_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $limit = (int) $this->entitlements->value($employer, 'candidate_cv_downloads', 0);
        abort_if($this->entitlements->remaining($employer, 'candidate_cv_downloads', $limit, 'application') === 0, 403, 'Your plan has reached its monthly application CV download limit. Upgrade your plan to continue.');
        $this->entitlements->record($employer, 'candidate_cv_downloads', 1, 'application', $application->id);

        return Storage::disk('local')->download($path, basename($path));
    }

    public function scheduleInterview(Request $request, Application $application): JsonResponse
    {
        $employer = $this->employer($request);
        abort_unless($application->job()->where('employer_id', $employer->id)->exists(), 404);
        $data = $request->validate([
            'interview_at' => ['required', 'date', 'after:now'],
            'interview_type' => ['required', Rule::in(['online', 'phone', 'in_person'])],
            'meeting_url' => ['nullable', 'url', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $data['interview_at'] = Carbon::parse($data['interview_at'])->utc();
        $interview = $employer->scheduleInterview($application, $data);
        $application->update(['status' => 'interview']);
        Notification::sendNotification($application->jobSeeker->user, 'Interview scheduled', "An interview for {$application->job->title} has been scheduled for {$interview->interview_at->setTimezone('Asia/Yangon')->format('M j, Y g:i A')} Myanmar time.", null, 'interview', '/profile');

        return response()->json(['message' => 'Interview scheduled.', 'interview' => $interview], 201);
    }

    private function notifyJobAlertSubscribers(Job $job): void
    {
        $companyName = $job->employer?->company_name ?: 'An employer';
        $actionUrl = '/jobs?category_id='.(int) $job->category_id;

        JobSeeker::query()
            ->where('status', true)
            ->where('job_alerts_enabled', true)
            ->with('user:id,name')
            ->chunkById(200, function ($jobSeekers) use ($job, $companyName, $actionUrl) {
                foreach ($jobSeekers as $jobSeeker) {
                    if (! $jobSeeker->user) {
                        continue;
                    }
                    Notification::sendNotification(
                        $jobSeeker->user,
                        'New job listing',
                        "{$companyName} published {$job->title} in {$job->location}.",
                        null,
                        'job',
                        $actionUrl,
                    );
                }
            });
    }
}
