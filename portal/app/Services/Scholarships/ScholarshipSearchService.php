<?php

namespace App\Services\Scholarships;

use App\Models\Scholarship;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ScholarshipSearchService
{
    private const SEARCHABLE_COLUMNS = [
        'title',
        'organization',
        'description',
        'country',
        'funding_type',
        'degree_levels',
        'eligible_nationalities',
        'academic_fields',
        'eligibility_requirements',
        'benefits',
    ];

    public function __construct(
        private readonly ScholarshipSearchQueryParser $parser,
    ) {}

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     * @param Collection<int, Scholarship>|null $additionalResults
     */
    public function search(
        array $filters,
        array $criteria,
        ?Collection $additionalResults = null,
    ): LengthAwarePaginator
    {
        $query = Scholarship::query()->publiclyAvailable();

        $countryTerms = ! empty($filters['country'])
            ? $this->parser->countryTermsFor($filters['country'])
            : ($criteria['country_terms'] ?? []);
        $nationalityTerms = ! empty($filters['nationality'])
            ? $this->parser->nationalityTermsFor($filters['nationality'])
            : ($criteria['nationality_terms'] ?? []);
        $degreeTerms = ! empty($filters['degree_level'])
            ? $this->parser->degreeTermsFor($filters['degree_level'])
            : ($criteria['degree_terms'] ?? []);
        $fieldTerms = ! empty($filters['academic_field'])
            ? $this->parser->academicFieldTermsFor($filters['academic_field'])
            : ($criteria['academic_field_terms'] ?? []);
        $fundingTerms = ! empty($filters['funding_type'])
            ? $this->parser->fundingTermsFor($filters['funding_type'])
            : ($criteria['funding_terms'] ?? []);

        if ($countryTerms !== []) {
            $query->where(function (Builder $builder) use ($countryTerms): void {
                $this->whereAnyLike($builder, 'country', $countryTerms);
            });
        }

        if ($nationalityTerms !== []) {
            $internationalTerms = config(
                'scholarship_search.international_nationality',
                ['International', 'International students', 'International applicants'],
            );
            $query->where(function (Builder $builder) use ($nationalityTerms, $internationalTerms): void {
                $builder->where(function (Builder $nationalityBuilder) use ($nationalityTerms): void {
                    $this->whereAnyLike($nationalityBuilder, 'eligible_nationalities', $nationalityTerms);
                })->orWhere(function (Builder $internationalBuilder) use ($internationalTerms, $nationalityTerms): void {
                    $this->whereAnyLike($internationalBuilder, 'eligible_nationalities', $internationalTerms);

                    if ($this->isInternationalSearch($nationalityTerms)) {
                        $internationalBuilder->orWhereJsonLength('eligible_nationalities', '>', 1);
                    }
                });
            });
        }

        if ($degreeTerms !== []) {
            $query->where(function (Builder $builder) use ($degreeTerms): void {
                $this->whereAnyLike($builder, 'degree_levels', $degreeTerms);
            });
        }

        if ($fieldTerms !== []) {
            $query->where(function (Builder $builder) use ($fieldTerms): void {
                $this->whereAnyLike($builder, 'academic_fields', $fieldTerms);
            });
        }

        if (($filters['funding_type'] ?? null) === 'stipend_only') {
            $query->where(function (Builder $builder): void {
                $builder->where('funding_type', 'like', '%stipend only%')
                    ->orWhere('funding_type', 'like', '%stipend-only%')
                    ->orWhereRaw('LOWER(TRIM(funding_type)) = ?', ['stipend']);
            });
        } elseif ($fundingTerms !== []) {
            $query->where(function (Builder $builder) use ($fundingTerms): void {
                $this->whereAnyLike($builder, 'funding_type', $fundingTerms);
            });
        }

        $ieltsRequirement = $filters['ielts'] ?? $criteria['ielts_requirement'] ?? null;

        if (is_string($ieltsRequirement)) {
            $this->applyIeltsFilter($query, $ieltsRequirement);
        }

        $keywords = $criteria['keywords'] ?? [];
        $hasDeadlineCriteria = in_array(
            $filters['deadline'] ?? null,
            ['open', 'no_deadline', '7_days', '30_days', '90_days'],
            true,
        )
            || ! empty($criteria['deadline_before'])
            || ! empty($criteria['deadline_after'])
            || ! empty($criteria['deadline_window_days'])
            || ! empty($criteria['upcoming_deadline']);
        $hasSearchCriteria = $countryTerms !== []
            || $nationalityTerms !== []
            || $degreeTerms !== []
            || $fieldTerms !== []
            || $fundingTerms !== []
            || $keywords !== []
            || is_string($ieltsRequirement)
            || $hasDeadlineCriteria
            || ($criteria['minimum_gpa'] ?? null) !== null;

        if (! $hasSearchCriteria) {
            $query->whereRaw('1 = 0');
        }

        $this->applyDeadlineFilters($query, $filters, $criteria);

        if ($keywords !== []) {
            $query->where(function (Builder $builder) use ($keywords): void {
                foreach ($keywords as $keywordIndex => $keyword) {
                    foreach (self::SEARCHABLE_COLUMNS as $columnIndex => $column) {
                        $method = $keywordIndex === 0 && $columnIndex === 0 ? 'where' : 'orWhere';
                        $builder->{$method}($column, 'like', $this->likePattern($keyword));
                    }
                }
            });
        }

        $scholarships = $query->get();

        if ($this->isInternationalSearch($nationalityTerms)) {
            $scholarships = $scholarships->filter(
                fn (Scholarship $scholarship): bool => $this->containsAny(
                    $scholarship->eligible_nationalities,
                    config(
                        'scholarship_search.international_nationality',
                        ['International', 'International students', 'International applicants'],
                    ),
                ) || $this->hasMultipleEligibleCountries($scholarship->eligible_nationalities ?? []),
            )->values();
        }

        $databaseCount = $scholarships->count();

        foreach ($additionalResults ?? [] as $additionalResult) {
            if (
                ! $this->matchesCriteria($additionalResult, $filters, $criteria, true)
                || $scholarships->contains(
                    fn (Scholarship $scholarship): bool => $this->sameOpportunity(
                        $scholarship,
                        $additionalResult,
                    )
                )
            ) {
                continue;
            }

            $scholarships->push($additionalResult);
        }

        if (is_float($criteria['minimum_gpa'] ?? null)) {
            $scholarships = $scholarships->filter(
                fn (Scholarship $scholarship): bool => $this->meetsGpaRequirement(
                    $scholarship,
                    $criteria['minimum_gpa'],
                ),
            );
        }

        $sort = $filters['sort'] ?? 'relevance';
        $rankingCriteria = array_merge($criteria, [
            'country_terms' => $countryTerms,
            'nationality_terms' => $nationalityTerms,
            'degree_terms' => $degreeTerms,
            'academic_field_terms' => $fieldTerms,
            'funding_terms' => $fundingTerms,
        ]);
        $scholarships = $this->sortResults($scholarships, $sort, $rankingCriteria);

        return $this->paginate(
            $scholarships,
            $filters,
            $databaseCount,
            $scholarships->count() - $databaseCount,
        );
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     */
    public function matchesCriteria(
        Scholarship $scholarship,
        array $filters,
        array $criteria,
        bool $allowMissing = false,
    ): bool
    {
        $countryTerms = ! empty($filters['country'])
            ? $this->parser->countryTermsFor($filters['country'])
            : ($criteria['country_terms'] ?? []);
        $nationalityTerms = ! empty($filters['nationality'])
            ? $this->parser->nationalityTermsFor($filters['nationality'])
            : ($criteria['nationality_terms'] ?? []);
        $degreeTerms = ! empty($filters['degree_level'])
            ? $this->parser->degreeTermsFor($filters['degree_level'])
            : ($criteria['degree_terms'] ?? []);
        $fieldTerms = ! empty($filters['academic_field'])
            ? $this->parser->academicFieldTermsFor($filters['academic_field'])
            : ($criteria['academic_field_terms'] ?? []);
        $fundingTerms = ! empty($filters['funding_type'])
            ? $this->parser->fundingTermsFor($filters['funding_type'])
            : ($criteria['funding_terms'] ?? []);

        if (
            ($countryTerms !== [] && (! $allowMissing || $this->hasEvidence($scholarship->country))
                && ! $this->containsAny($scholarship->country, $countryTerms))
            || ($degreeTerms !== [] && (! $allowMissing || $this->hasEvidence($scholarship->degree_levels))
                && ! $this->containsAny($scholarship->degree_levels, $degreeTerms))
            || ($fieldTerms !== [] && (! $allowMissing || $this->hasEvidence($scholarship->academic_fields))
                && ! $this->containsAny($scholarship->academic_fields, $fieldTerms))
        ) {
            return false;
        }

        if (
            $nationalityTerms !== []
            && (! $allowMissing || $this->hasEvidence($scholarship->eligible_nationalities))
        ) {
            $internationalTerms = config(
                'scholarship_search.international_nationality',
                ['International', 'International students', 'International applicants'],
            );

            if (
                ! $this->containsAny($scholarship->eligible_nationalities, $nationalityTerms)
                && ! $this->containsAny($scholarship->eligible_nationalities, $internationalTerms)
                && ! (
                    $this->isInternationalSearch($nationalityTerms)
                    && $this->hasMultipleEligibleCountries($scholarship->eligible_nationalities ?? [])
                )
            ) {
                return false;
            }
        }

        $fundingType = mb_strtolower((string) $scholarship->funding_type);

        if (($filters['funding_type'] ?? null) === 'stipend_only') {
            if (
                (! $allowMissing || $this->hasEvidence($fundingType))
                && ! str_contains($fundingType, 'stipend only')
                && ! str_contains($fundingType, 'stipend-only')
                && $fundingType !== 'stipend'
            ) {
                return false;
            }
        } elseif (
            $fundingTerms !== []
            && (! $allowMissing || $this->hasEvidence($fundingType))
            && ! $this->containsAny($fundingType, $fundingTerms)
        ) {
            return false;
        }

        $ieltsRequirement = $filters['ielts'] ?? $criteria['ielts_requirement'] ?? null;

        if (is_string($ieltsRequirement) && ! $this->matchesIeltsRequirement($scholarship, $ieltsRequirement)) {
            return false;
        }

        if (! $this->matchesDeadlineCriteria($scholarship, $filters, $criteria)) {
            return false;
        }

        $keywords = $criteria['keywords'] ?? [];

        if ($keywords !== []) {
            $searchText = mb_strtolower(implode(' ', array_merge(
                array_filter([
                    $scholarship->title,
                    $scholarship->organization,
                    $scholarship->description,
                    $scholarship->country,
                    $scholarship->funding_type,
                ], 'is_string'),
                $scholarship->degree_levels ?? [],
                $scholarship->eligible_nationalities ?? [],
                $scholarship->academic_fields ?? [],
                $scholarship->eligibility_requirements ?? [],
                $scholarship->benefits ?? [],
            )));

            if (! collect($keywords)->contains(
                fn (string $keyword): bool => str_contains($searchText, mb_strtolower($keyword)),
            )) {
                return false;
            }
        }

        return ! is_float($criteria['minimum_gpa'] ?? null)
            || $this->meetsGpaRequirement($scholarship, $criteria['minimum_gpa']);
    }

    private function hasEvidence(mixed $value): bool
    {
        if (is_string($value)) {
            return trim($value) !== '';
        }

        return is_array($value) && array_filter($value, 'is_string') !== [];
    }

    private function matchesIeltsRequirement(Scholarship $scholarship, string $requirement): bool
    {
        $text = mb_strtolower(implode(' ', $scholarship->eligibility_requirements ?? []));
        $notRequiredPhrases = [
            'without ielts',
            'no ielts',
            'ielts not required',
            'ielts is not required',
            'ielts waived',
            'ielts waiver',
            'ielts not necessary',
            'ielts is optional',
        ];

        if ($requirement === 'not_specified') {
            return ! str_contains($text, 'ielts');
        }

        if ($requirement === 'not_required') {
            return $this->containsAny($text, $notRequiredPhrases);
        }

        if ($requirement === 'required') {
            return $this->containsAny($text, [
                'ielts required',
                'required ielts',
                'must take ielts',
                'must submit ielts',
                'ielts score',
                'ielts certificate',
            ]) && ! $this->containsAny($text, $notRequiredPhrases);
        }

        return true;
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     */
    private function matchesDeadlineCriteria(Scholarship $scholarship, array $filters, array $criteria): bool
    {
        $deadline = $scholarship->application_deadline?->toDateString();
        $filter = $filters['deadline'] ?? null;

        if ($filter === 'open' && $scholarship->status !== 'active') {
            return false;
        }

        if ($filter === 'no_deadline' && $deadline !== null) {
            return false;
        }

        if (in_array($filter, ['7_days', '30_days', '90_days'], true)) {
            $days = (int) explode('_', $filter)[0];

            if ($deadline === null || $deadline > today()->addDays($days)->toDateString()) {
                return false;
            }
        }

        if ($deadline !== null && ! empty($criteria['deadline_before']) && $deadline > $criteria['deadline_before']) {
            return false;
        }

        if ($deadline !== null && ! empty($criteria['deadline_after']) && $deadline < $criteria['deadline_after']) {
            return false;
        }

        if (! empty($criteria['deadline_before']) && $deadline === null) {
            return false;
        }

        if (! empty($criteria['deadline_after']) && $deadline === null) {
            return false;
        }

        if (! empty($criteria['deadline_window_days'])) {
            if (
                $deadline === null
                || $deadline > today()->addDays($criteria['deadline_window_days'])->toDateString()
            ) {
                return false;
            }
        }

        return ($criteria['upcoming_deadline'] ?? false) !== true || $deadline !== null;
    }

    private function containsAny(mixed $value, array $terms): bool
    {
        $text = is_array($value)
            ? implode(' ', array_filter($value, 'is_string'))
            : (is_string($value) ? $value : '');
        $text = mb_strtolower($text);

        foreach ($terms as $term) {
            if (is_string($term) && str_contains($text, mb_strtolower($term))) {
                return true;
            }
        }

        return false;
    }

    private function isInternationalSearch(array $nationalityTerms): bool
    {
        foreach ($nationalityTerms as $term) {
            if (is_string($term) && strcasecmp($term, 'international') === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $eligibleNationalities
     */
    private function hasMultipleEligibleCountries(mixed $eligibleNationalities): bool
    {
        if (! is_array($eligibleNationalities)) {
            return false;
        }

        $aliases = [];

        foreach (config('scholarship_search.country_nationalities', []) as $country => $terms) {
            foreach (array_merge([$country], $terms) as $term) {
                $aliases[mb_strtolower(trim($term))] = $country;
            }
        }

        $countries = [];

        foreach ($eligibleNationalities as $nationality) {
            if (! is_string($nationality)) {
                continue;
            }

            $country = $aliases[mb_strtolower(trim($nationality))] ?? null;

            if (is_string($country)) {
                $countries[$country] = true;
            }
        }

        return count($countries) > 1;
    }

    public function sameOpportunity(Scholarship $left, Scholarship $right): bool
    {
        foreach (['source_url', 'official_application_url'] as $field) {
            $leftUrl = $this->normalizeUrl((string) $left->{$field});
            $rightUrl = $this->normalizeUrl((string) $right->{$field});

            if ($leftUrl !== '' && $leftUrl === $rightUrl) {
                return true;
            }
        }

        $leftTitle = $this->normalizeText($left->title);
        $rightTitle = $this->normalizeText($right->title);

        if ($leftTitle === '' || $leftTitle !== $rightTitle) {
            return false;
        }

        $leftOrganization = $this->normalizeText((string) $left->organization);
        $rightOrganization = $this->normalizeText((string) $right->organization);

        if ($leftOrganization !== '' && $leftOrganization === $rightOrganization) {
            $leftCountry = $this->normalizeText((string) $left->country);
            $rightCountry = $this->normalizeText((string) $right->country);

            return $leftCountry === '' || $rightCountry === '' || $leftCountry === $rightCountry;
        }

        return $leftOrganization === ''
            && $rightOrganization === ''
            && $this->normalizeText((string) $left->country) !== ''
            && $this->normalizeText((string) $left->country) === $this->normalizeText((string) $right->country);
    }

    private function normalizeText(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? ''));
    }

    private function normalizeUrl(string $url): string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return strtolower($parts['scheme']).'://'.strtolower($parts['host'])
            .rtrim($parts['path'] ?? '/', '/')
            .(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    private function whereAnyLike(Builder $builder, string $column, array $terms): void
    {
        foreach ($terms as $index => $term) {
            $method = $index === 0 ? 'where' : 'orWhere';
            $builder->{$method}($column, 'like', $this->likePattern($term));
        }
    }

    private function applyDeadlineFilters(Builder $query, array $filters, array $criteria): void
    {
        $deadline = $filters['deadline'] ?? null;

        if ($deadline === 'open') {
            $query->where('status', 'active');

            return;
        }

        if ($deadline === 'no_deadline') {
            $query->whereNull('application_deadline');

            return;
        }

        if (in_array($deadline, ['7_days', '30_days', '90_days'], true)) {
            $query->whereNotNull('application_deadline');
            $days = (int) explode('_', $deadline)[0];
            $query->whereDate('application_deadline', '<=', today()->addDays($days)->toDateString());

            return;
        }

        if ($deadline === 'all') {
            return;
        }

        if (! empty($criteria['deadline_before'])) {
            $query->whereDate('application_deadline', '<=', $criteria['deadline_before']);
        }

        if (! empty($criteria['deadline_after'])) {
            $query->whereDate('application_deadline', '>=', $criteria['deadline_after']);
        }

        if (! empty($criteria['deadline_window_days'])) {
            $query->whereNotNull('application_deadline')
                ->whereDate(
                    'application_deadline',
                    '<=',
                    today()->addDays($criteria['deadline_window_days'])->toDateString(),
                );
        }

        if (($criteria['upcoming_deadline'] ?? false) === true) {
            $query->whereNotNull('application_deadline');
        }
    }

    private function applyIeltsFilter(Builder $query, string $requirement): void
    {
        $notRequiredPhrases = [
            'without ielts',
            'no ielts',
            'ielts not required',
            'ielts is not required',
            'ielts waived',
            'ielts waiver',
            'ielts not necessary',
            'ielts is optional',
        ];

        if ($requirement === 'not_specified') {
            $query->where(function (Builder $builder): void {
                $builder->whereNull('eligibility_requirements')
                    ->orWhere('eligibility_requirements', 'not like', '%ielts%');
            });

            return;
        }

        if ($requirement === 'not_required') {
            $query->where(function (Builder $builder) use ($notRequiredPhrases): void {
                foreach ($notRequiredPhrases as $index => $phrase) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $builder->{$method}(
                        'eligibility_requirements',
                        'like',
                        $this->likePattern($phrase),
                    );
                }
            });

            return;
        }

        if ($requirement === 'required') {
            $query->where(function (Builder $builder): void {
                foreach ([
                    'ielts required',
                    'required ielts',
                    'must take ielts',
                    'must submit ielts',
                    'ielts score',
                    'ielts certificate',
                ] as $index => $phrase) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $builder->{$method}('eligibility_requirements', 'like', $this->likePattern($phrase));
                }
            });

            foreach ($notRequiredPhrases as $phrase) {
                $query->where(
                    'eligibility_requirements',
                    'not like',
                    $this->likePattern($phrase),
                );
            }
        }
    }

    private function meetsGpaRequirement(Scholarship $scholarship, float $studentGpa): bool
    {
        foreach ($scholarship->eligibility_requirements ?? [] as $requirement) {
            if (! is_string($requirement)) {
                continue;
            }

            if (preg_match(
                '/(?:minimum|required|at least|>=|greater than or equal to)\D{0,30}(\d{1,2}(?:\.\d{1,2})?)/i',
                $requirement,
                $matches,
            ) !== 1 && preg_match(
                '/(?:cgpa|gpa)\D{0,20}(\d{1,2}(?:\.\d{1,2})?)/i',
                $requirement,
                $matches,
            ) !== 1) {
                continue;
            }

            return (float) $matches[1] <= $studentGpa;
        }

        return true;
    }

    private function sortResults(Collection $scholarships, string $sort, array $criteria): Collection
    {
        if ($sort === 'newest') {
            return $scholarships->sortByDesc('created_at')->values();
        }

        if (in_array($sort, ['deadline_soonest', 'deadline_latest'], true)) {
            $direction = $sort === 'deadline_soonest' ? 1 : -1;

            return $scholarships->sort(function (Scholarship $left, Scholarship $right) use ($direction): int {
                $leftDeadline = $left->application_deadline?->toDateString();
                $rightDeadline = $right->application_deadline?->toDateString();

                if ($leftDeadline === null || $rightDeadline === null) {
                    return $leftDeadline === $rightDeadline ? 0 : ($leftDeadline === null ? 1 : -1);
                }

                return strcmp($leftDeadline, $rightDeadline) * $direction;
            })->values();
        }

        $queryHasTerms = ($criteria['keywords'] ?? []) !== []
            || ($criteria['country_terms'] ?? []) !== []
            || ($criteria['nationality_terms'] ?? []) !== []
            || ($criteria['degree_terms'] ?? []) !== []
            || ($criteria['academic_field_terms'] ?? []) !== []
            || ($criteria['funding_terms'] ?? []) !== [];

        if (! $queryHasTerms) {
            return $scholarships->sortByDesc('created_at')->values();
        }

        return $scholarships->sort(function (Scholarship $left, Scholarship $right) use ($criteria): int {
            $score = $this->relevanceScore($right, $criteria) <=> $this->relevanceScore($left, $criteria);

            if ($score !== 0) {
                return $score;
            }

            $leftDeadline = $left->application_deadline?->toDateString();
            $rightDeadline = $right->application_deadline?->toDateString();

            if ($leftDeadline === null || $rightDeadline === null) {
                return $leftDeadline === $rightDeadline ? 0 : ($leftDeadline === null ? 1 : -1);
            }

            return strcmp($leftDeadline, $rightDeadline);
        })->values();
    }

    private function relevanceScore(Scholarship $scholarship, array $criteria): int
    {
        $score = 0;
        $title = mb_strtolower($scholarship->title);
        $organization = mb_strtolower((string) $scholarship->organization);
        $fields = mb_strtolower(implode(' ', $scholarship->academic_fields ?? []));
        $otherText = mb_strtolower(implode(' ', array_filter([
            $scholarship->description,
            $scholarship->country,
            $scholarship->funding_type,
            implode(' ', $scholarship->eligible_nationalities ?? []),
            implode(' ', $scholarship->eligibility_requirements ?? []),
            implode(' ', $scholarship->benefits ?? []),
        ])));

        foreach ($criteria['keywords'] ?? [] as $keyword) {
            $keyword = mb_strtolower($keyword);
            $score += str_contains($title, $keyword) ? 10 : 0;
            $score += str_contains($fields, $keyword) ? 7 : 0;
            $score += str_contains($organization, $keyword) ? 5 : 0;
            $score += str_contains($otherText, $keyword) ? 3 : 0;
        }

        $score += $this->matchingTermScore($scholarship->country, $criteria['country_terms'] ?? [], 8);
        $score += $this->matchingTermScore(
            implode(' ', $scholarship->eligible_nationalities ?? []),
            $criteria['nationality_terms'] ?? [],
            8,
        );
        $score += $this->matchingTermScore(
            implode(' ', $scholarship->degree_levels ?? []),
            $criteria['degree_terms'] ?? [],
            7,
        );
        $score += $this->matchingTermScore(
            implode(' ', $scholarship->academic_fields ?? []),
            $criteria['academic_field_terms'] ?? [],
            7,
        );
        $score += $this->matchingTermScore(
            $scholarship->funding_type,
            $criteria['funding_terms'] ?? [],
            5,
        );

        return $score;
    }

    private function matchingTermScore(?string $value, array $terms, int $points): int
    {
        $value = mb_strtolower((string) $value);

        foreach ($terms as $term) {
            if (str_contains($value, mb_strtolower($term))) {
                return $points;
            }
        }

        return 0;
    }

    private function likePattern(string $value): string
    {
        return '%'.str_replace(['%', '_'], '', trim($value)).'%';
    }

    /**
     * @param Collection<int, Scholarship> $scholarships
     * @param array<string, mixed> $filters
     */
    private function paginate(
        Collection $scholarships,
        array $filters,
        int $databaseCount,
        int $liveCount,
    ): LengthAwarePaginator
    {
        $perPage = 12;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $items = $scholarships->slice(($page - 1) * $perPage, $perPage)->values();

        return (new LengthAwarePaginator(
            $items,
            $scholarships->count(),
            $perPage,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $filters,
                'database_count' => $databaseCount,
                'live_count' => $liveCount,
            ],
        ))->withQueryString();
    }
}
