<?php

namespace App\Http\Controllers;

use App\Models\Employer;
use App\Models\Region;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function home(): View
    {
        return $this->appView();
    }

    public function searchPage(): View
    {
        return $this->appView(null, 'search');
    }

    public function companiesPage(): View
    {
        return $this->appView(null, 'companies');
    }

    public function companyProfilePage(Employer $employer): View
    {
        abort_unless($employer->user()->where('status', true)->exists(), 404);

        return $this->appView(null, 'company-profile', false, $employer->id);
    }

    public function profilePage(): View
    {
        if (Auth::check()) {
            abort_unless(Auth::user()->status, 403, 'This account is inactive.');
            abort_unless(Auth::user()->role === 'job_seeker', 403);
        }

        return $this->appView(null, 'profile');
    }

    public function savedJobsPage(): View
    {
        abort_unless(Auth::user()?->role === 'job_seeker', 403);

        return $this->appView(null, 'saved-jobs');
    }

    public function profilePreviewPage(): View
    {
        abort_unless(Auth::user()?->role === 'job_seeker', 403);

        return $this->appView(null, 'talent-profile-preview');
    }

    public function talentProfilePage(int $jobSeekerId): View
    {
        abort_unless(Auth::user()?->role === 'employer', 403);

        return $this->appView(null, 'talent-profile', false, null, $jobSeekerId);
    }

    public function showLogin(Request $request): View
    {
        $this->rememberSafeIntendedUrl($request);

        return $this->appView('login');
    }

    public function showForgotPassword(): View
    {
        return $this->appView('forgot-password');
    }

    public function sendPasswordResetLink(Request $request): RedirectResponse
    {
        $attributes = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $status = Password::sendResetLink($attributes);

        if (in_array($status, [Password::RESET_LINK_SENT, Password::INVALID_USER, Password::RESET_THROTTLED], true)) {
            return redirect()->route('password.request')
                ->with('status', 'If an account exists for that email, password reset instructions will be sent.');
        }

        return back()->withErrors(['email' => 'The password reset email could not be sent.'])->onlyInput('email');
    }

    public function showResetPassword(string $token): View
    {
        return $this->appView('reset-password');
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $attributes = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset($attributes, function (User $user, string $password): void {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            event(new PasswordReset($user));
        });

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'Your password has been reset. You can now sign in.');
        }

        return redirect()->route('password.reset', [
            'token' => $attributes['token'],
            'email' => $attributes['email'],
        ])->withErrors([
            'token' => 'This password reset link is invalid or has expired.',
        ])->withInput(['email' => $attributes['email']]);
    }

    public function showAdminLogin(Request $request): View
    {
        $this->rememberSafeIntendedUrl($request);

        return $this->appView('login', 'home', true);
    }

    public function adminPage(): View
    {
        return $this->appView(null, 'admin');
    }

    public function showRegister(Request $request): View
    {
        $this->rememberSafeIntendedUrl($request);

        return $this->appView('register');
    }

    private function rememberSafeIntendedUrl(Request $request): void
    {
        $target = $request->query('redirect');
        if (!is_string($target) || !str_starts_with($target, '/') || str_starts_with($target, '//') || str_contains($target, '\\') || preg_match('/[\x00-\x1F\x7F]/', $target)) {
            return;
        }

        $parts = parse_url($target);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return;
        }

        $request->session()->put('url.intended', $target);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (!Auth::attempt($credentials)) {
            return back()->withErrors(['email' => 'The supplied credentials are incorrect.'])->onlyInput('email');
        }

        if (!$request->user()->status) {
            Auth::logout();

            return back()->withErrors(['email' => 'This account is inactive.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function loginAdmin(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (!Auth::attempt([...$credentials, 'role' => 'admin', 'status' => true])) {
            return back()->withErrors(['email' => 'The supplied administrator credentials are incorrect or inactive.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('admin.home'));
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge([
            'experiences' => collect($request->input('experiences', []))->filter(fn($row) => filled($row['job_title'] ?? null) || filled($row['employer_name'] ?? null))->values()->all(),
            'educations' => collect($request->input('educations', []))->filter(fn($row) => filled($row['institution'] ?? null))->values()->all(),
        ]);

        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(['job_seeker', 'employer'])],
            'region_id' => ['required', 'integer', 'exists:regions,id'],
            'township_id' => [
                'nullable',
                'integer',
                Rule::exists('townships', 'id')->where(fn($query) => $query->where('region_id', $request->input('region_id'))),
            ],
            'company_name' => ['required_if:role,employer', 'nullable', 'string', 'max:255'],
            'company_description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'professional_title' => ['nullable', 'string', 'max:160'],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:60'],
            'desired_job_title' => ['nullable', 'string', 'max:160'],
            'employment_type' => ['nullable', Rule::in(['full_time', 'part_time', 'contract', 'temporary', 'internship'])],
            'work_mode' => ['nullable', Rule::in(['on_site', 'hybrid', 'remote', 'any'])],
            'availability' => ['nullable', Rule::in(['immediately', 'two_weeks', 'one_month', 'not_looking'])],
            'job_alerts_enabled' => ['nullable', 'boolean'],
            'expected_salary_min' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'expected_salary_max' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'skills_text' => ['nullable', 'string', 'max:2000'],
            'languages_text' => ['nullable', 'string', 'max:1000'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cv' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
            'experiences' => ['nullable', 'array', 'max:20'],
            'experiences.*.job_title' => ['required', 'string', 'max:160'],
            'experiences.*.employer_name' => ['required', 'string', 'max:160'],
            'experiences.*.location' => ['nullable', 'string', 'max:160'],
            'experiences.*.started_on' => ['nullable', 'date'],
            'experiences.*.ended_on' => ['nullable', 'date', 'after_or_equal:experiences.*.started_on'],
            'experiences.*.is_current' => ['nullable', 'boolean'],
            'experiences.*.description' => ['nullable', 'string', 'max:5000'],
            'educations' => ['nullable', 'array', 'max:20'],
            'educations.*.institution' => ['required', 'string', 'max:180'],
            'educations.*.qualification' => ['nullable', 'string', 'max:160'],
            'educations.*.field_of_study' => ['nullable', 'string', 'max:160'],
            'educations.*.started_year' => ['nullable', 'integer', 'min:1900', 'max:' . now()->year],
            'educations.*.graduated_year' => ['nullable', 'integer', 'min:1900', 'max:' . (now()->year + 10)],
            'educations.*.description' => ['nullable', 'string', 'max:3000'],
        ]);
        $this->validateSalaryRange($attributes);
        $attributes['experiences'] = $this->normalizeExperiences($attributes['experiences'] ?? []);
        $attributes['educations'] = $this->normalizeEducations($attributes['educations'] ?? []);

        $user = DB::transaction(function () use ($attributes, $request) {
            $user = User::create([
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'password' => $attributes['password'],
                'role' => $attributes['role'],
                'status' => true,
            ]);

            $profileLocation = [
                'region_id' => $attributes['region_id'],
                'township_id' => $attributes['township_id'] ?? null,
            ];

            if ($attributes['role'] === 'employer') {
                $user->employer()->create([
                    ...$profileLocation,
                    'company_name' => $attributes['company_name'],
                    'company_description' => $attributes['company_description'] ?? null,
                    'location' => $attributes['location'] ?? null,
                ]);
            } else {
                $jobSeeker = $user->jobSeeker()->create([
                    ...$profileLocation,
                    'phone' => $attributes['phone'] ?? null,
                    'professional_title' => $attributes['professional_title'] ?? null,
                    'years_experience' => $attributes['years_experience'] ?? null,
                    'desired_job_title' => $attributes['desired_job_title'] ?? null,
                    'employment_type' => $attributes['employment_type'] ?? null,
                    'work_mode' => $attributes['work_mode'] ?? null,
                    'desired_job_titles' => $this->normalizePreferenceValues([$attributes['desired_job_title'] ?? null]),
                    'preferred_employment_types' => $this->normalizePreferenceValues([$attributes['employment_type'] ?? null]),
                    'preferred_work_modes' => $this->normalizePreferenceValues([$attributes['work_mode'] ?? null]),
                    'availability' => $attributes['availability'] ?? null,
                    'expected_salary_min' => $attributes['expected_salary_min'] ?? null,
                    'expected_salary_max' => $attributes['expected_salary_max'] ?? null,
                    'skills' => $this->parseTags($attributes['skills_text'] ?? ''),
                    'languages' => $this->parseTags($attributes['languages_text'] ?? ''),
                    'bio' => $attributes['bio'] ?? null,
                    'profile_photo_path' => $request->file('profile_photo')?->store('job-seeker-photos', 'public'),
                    'cv_path' => $request->file('cv')?->store('job-seeker-cvs', 'local'),
                    'cv_original_name' => $request->file('cv')?->getClientOriginalName(),
                ]);
                $jobSeeker->experiences()->createMany($attributes['experiences'] ?? []);
                $jobSeeker->educations()->createMany($attributes['educations'] ?? []);
            }

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('/')->with('status', 'Your account has been created.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function updateProfile(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'job_seeker' && $user->jobSeeker, 403);

        $request->merge([
            'experiences' => collect($request->input('experiences', []))->filter(fn($row) => filled($row['job_title'] ?? null) || filled($row['employer_name'] ?? null))->values()->all(),
            'educations' => collect($request->input('educations', []))->filter(fn($row) => filled($row['institution'] ?? null))->values()->all(),
        ]);

        $jobSeekerId = $user->jobSeeker->id;

        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'township_id' => ['nullable', 'integer', Rule::exists('townships', 'id')->where(fn($query) => $query->where('region_id', $request->input('region_id')))],
            'phone' => ['nullable', 'string', 'max:40'],
            'professional_title' => ['nullable', 'string', 'max:160'],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:60'],
            'desired_job_title' => ['nullable', 'string', 'max:160'],
            'employment_type' => ['nullable', Rule::in(['full_time', 'part_time', 'contract', 'temporary', 'internship'])],
            'work_mode' => ['nullable', Rule::in(['on_site', 'hybrid', 'remote', 'any'])],
            'desired_job_titles' => ['nullable', 'array', 'max:20'],
            'desired_job_titles.*' => ['nullable', 'string', 'max:160'],
            'preferred_employment_types' => ['nullable', 'array', 'max:5'],
            'preferred_employment_types.*' => ['nullable', Rule::in(['full_time', 'part_time', 'contract', 'temporary', 'internship'])],
            'preferred_work_modes' => ['nullable', 'array', 'max:4'],
            'preferred_work_modes.*' => ['nullable', Rule::in(['on_site', 'hybrid', 'remote', 'any'])],
            'availability' => ['nullable', Rule::in(['immediately', 'two_weeks', 'one_month', 'not_looking'])],
            'job_alerts_enabled' => ['nullable', 'boolean'],
            'profile_searchable' => ['nullable', 'boolean'],
            'portfolio_url' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links' => ['nullable', 'array:linkedin,github,facebook,instagram,x'],
            'social_links.linkedin' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links.github' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links.facebook' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links.instagram' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links.x' => ['nullable', 'url:http,https', 'max:2048'],
            'expected_salary_min' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'expected_salary_max' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'skills_text' => ['nullable', 'string', 'max:2000'],
            'skills_catalog_submitted' => ['sometimes', 'boolean'],
            'hard_skill_ids' => ['sometimes', 'array', 'max:50'],
            'hard_skill_ids.*' => ['integer', Rule::exists('skills', 'id')->where('type', 'hard')->where('is_active', true)->where(fn($query) => $query->where('is_builtin', true)->orWhere('created_by_job_seeker_id', $jobSeekerId))],
            'soft_skill_ids' => ['sometimes', 'array', 'max:50'],
            'soft_skill_ids.*' => ['integer', Rule::exists('skills', 'id')->where('type', 'soft')->where('is_active', true)->where(fn($query) => $query->where('is_builtin', true)->orWhere('created_by_job_seeker_id', $jobSeekerId))],
            'languages_text' => ['nullable', 'string', 'max:1000'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cv' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
            'experiences' => ['nullable', 'array', 'max:20'],
            'experiences.*.job_title' => ['required', 'string', 'max:160'],
            'experiences.*.employer_name' => ['required', 'string', 'max:160'],
            'experiences.*.location' => ['nullable', 'string', 'max:160'],
            'experiences.*.started_on' => ['nullable', 'date'],
            'experiences.*.ended_on' => ['nullable', 'date', 'after_or_equal:experiences.*.started_on'],
            'experiences.*.is_current' => ['nullable', 'boolean'],
            'experiences.*.description' => ['nullable', 'string', 'max:5000'],
            'educations' => ['nullable', 'array', 'max:20'],
            'educations.*.institution' => ['required', 'string', 'max:180'],
            'educations.*.qualification' => ['nullable', 'string', 'max:160'],
            'educations.*.field_of_study' => ['nullable', 'string', 'max:160'],
            'educations.*.started_year' => ['nullable', 'integer', 'min:1900', 'max:' . now()->year],
            'educations.*.graduated_year' => ['nullable', 'integer', 'min:1900', 'max:' . (now()->year + 10)],
            'educations.*.description' => ['nullable', 'string', 'max:3000'],
        ]);
        $this->validateSalaryRange($attributes);
        $attributes['desired_job_titles'] = $this->normalizePreferenceValues($attributes['desired_job_titles'] ?? [$attributes['desired_job_title'] ?? null]);
        $attributes['preferred_employment_types'] = $this->normalizePreferenceValues($attributes['preferred_employment_types'] ?? [$attributes['employment_type'] ?? null]);
        $attributes['preferred_work_modes'] = $this->normalizePreferenceValues($attributes['preferred_work_modes'] ?? [$attributes['work_mode'] ?? null]);
        $attributes['experiences'] = $this->normalizeExperiences($attributes['experiences'] ?? []);
        $attributes['educations'] = $this->normalizeEducations($attributes['educations'] ?? []);

        if (empty($attributes['password'])) {
            unset($attributes['password']);
        }

        $userAttributes = array_intersect_key($attributes, array_flip(['name', 'email', 'password']));
        $jobSeeker = $user->jobSeeker;
        $profileAttributes = [
            'region_id' => $attributes['region_id'] ?? null,
            'township_id' => $attributes['township_id'] ?? null,
            'phone' => $attributes['phone'] ?? null,
            'professional_title' => $attributes['professional_title'] ?? null,
            'years_experience' => $attributes['years_experience'] ?? null,
            'desired_job_title' => $attributes['desired_job_titles'][0] ?? null,
            'employment_type' => $attributes['preferred_employment_types'][0] ?? null,
            'work_mode' => $attributes['preferred_work_modes'][0] ?? null,
            'desired_job_titles' => $attributes['desired_job_titles'],
            'preferred_employment_types' => $attributes['preferred_employment_types'],
            'preferred_work_modes' => $attributes['preferred_work_modes'],
            'availability' => $attributes['availability'] ?? null,
            'job_alerts_enabled' => (bool) ($attributes['job_alerts_enabled'] ?? false),
            'profile_searchable' => (bool) ($attributes['profile_searchable'] ?? false),
            'portfolio_url' => $attributes['portfolio_url'] ?? null,
            'social_links' => collect($attributes['social_links'] ?? [])->filter()->all() ?: null,
            'expected_salary_min' => $attributes['expected_salary_min'] ?? null,
            'expected_salary_max' => $attributes['expected_salary_max'] ?? null,
            'skills' => $request->boolean('skills_catalog_submitted')
                ? Skill::query()->whereIn('id', array_merge($attributes['hard_skill_ids'] ?? [], $attributes['soft_skill_ids'] ?? []))->orderBy('name')->pluck('name')->all()
                : $this->parseTags($attributes['skills_text'] ?? ''),
            'languages' => $this->parseTags($attributes['languages_text'] ?? ''),
            'bio' => $attributes['bio'] ?? null,
        ];

        if ($request->hasFile('profile_photo')) {
            $profileAttributes['profile_photo_path'] = $request->file('profile_photo')->store('job-seeker-photos', 'public');
        }
        if ($request->hasFile('cv')) {
            $profileAttributes['cv_path'] = $request->file('cv')->store('job-seeker-cvs', 'local');
            $profileAttributes['cv_original_name'] = $request->file('cv')->getClientOriginalName();
        }

        $previousPhoto = $jobSeeker->profile_photo_path;
        $previousResume = $jobSeeker->cv_path;
        DB::transaction(function () use ($user, $userAttributes, $jobSeeker, $profileAttributes, $attributes, $request) {
            $user->updateProfile($userAttributes);
            $jobSeeker->update($profileAttributes);
            if ($request->boolean('skills_catalog_submitted')) {
                $jobSeeker->skillCatalog()->sync(array_values(array_unique(array_merge(
                    $attributes['hard_skill_ids'] ?? [],
                    $attributes['soft_skill_ids'] ?? [],
                ))));
            }
            $jobSeeker->experiences()->delete();
            $jobSeeker->experiences()->createMany($attributes['experiences'] ?? []);
            $jobSeeker->educations()->delete();
            $jobSeeker->educations()->createMany($attributes['educations'] ?? []);
        });
        if ($request->hasFile('profile_photo') && $previousPhoto) {
            Storage::disk('public')->delete($previousPhoto);
        }
        if ($request->hasFile('cv') && $previousResume) {
            Storage::disk('local')->delete($previousResume);
        }

        if ($request->expectsJson()) {
            $freshProfile = $jobSeeker->fresh()->load([
                'region:id,name,type',
                'township:id,name',
                'experiences',
                'educations',
                'skillCatalog:id,name,type',
            ]);
            $profileData = $freshProfile->toArray();
            $profileData['hard_skills'] = $freshProfile->skillCatalog->where('type', 'hard')->values()->map->only(['id', 'name'])->all();
            $profileData['soft_skills'] = $freshProfile->skillCatalog->where('type', 'soft')->values()->map->only(['id', 'name'])->all();
            $profileData['user'] = $user->fresh()->only(['name', 'email']);
            $profileData['profile_photo_url'] = $freshProfile->profile_photo_path
                ? Storage::disk('public')->url($freshProfile->profile_photo_path)
                : null;

            return response()->json([
                'message' => 'Your profile has been saved.',
                'profile' => $profileData,
            ]);
        }

        return redirect('/profile')->with('status', 'Your profile has been saved.');
    }

    public function downloadResume(Request $request)
    {
        $jobSeeker = $request->user()->jobSeeker;
        abort_unless($request->user()->role === 'job_seeker' && $jobSeeker?->cv_path, 404);

        return Storage::disk('local')->download($jobSeeker->cv_path, basename($jobSeeker->cv_original_name ?: $jobSeeker->cv_path));
    }

    private function appView(?string $authPage = null, string $page = 'home', bool $adminLogin = false, ?int $companyId = null, ?int $jobSeekerId = null): View
    {
        $user = Auth::user();
        $seekerProfile = null;
        if ($page === 'profile' && $user?->role === 'job_seeker') {
            $seeker = $user->jobSeeker()->with([
                'region:id,name,type',
                'township:id,name',
                'experiences',
                'educations',
                'skillCatalog:id,name,type',
                'applications:id,job_id,job_seeker_id,status,submitted_at,created_at',
                'applications.job:id,employer_id,title,location',
                'applications.job.employer:id,user_id,company_name',
            ])->withCount(['applications', 'savedJobs'])->first();
            if ($seeker) {
                $seekerProfile = [...$seeker->toArray(), 'user' => $user->only(['name', 'email'])];
                $seekerProfile['hard_skills'] = $seeker->skillCatalog->where('type', 'hard')->values()->map->only(['id', 'name'])->all();
                $seekerProfile['soft_skills'] = $seeker->skillCatalog->where('type', 'soft')->values()->map->only(['id', 'name'])->all();
                $seekerProfile['available_skills'] = Skill::query()->where('is_active', true)
                    ->where(fn($query) => $query->where('is_builtin', true)->orWhere('created_by_job_seeker_id', $seeker->id))
                    ->orderBy('type')->orderBy('name')->get(['id', 'name', 'type']);
                $seekerProfile['employer_reviews_by_id'] = $seeker->employerReviews()->get(['employer_id', 'status', 'rating'])->keyBy('employer_id')->map(fn($review) => ['status' => $review->status, 'rating' => $review->rating]);
                $seekerProfile['profile_photo_url'] = $seeker->profile_photo_path
                    ? Storage::disk('public')->url($seeker->profile_photo_path)
                    : null;
            }
        }
        $authBootstrap = [
            'authPage' => $authPage,
            'page' => $page,
            'companyId' => $companyId,
            'jobSeekerId' => $jobSeekerId,
            'adminLogin' => $adminLogin,
            'resetToken' => request()->route('token'),
            'resetEmail' => request()->query('email'),
            'registrationRole' => $authPage === 'register' && in_array(request()->query('role'), ['job_seeker', 'employer'], true)
                ? request()->query('role')
                : null,
            'authenticated' => Auth::check(),
            'role' => $user?->role,
            'userName' => $user?->name,
            'userEmail' => $user?->email,
            'profilePhotoUrl' => $user?->role === 'job_seeker' && $user->jobSeeker?->profile_photo_path
                ? Storage::disk('public')->url($user->jobSeeker->profile_photo_path)
                : null,
            'profile' => $seekerProfile,
            'status' => session('status'),
            'csrfToken' => csrf_token(),
            'errors' => session('errors')?->getBag('default')->getMessages() ?? [],
            'old' => session()->getOldInput(),
            'regions' => $authPage === 'register' || in_array($page, ['home', 'search', 'profile'], true)
                ? Region::with('townships:id,region_id,name')->orderBy('sort_order')->get(['id', 'name', 'type'])
                : [],
        ];

        return view('welcome', compact('authBootstrap'));
    }

    private function parseTags(string $value): array
    {
        return collect(preg_split('/[,\n]+/', $value) ?: [])
            ->map(fn($tag) => trim($tag))
            ->filter()
            ->unique(fn($tag) => mb_strtolower($tag))
            ->take(50)
            ->values()
            ->all();
    }

    private function normalizePreferenceValues(array $values): array
    {
        return collect($values)
            ->map(fn($value) => is_string($value) ? trim($value) : '')
            ->filter()
            ->unique(fn($value) => mb_strtolower($value))
            ->values()
            ->all();
    }

    private function validateSalaryRange(array $attributes): void
    {
        if (
            isset($attributes['expected_salary_min'], $attributes['expected_salary_max'])
            && $attributes['expected_salary_min'] > $attributes['expected_salary_max']
        ) {
            throw ValidationException::withMessages([
                'expected_salary_max' => 'Maximum salary must be greater than or equal to the minimum salary.',
            ]);
        }
    }

    private function normalizeExperiences(array $experiences): array
    {
        return collect($experiences)->values()->map(fn(array $row, int $index) => [
            ...$row,
            'is_current' => (bool) ($row['is_current'] ?? false),
            'ended_on' => !empty($row['is_current']) ? null : ($row['ended_on'] ?? null),
            'sort_order' => $index,
        ])->all();
    }

    private function normalizeEducations(array $educations): array
    {
        return collect($educations)->values()->map(fn(array $row, int $index) => [...$row, 'sort_order' => $index])->all();
    }
}
