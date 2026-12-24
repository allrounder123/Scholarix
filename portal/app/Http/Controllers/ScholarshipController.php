<?php

namespace App\Http\Controllers;

use App\Models\Scholarship;
use App\Services\Scholarships\ScholarshipLiveDiscoveryCoordinator;
use App\Services\Scholarships\ScholarshipSearchQueryParser;
use App\Services\Scholarships\ScholarshipSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScholarshipController extends Controller
{
    public function available(Request $request): View
    {
        return view('opportunities.available', [
            'scholarships' => Scholarship::query()
                ->publiclyAvailable()
                ->orderByRaw('application_deadline IS NULL')
                ->orderBy('application_deadline')
                ->orderBy('title')
                ->paginate(12),
            'savedScholarshipIds' => $request->user()->scholarships()
                ->pluck('scholarships.id')
                ->all(),
        ]);
    }

    public function index(
        Request $request,
        ScholarshipSearchQueryParser $queryParser,
        ScholarshipSearchService $search,
        ScholarshipLiveDiscoveryCoordinator $liveDiscovery,
    ): View {
        $options = config('scholarship_search');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:500'],
            'country' => ['nullable', 'string', 'max:100'],
            'degree_level' => ['nullable', Rule::in(array_keys($options['degree_levels']))],
            'funding_type' => ['nullable', Rule::in(array_keys($options['funding_types']))],
            'academic_field' => ['nullable', 'string', 'max:120'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'deadline' => ['nullable', Rule::in(array_keys($options['deadline_filters']))],
            'ielts' => ['nullable', Rule::in(array_keys($options['ielts_filters']))],
            'sort' => ['nullable', 'in:relevance,deadline_soonest,deadline_latest,newest'],
        ]);
        $criteria = $queryParser->parse($filters['q'] ?? '');

        $countries = collect(array_keys($options['country_nationalities']))
            ->merge(Scholarship::query()
                ->whereNotNull('country')
                ->distinct()
                ->orderBy('country')
                ->pluck('country'))
            ->unique()
            ->sort()
            ->values();

        if (! empty($filters['country'])) {
            $countries->push($filters['country']);
            $countries = $countries->unique()->sort()->values();
        }

        $nationalities = collect($options['country_nationalities'])
            ->mapWithKeys(fn (array $terms, string $country): array => [
                $terms[0] => $terms[0].' ('.$country.')',
            ])
            ->put('International', 'International students')
            ->sortKeys();

        $liveDiscoveryRun = $this->startLiveDiscovery(
            $liveDiscovery,
            $filters,
            $criteria,
            $request->user()?->getKey(),
        );
        $queryCountry = $queryParser->countryFor($filters['q'] ?? '');

        if (empty($filters['country']) && $queryCountry !== null) {
            $filters['country'] = $queryCountry;
        }

        $webResults = $liveDiscoveryRun['results']
            ->map(fn (array $attributes): Scholarship => (new Scholarship)->forceFill($attributes));

        return view('scholarships', [
            'scholarships' => $search->search($filters, $criteria, $webResults),
            'filters' => $filters,
            'countries' => $countries,
            'nationalities' => $nationalities,
            'degreeLevels' => $options['degree_levels'],
            'academicFields' => array_keys($options['academic_fields']),
            'fundingTypes' => $options['funding_types'],
            'deadlineFilters' => $options['deadline_filters'],
            'ieltsFilters' => $options['ielts_filters'],
            'criteria' => $criteria,
            'liveDiscovery' => $liveDiscoveryRun,
            'savedScholarshipIds' => $request->user()?->scholarships()
                ->pluck('scholarships.id')
                ->all() ?? [],
        ]);
    }

    public function liveStatus(
        string $cacheKey,
        ScholarshipLiveDiscoveryCoordinator $liveDiscovery,
    ): JsonResponse {
        $status = $liveDiscovery->status($cacheKey);
        $html = '';

        if ($status['state'] === 'succeeded') {
            $html = $liveDiscovery->resultsFor($cacheKey)
                ->map(fn (array $attributes): string => view(
                    'scholarships.live-result-card',
                    ['scholarship' => (new Scholarship)->forceFill($attributes)],
                )->render())
                ->implode('');
        }

        return response()->json([
            'state' => $status['state'],
            'completed' => $status['completed'],
            'count' => $status['count'],
            'error' => $status['error'] ?? null,
            'html' => $html,
        ]);
    }

    public function show(Request $request, Scholarship $scholarship): View
    {
        abort_unless($scholarship->isPubliclyAvailable(), 404);

        $isSaved = $request->user()?->scholarships()
            ->whereKey($scholarship->getKey())
            ->exists() ?? false;
        $sourceDetails = array_merge(
            $scholarship->eligibility_requirements ?? [],
            [$scholarship->description],
        );
        $requiredDocuments = $this->matchingDetails(
            $sourceDetails,
            '/\b(?:required documents|documents required|supporting documents|submit|provide|upload|attach)\b'
                .'.{0,100}\b(?:transcript|cv|curriculum vitae|resume|recommendation letter|reference letter'
                .'|passport|statement of purpose|motivation letter|portfolio|proof of enrollment)\b/i',
        );
        $applicationProcedure = $this->matchingDetails(
            $sourceDetails,
            '/\b(?:application procedure|application process|how to apply|application steps|apply online'
                .'|apply through|submit an application|complete the application)\b/i',
        );
        $languageRequirements = $this->matchingDetails(
            array_merge($scholarship->eligibility_requirements ?? [], [$scholarship->description]),
            '/\b(?:IELTS|TOEFL|Duolingo|English proficiency|English language proficiency|language test)\b/i',
        );

        return view('scholarships.show', compact(
            'scholarship',
            'isSaved',
            'requiredDocuments',
            'applicationProcedure',
            'languageRequirements',
        ));
    }

    /**
     * @param array<int, mixed> $details
     * @return array<int, string>
     */
    private function matchingDetails(array $details, string $pattern): array
    {
        return array_values(array_unique(array_filter(
            $details,
            fn (mixed $detail): bool => is_string($detail)
                && preg_match($pattern, $detail) === 1,
        )));
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     * @return array{cache_key: string, status: array<string, mixed>, results: \Illuminate\Support\Collection<int, array<string, mixed>>}
     */
    private function startLiveDiscovery(
        ScholarshipLiveDiscoveryCoordinator $liveDiscovery,
        array $filters,
        array $criteria,
        ?int $requestedBy,
    ): array {
        $hasSearchIntent = trim((string) ($filters['q'] ?? '')) !== '';

        foreach (['country', 'degree_level', 'funding_type', 'academic_field', 'nationality', 'ielts'] as $field) {
            $hasSearchIntent = $hasSearchIntent || filled($filters[$field] ?? null);
        }

        $hasSearchIntent = $hasSearchIntent
            || (filled($filters['deadline'] ?? null) && $filters['deadline'] !== 'all');

        if (! $hasSearchIntent) {
            return [
                'cache_key' => '',
                'status' => ['state' => 'not_started', 'completed' => false, 'count' => 0],
                'results' => collect(),
            ];
        }

        $run = $liveDiscovery->start($filters, $criteria, $requestedBy);

        return [
            'cache_key' => $run['cache_key'],
            'status' => $run['status'],
            'results' => $run['results'],
        ];
    }
}
