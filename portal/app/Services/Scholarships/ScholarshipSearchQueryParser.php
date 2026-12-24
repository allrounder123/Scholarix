<?php

namespace App\Services\Scholarships;

class ScholarshipSearchQueryParser
{
    private const STOP_WORDS = [
        'a', 'an', 'and', 'are', 'for', 'in', 'is', 'of', 'on', 'or', 'the', 'to', 'with',
        'scholarship', 'scholarships', 'opportunity', 'opportunities', 'student', 'students',
        'degree', 'level', 'funded', 'funding', 'fully', 'partially', 'partial', 'full',
        'without', 'no', 'not', 'required', 'requirement', 'requirements', 'deadline',
        'deadlines', 'upcoming', 'within', 'days', 'day', 'before', 'after', 'by', 'until',
        'next', 'closing', 'closed', 'close', 'gpa', 'cgpa', 'ielts', 'minimum', 'me', 'my',
        'does', 'find', 'looking', 'pursuing', 'require', 'requires', 'requiring', 'specified', 'stated',
        'studies', 'there', 'want',
        'waiver', 'waived', 'necessary', 'optional', 'must', 'take', 'submit',
    ];

    /**
     * @return array{
     *     country_terms: array<int, string>,
     *     nationality_terms: array<int, string>,
     *     degree_levels: array<int, string>,
     *     degree_terms: array<int, string>,
     *     academic_fields: array<int, string>,
     *     academic_field_terms: array<int, string>,
     *     funding_types: array<int, string>,
     *     funding_terms: array<int, string>,
     *     deadline_before: ?string,
     *     deadline_after: ?string,
     *     deadline_window_days: ?int,
     *     upcoming_deadline: bool,
     *     ielts_requirement: ?string,
     *     minimum_gpa: ?float,
     *     keywords: array<int, string>
     * }
     */
    public function parse(string $query): array
    {
        $countryMatches = $this->matches($query, $this->countryDictionary(), false);
        $nationalityMatches = $this->nationalityMatches($query);
        $degreeMatches = $this->matches($query, $this->degreeDictionary(), true);

        if (
            isset($degreeMatches['masters'])
            && preg_match('/\b(?:postgraduate|post[\s-]graduate|graduate\s+studies)\b/i', $query) !== 1
        ) {
            unset($degreeMatches['postgraduate']);
        }

        $fieldMatches = $this->matches(
            $query,
            config('scholarship_search.academic_fields', []),
            true,
        );
        $fundingMatches = $this->matches($query, $this->fundingDictionary(), true);

        $matchedAliases = array_merge(
            ...array_map(
                fn (array $matches): array => array_merge(
                    array_keys($matches),
                    ...array_values($matches),
                ),
                [$countryMatches, $nationalityMatches, $degreeMatches, $fieldMatches, $fundingMatches],
            ),
        );

        $excludedWords = array_fill_keys(self::STOP_WORDS, true);

        foreach ($matchedAliases as $alias) {
            $normalizedAlias = trim(mb_strtolower($alias), '.-');

            if ($normalizedAlias !== '') {
                $excludedWords[$normalizedAlias] = true;
            }

            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($alias)) ?: [] as $word) {
                if ($word !== '') {
                    $excludedWords[$word] = true;
                }
            }
        }

        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}.-]*/u', mb_strtolower($query), $tokens);
        $keywords = array_values(array_unique(array_filter(
            array_map(fn (string $token): string => trim($token, '.-'), $tokens[0] ?? []),
            fn (string $token): bool => mb_strlen($token) > 2
                && ! is_numeric($token)
                && preg_match('/^\d{4}-\d{2}-\d{2}$/', $token) !== 1
                && ! isset($excludedWords[$token]),
        )));
        $keywords = $this->expandKeywordSynonyms($keywords);

        return [
            'country_terms' => $this->terms($countryMatches),
            'nationality_terms' => $this->terms($nationalityMatches),
            'degree_levels' => array_keys($degreeMatches),
            'degree_terms' => $this->terms($degreeMatches),
            'academic_fields' => array_keys($fieldMatches),
            'academic_field_terms' => $this->terms($fieldMatches),
            'funding_types' => array_keys($fundingMatches),
            'funding_terms' => $this->terms($fundingMatches),
            'deadline_before' => $this->queryDate($query, 'before|by|until'),
            'deadline_after' => $this->queryDate($query, 'after|from'),
            'deadline_window_days' => $this->deadlineWindow($query),
            'upcoming_deadline' => preg_match('/\b(upcoming|approaching)\s+deadlines?\b/i', $query) === 1,
            'ielts_requirement' => $this->ieltsRequirement($query),
            'minimum_gpa' => $this->minimumGpa($query),
            'keywords' => $keywords,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function degreeTermsFor(string $level): array
    {
        return $this->degreeDictionary()[$level] ?? [$level];
    }

    /**
     * @return array<int, string>
     */
    public function countryTermsFor(string $country): array
    {
        return $this->terms($this->matches($country, $this->countryDictionary(), false)) ?: [$country];
    }

    public function countryFor(string $query): ?string
    {
        $matches = $this->matches($query, $this->countryDictionary(), false);

        return array_key_first($matches);
    }

    /**
     * @return array<int, string>
     */
    public function nationalityTermsFor(string $nationality): array
    {
        $nationality = trim($nationality);

        if (strcasecmp($nationality, 'International') === 0) {
            return ['international'];
        }

        foreach (config('scholarship_search.country_nationalities', []) as $country => $terms) {
            if (
                strcasecmp($country, $nationality) === 0
                || collect($terms)->contains(
                    fn (string $term): bool => strcasecmp($term, $nationality) === 0,
                )
            ) {
                return array_values(array_unique(array_merge([$country], $terms)));
            }
        }

        return [$nationality];
    }

    /**
     * @return array<int, string>
     */
    public function academicFieldTermsFor(string $field): array
    {
        return $this->terms($this->matches(
            $field,
            config('scholarship_search.academic_fields', []),
            false,
        )) ?: [$field];
    }

    /**
     * @return array<int, string>
     */
    public function fundingTermsFor(string $fundingType): array
    {
        return $this->fundingDictionary()[$fundingType] ?? [$fundingType];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function countryDictionary(): array
    {
        $aliases = config('scholarship_search.country_aliases', []);
        $countries = [];

        foreach (array_keys(config('scholarship_search.country_nationalities', [])) as $country) {
            $countries[$country] = array_values(array_unique(array_merge(
                [$country],
                $aliases[$country] ?? [],
            )));
        }

        return $countries;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function nationalityDictionary(): array
    {
        $nationalities = [];

        foreach (config('scholarship_search.country_nationalities', []) as $terms) {
            if ($terms !== []) {
                $nationalities[$terms[0]] = $terms;
            }
        }

        return $nationalities;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function degreeDictionary(): array
    {
        return collect(config('scholarship_search.degree_levels', []))
            ->map(fn (array $option): array => $option['terms'] ?? [])
            ->all();
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function fundingDictionary(): array
    {
        return collect(config('scholarship_search.funding_types', []))
            ->map(fn (array $option): array => $option['terms'] ?? [])
            ->all();
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function nationalityMatches(string $query): array
    {
        $matches = $this->matches($query, $this->nationalityDictionary(), false);
        $countryNationalities = config('scholarship_search.country_nationalities', []);

        foreach ($matches as $nationality => $aliases) {
            foreach ($countryNationalities as $country => $terms) {
                if (array_intersect($aliases, $terms) !== []) {
                    $matches[$nationality] = array_values(array_unique(array_merge($aliases, [$country])));
                    break;
                }
            }
        }

        $internationalTerms = config(
            'scholarship_search.international_nationality',
            ['International', 'International students', 'International applicants'],
        );
        $internationalTerms = array_filter(
            $internationalTerms,
            fn (string $term): bool => str_contains($term, ' '),
        );

        if (
            $matches === []
            && preg_match(
                '/\b(?:'.implode('|', array_map(
                    fn (string $term): string => preg_quote($term, '/'),
                    $internationalTerms,
                )).')\b/i',
                $query,
            ) === 1
        ) {
            return ['International' => ['international']];
        }

        return $matches;
    }

    private function ieltsRequirement(string $query): ?string
    {
        if (preg_match(
            '/\b(without\s+ielts|no\s+ielts|ielts\s+(?:is\s+)?not\s+required|ielts\s+waiver'
                .'|ielts\s+not\s+(?:specified|stated)|does\s+not\s+require\s+ielts'
                .'|no\s+ielts\s+requirement|ielts\s+is\s+optional)\b/i',
            $query,
        ) === 1) {
            return preg_match('/\bielts\s+not\s+(?:specified|stated)\b/i', $query) === 1
                ? 'not_specified'
                : 'not_required';
        }

        if (preg_match(
            '/\b(?:ielts\s+required|required\s+ielts|must\s+take\s+ielts'
                .'|with\s+an?\s+ielts\s+requirements?|with\s+ielts\s+requirements?'
                .'|ielts\s+(?:is\s+)?required\s+for\s+admission)\b/i',
            $query,
        ) === 1) {
            return 'required';
        }

        return null;
    }

    /**
     * @param array<int, string> $keywords
     * @return array<int, string>
     */
    private function expandKeywordSynonyms(array $keywords): array
    {
        $synonyms = [
            'female' => ['female', 'woman', 'women'],
            'woman' => ['female', 'woman', 'women'],
            'women' => ['female', 'woman', 'women'],
        ];

        foreach ($keywords as $keyword) {
            if (isset($synonyms[$keyword])) {
                $keywords = array_merge($keywords, $synonyms[$keyword]);
            }
        }

        return array_values(array_unique($keywords));
    }

    /**
     * @param array<string, array<int, string>> $dictionary
     * @return array<string, array<int, string>>
     */
    private function matches(string $query, array $dictionary, bool $multiple): array
    {
        uasort($dictionary, fn (array $left, array $right): int => strlen($right[0]) <=> strlen($left[0]));
        $matches = [];

        foreach ($dictionary as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($alias, '/').'(?![\p{L}\p{N}])/iu';

                if (preg_match($pattern, $query) === 1) {
                    $matches[$canonical] = $aliases;
                    break;
                }
            }

            if (! $multiple && $matches !== []) {
                break;
            }
        }

        return $matches;
    }

    /**
     * @param array<string, array<int, string>> $matches
     * @return array<int, string>
     */
    private function terms(array $matches): array
    {
        return array_values(array_unique(array_merge(
            array_keys($matches),
            ...array_values($matches),
        )));
    }

    private function queryDate(string $query, string $operators): ?string
    {
        if (
            preg_match('/\b(?:deadline\s+)?(?:'.$operators.')\s+(\d{4}-\d{2}-\d{2})\b/i', $query, $matches) !== 1
        ) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $matches[1]));

        return checkdate($month, $day, $year) ? $matches[1] : null;
    }

    private function deadlineWindow(string $query): ?int
    {
        if (preg_match('/\b(?:within|next)\s+(\d{1,3})\s+days?\b/i', $query, $matches) !== 1) {
            return null;
        }

        return min(365, max(1, (int) $matches[1]));
    }

    private function minimumGpa(string $query): ?float
    {
        if (preg_match('/\b(\d{1,2}(?:\.\d{1,2})?)\s*(?:cgpa|gpa)\b/i', $query, $matches) === 1) {
            return (float) $matches[1];
        }

        if (preg_match('/\b(?:cgpa|gpa)\s*(?:of|is|:)?\s*(\d{1,2}(?:\.\d{1,2})?)/i', $query, $matches) === 1) {
            return (float) $matches[1];
        }

        return null;
    }
}
