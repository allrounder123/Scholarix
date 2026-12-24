<?php

namespace App\Services\Scholarships;

use App\Models\Scholarship;
use App\Models\User;
use Illuminate\Support\Collection;

class ScholarshipRecommendationService
{
    private const UNIVERSAL_NATIONALITY_TERMS = [
        'all nationalities',
        'international',
        'international students',
        'any nationality',
        'worldwide',
        'all countries',
    ];

    public function __construct(
        private readonly ScholarshipSearchQueryParser $parser,
    ) {}

    /**
     * @return Collection<int, Scholarship>
     */
    public function recommendFor(User $student, int $limit = 3): Collection
    {
        $preferredDegreeLevels = $this->preferredDegreeLevels($student);

        if (
            blank($student->nationality)
            && $preferredDegreeLevels === []
            && blank($student->academic_field)
            && blank($student->specific_degree)
            && ($student->country_preferences ?? []) === []
            && $student->cgpa === null
            && ($student->preferred_funding_types ?? []) === []
            && blank($student->language_test_status)
        ) {
            return collect();
        }

        $candidates = Scholarship::query()->publiclyAvailable()->get();

        $ranked = [];

        foreach ($candidates as $scholarship) {
            $reasons = [];
            $score = $this->matchScore($student, $scholarship, $preferredDegreeLevels, $reasons);

            if ($score !== null && $score > 0) {
                $ranked[] = [
                    'scholarship' => $scholarship,
                    'score' => $score,
                    'reasons' => $reasons,
                ];
            }
        }

        usort($ranked, function (array $left, array $right): int {
            $scoreOrder = $right['score'] <=> $left['score'];

            if ($scoreOrder !== 0) {
                return $scoreOrder;
            }

            return ($right['scholarship']->last_verified_at?->timestamp ?? 0)
                <=> ($left['scholarship']->last_verified_at?->timestamp ?? 0);
        });

        return collect($ranked)
            ->take(max(0, $limit))
            ->map(function (array $match): Scholarship {
                $scholarship = $match['scholarship'];
                $scholarship->setAttribute('recommendation_reason', implode(' ', $match['reasons']));

                return $scholarship;
            })
            ->values();
    }

    /**
     * @param array<int, string> $preferredDegreeLevels
     * @param array<int, string> $reasons
     */
    private function matchScore(
        User $student,
        Scholarship $scholarship,
        array $preferredDegreeLevels,
        array &$reasons,
    ): ?int {
        $score = 0;

        if (filled($student->nationality)) {
            $eligibleNationalities = $scholarship->eligible_nationalities ?? [];

            if ($eligibleNationalities !== []) {
                $nationalityTerms = $this->parser->nationalityTermsFor($student->nationality);
                $matches = $this->matchesAny($eligibleNationalities, $nationalityTerms);
                $isUniversal = $this->matchesAny(
                    $eligibleNationalities,
                    self::UNIVERSAL_NATIONALITY_TERMS,
                );

                if (! $matches && ! $isUniversal) {
                    return null;
                }

                $score += $matches ? 5 : 1;
                $reasons[] = $matches
                    ? 'Your nationality is listed as eligible.'
                    : 'The source lists this opportunity as open to all nationalities.';
            }
        }

        if ($preferredDegreeLevels !== [] && ($scholarship->degree_levels ?? []) !== []) {
            $degreeTerms = [];

            foreach ($preferredDegreeLevels as $degreeLevel) {
                $degreeTerms = array_merge($degreeTerms, $this->parser->degreeTermsFor($degreeLevel));
            }

            if (! $this->matchesAny($scholarship->degree_levels, $degreeTerms)) {
                return null;
            }

            $score += 4;
            $reasons[] = 'The listed degree level matches one of your preferences.';
        }

        if (filled($student->education_level) && $student->education_level !== 'other') {
            $educationTerms = config(
                'scholarship_search.degree_levels.'.$student->education_level.'.terms',
                [],
            );
            $requirements = $scholarship->eligibility_requirements ?? [];

            if ($educationTerms !== [] && $this->matchesAny($requirements, $educationTerms)) {
                $score++;
                $reasons[] = 'The source eligibility details mention your current education level.';
            }
        }

        if (filled($student->academic_field) && ($scholarship->academic_fields ?? []) !== []) {
            $fieldTerms = $this->parser->academicFieldTermsFor($student->academic_field);

            if (! $this->matchesAny($scholarship->academic_fields, $fieldTerms)) {
                return null;
            }

            $score += 3;
            $reasons[] = 'The listed academic field matches your profile.';
        } elseif (
            filled($student->specific_degree)
            && ($scholarship->academic_fields ?? []) !== []
            && $this->specificDegreeMatches($student->specific_degree, $scholarship->academic_fields)
        ) {
            $score += 2;
            $reasons[] = 'Your specific degree aligns with the listed academic fields.';
        }

        if (($student->country_preferences ?? []) !== [] && filled($scholarship->country)) {
            foreach ($student->country_preferences as $country) {
                $countryTerms = $this->parser->countryTermsFor($country);

                if ($this->matchesAny([$scholarship->country], $countryTerms)) {
                    $score += 3;
                    $reasons[] = 'The study country matches one of your preferences.';
                    break;
                }
            }
        }

        if (($student->preferred_funding_types ?? []) !== [] && filled($scholarship->funding_type)) {
            foreach ($student->preferred_funding_types as $fundingType) {
                $fundingTerms = $this->parser->fundingTermsFor($fundingType);

                if ($this->matchesAny([$scholarship->funding_type], $fundingTerms)) {
                    $score += 2;
                    $reasons[] = 'The funding type matches one of your preferences.';
                    break;
                }
            }
        }

        if ($student->cgpa !== null) {
            $minimumCgpa = $this->minimumCgpa($scholarship);

            if ($minimumCgpa !== null) {
                if ((float) $student->cgpa < $minimumCgpa) {
                    return null;
                }

                $score += 2;
                $reasons[] = 'Your CGPA meets the minimum stated in the source.';
            }
        }

        [$languageMismatch, $languageRequirementMatches] = $this->languageTestMatch(
            $student,
            $scholarship,
        );

        if ($languageMismatch) {
            return null;
        }

        if ($languageRequirementMatches) {
            $score++;
            $reasons[] = 'Your profile records the stated language test as taken.';
        }

        return $score;
    }

