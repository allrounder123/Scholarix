<?php

namespace App\Http\Controllers;

use App\Models\Scholarship;
use App\Services\Scholarships\ScholarshipRecommendationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentDashboardController extends Controller
{
    public function __construct(
        private readonly ScholarshipRecommendationService $recommendations,
    ) {}

    public function index(Request $request): View
    {
        $student = $request->user();
        $preferredDegreeLevels = $student->preferred_degree_levels ?? [];

        if ($preferredDegreeLevels === [] && filled($student->degree_level)) {
            $preferredDegreeLevels = [$student->degree_level];
        }

        $savedScholarshipQuery = $student->scholarships()->publiclyAvailable();
        $savedScholarshipIds = (clone $savedScholarshipQuery)
            ->pluck('scholarships.id')
            ->all();
        $savedScholarships = (clone $savedScholarshipQuery)
            ->orderByPivot('created_at', 'desc')
            ->limit(3)
            ->get();
        $deadlineQuery = $this->availableScholarships()
            ->whereNotNull('application_deadline')
            ->whereDate('application_deadline', '>=', today()->toDateString())
            ->whereDate('application_deadline', '<=', today()->addDays(30)->toDateString());
        $profileFields = [
            filled($student->nationality),
            filled($student->education_level),
            filled($student->specific_degree),
            filled($student->academic_field),
            $student->cgpa !== null,
            $preferredDegreeLevels !== [],
            ($student->country_preferences ?? []) !== [],
            ($student->preferred_funding_types ?? []) !== [],
            filled($student->language_test) && filled($student->language_test_status),
        ];
        $completedProfileFields = count(array_filter($profileFields));
        $hasRecommendationProfile = filled($student->nationality)
            || $preferredDegreeLevels !== []
            || filled($student->academic_field)
            || filled($student->specific_degree)
            || ($student->country_preferences ?? []) !== []
            || ($student->preferred_funding_types ?? []) !== []
            || $student->cgpa !== null
            || (filled($student->language_test) && filled($student->language_test_status));

        return view('dashboard.index', [
            'student' => $student,
            'recommendations' => $this->recommendations->recommendFor($student)->take(3),
            'upcomingDeadlines' => (clone $deadlineQuery)
                ->orderBy('application_deadline')
                ->limit(3)
                ->get(),
            'upcomingDeadlineCount' => $deadlineQuery->count(),
            'savedScholarships' => $savedScholarships,
            'savedScholarshipCount' => count($savedScholarshipIds),
            'savedScholarshipIds' => $savedScholarshipIds,
            'profileCompletionPercent' => (int) round(
                ($completedProfileFields / count($profileFields)) * 100,
            ),
            'completedProfileFields' => $completedProfileFields,
            'totalProfileFields' => count($profileFields),
            'hasRecommendationProfile' => $hasRecommendationProfile,
        ]);
    }

    public function preferences(Request $request): View
    {
        $student = $request->user();
        $options = config('scholarship_search');
        $preferredDegreeLevels = $student->preferred_degree_levels ?? [];

        if ($preferredDegreeLevels === [] && filled($student->degree_level)) {
            $preferredDegreeLevels = [$student->degree_level];
        }

        $countries = collect(array_keys($options['country_nationalities']))
            ->merge($student->country_preferences ?? [])
            ->unique()
            ->sort()
            ->values();

        return view('dashboard.preferences', [
            'student' => $student,
            'countries' => $countries,
            'selectedPreferredDegreeLevels' => $preferredDegreeLevels,
            'educationLevels' => $options['education_levels'],
            'degreeLevels' => $options['degree_levels'],
            'academicFields' => array_keys($options['academic_fields']),
            'fundingTypes' => $options['funding_types'],
            'languageTests' => $options['language_tests'],
            'languageTestStatuses' => $options['language_test_statuses'],
        ]);
    }

    public function saved(Request $request): View
    {
        $savedScholarships = $request->user()->scholarships()
            ->publiclyAvailable()
            ->orderByPivot('created_at', 'desc')
            ->get();

        return view('dashboard.saved', [
            'savedScholarships' => $savedScholarships,
            'savedScholarshipIds' => $savedScholarships->modelKeys(),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $options = config('scholarship_search');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'education_level' => ['nullable', Rule::in(array_keys($options['education_levels']))],
            'specific_degree' => ['nullable', 'string', 'max:150'],
            'degree_level' => ['nullable', Rule::in(array_keys($options['degree_levels']))],
            'academic_field' => ['nullable', 'string', 'max:150'],
            'preferred_study_country' => [
                'nullable',
                'string',
                Rule::in(array_merge(
                    array_keys($options['country_nationalities']),
                    $request->user()->country_preferences ?? [],
                )),
            ],
            'country_preferences' => ['sometimes', 'array', 'max:10'],
            'country_preferences.*' => ['string', 'max:100', 'distinct'],
            'preferred_degree_levels' => ['sometimes', 'array', 'max:'.count($options['degree_levels'])],
            'preferred_degree_levels.*' => [
                'string',
                Rule::in(array_keys($options['degree_levels'])),
                'distinct',
            ],
            'preferred_funding_types' => ['sometimes', 'array', 'max:'.count($options['funding_types'])],
            'preferred_funding_types.*' => [
                'string',
                Rule::in(array_keys($options['funding_types'])),
                'distinct',
            ],
            'language_test' => [
                'nullable',
                'required_with:language_test_status',
                Rule::in(array_keys($options['language_tests'])),
            ],
            'language_test_status' => [
                'nullable',
                'required_with:language_test',
                Rule::in(array_keys($options['language_test_statuses'])),
            ],
            'cgpa' => ['nullable', 'numeric', 'min:0', 'max:4'],
        ]);
        $preferredDegreeLevels = array_values(array_unique(
            $validated['preferred_degree_levels']
                ?? (filled($validated['degree_level'] ?? null) ? [$validated['degree_level']] : []),
        ));
        $student = $request->user();
        $countryPreferences = $validated['country_preferences'] ?? ($student->country_preferences ?? []);

        if (array_key_exists('preferred_study_country', $validated)) {
            $selectedCountry = $validated['preferred_study_country'];
            $countryPreferences = filled($selectedCountry)
                ? array_values(array_unique(array_merge([$selectedCountry], $countryPreferences)))
                : [];
        }

        $student->update([
            'name' => $validated['name'],
            'nationality' => $validated['nationality'] ?? null,
            'education_level' => $validated['education_level'] ?? null,
            'specific_degree' => $validated['specific_degree'] ?? null,
            'degree_level' => $preferredDegreeLevels[0] ?? null,
            'academic_field' => $validated['academic_field'] ?? null,
            'country_preferences' => array_values(array_unique(array_filter(
                $countryPreferences,
                fn (string $country): bool => $country !== '',
            ))),
            'preferred_degree_levels' => $preferredDegreeLevels,
            'preferred_funding_types' => array_values(array_unique($validated['preferred_funding_types'] ?? [])),
            'language_test' => $validated['language_test'] ?? null,
            'language_test_status' => $validated['language_test_status'] ?? null,
            'cgpa' => $validated['cgpa'] ?? null,
        ]);

        return redirect()->route('dashboard.preferences')->with('status', 'Your profile and academic preferences have been updated.');
    }

    public function save(Request $request, Scholarship $scholarship): RedirectResponse
    {
        abort_unless($scholarship->isPubliclyAvailable(), 404);

        $request->user()->scholarships()->syncWithoutDetaching([$scholarship->getKey()]);

        return back()->with('status', 'Scholarship saved to your list.');
    }

    public function remove(Request $request, Scholarship $scholarship): RedirectResponse
    {
        $request->user()->scholarships()->detach($scholarship->getKey());

        return back()->with('status', 'Scholarship removed from your saved list.');
    }

    private function availableScholarships(): Builder
    {
        return Scholarship::query()->publiclyAvailable();
    }
}