    /**
     * @return array<int, string>
     */
    private function preferredDegreeLevels(User $student): array
    {
        $preferred = $student->preferred_degree_levels ?? [];

        if ($preferred === [] && filled($student->degree_level)) {
            $preferred = [$student->degree_level];
        }

        return $preferred;
    }

    /**
     * @param array<int, string> $academicFields
     */
    private function specificDegreeMatches(string $specificDegree, array $academicFields): bool
    {
        $degree = $this->normalize($specificDegree);

        foreach ($academicFields as $field) {
            $normalizedField = $this->normalize($field);

            if (
                $normalizedField !== ''
                && str_contains(' '.$degree.' ', ' '.$normalizedField.' ')
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{bool, bool} [explicit mismatch, required test recorded as taken]
     */
    private function languageTestMatch(User $student, Scholarship $scholarship): array
    {
        $test = $student->language_test;
        $status = $student->language_test_status;
        $testAliases = [
            'ielts' => 'IELTS',
            'toefl' => 'TOEFL',
            'duolingo' => 'Duolingo',
        ];

        if (! isset($testAliases[$test]) || ! in_array($status, ['not_taken', 'taken'], true)) {
            return [false, false];
        }

        $testName = $testAliases[$test];
        $requirements = array_filter(
            $scholarship->eligibility_requirements ?? [],
            fn (mixed $requirement): bool => is_string($requirement),
        );
        $required = false;

        foreach ($requirements as $requirement) {
            if (preg_match('/\b'.preg_quote($testName, '/').'\b/i', $requirement) !== 1) {
                continue;
            }

            if (preg_match(
                '/(?:\bwithout\b|\bnot\s+(?:required|necessary|mandatory|needed|specified)\b'
                    . '|\bwaiv(?:er|ed)\b|\boptional\b).{0,35}\b'
                    .preg_quote($testName, '/')
                    .'|(?:\b'.preg_quote($testName, '/')
                    .'\b.{0,35}\b(?:not\s+(?:required|necessary|mandatory|needed)|waived|optional)\b)/i',
                $requirement,
            ) === 1) {
                continue;
            }

            if (preg_match('/\b(required|must|minimum|at least|score|band|certificate)\b/i', $requirement) !== 1) {
                continue;
            }

            $otherTests = array_diff(array_values($testAliases), [$testName]);
            $hasAlternative = false;

            foreach ($otherTests as $otherTest) {
                if (
                    preg_match(
                        '/\b(?:or|either|alternative)\b.{0,40}\b'.preg_quote($otherTest, '/').'\b/i',
                        $requirement,
                    ) === 1
                    || preg_match(
                        '/\b'.preg_quote($otherTest, '/').'\b.{0,40}\b(?:or|alternative)\b/i',
                        $requirement,
                    ) === 1
                ) {
                    $hasAlternative = true;
                    break;
                }
            }

            if (! $hasAlternative) {
                $required = true;
                break;
            }
        }

        return [
            $required && $status === 'not_taken',
            $required && $status === 'taken',
        ];
    }

    /**
     * @param array<int, mixed> $values
     * @param array<int, string> $terms
     */
    private function matchesAny(array $values, array $terms): bool
    {
        $normalizedTerms = array_filter(array_map($this->normalize(...), $terms));

        foreach ($values as $value) {
            if (! is_string($value)) {
                continue;
            }

            $normalizedValue = $this->normalize($value);

            foreach ($normalizedTerms as $term) {
                if (
                    $normalizedValue === $term
                    || str_contains(' '.$normalizedValue.' ', ' '.$term.' ')
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    private function normalize(string $value): string
    {
        $normalized = preg_replace(
            '/[^\p{L}\p{N}]+/u',
            ' ',
            mb_strtolower(trim($value)),
        );

        return trim($normalized ?? '');
    }

    private function minimumCgpa(Scholarship $scholarship): ?float
    {
        foreach ($scholarship->eligibility_requirements ?? [] as $requirement) {
            if (! is_string($requirement)) {
                continue;
            }

            if (preg_match(
                '/(?:minimum|required|at least|>=)\D{0,20}(?:cgpa|gpa)\D{0,10}(\d{1,2}(?:\.\d{1,2})?)/i',
                $requirement,
                $matches,
            ) !== 1 && preg_match(
                '/(?:cgpa|gpa)\D{0,20}(?:minimum|required|at least|of|is|:|>=)?\D{0,10}(\d{1,2}(?:\.\d{1,2})?)/i',
                $requirement,
                $matches,
            ) !== 1 && preg_match(
                '/(\d{1,2}(?:\.\d{1,2})?)\s*(?:\/\s*4(?:\.0+)?)?\s*(?:cgpa|gpa)\b/i',
                $requirement,
                $matches,
            ) !== 1) {
                continue;
            }

            $minimum = (float) $matches[1];

            return $minimum <= 4.0 ? $minimum : null;
        }

        return null;
    }
}
