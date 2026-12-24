<?php

namespace App\Services\Scholarships;

use App\Models\Scholarship;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class ScholarshipWebSearchService
{
    public function __construct(
        private readonly TavilyScholarshipSearch $tavily,
        private readonly ScholarshipSourcePolicy $sourcePolicy,
        private readonly TavilyScholarshipExtractor $extractor,
        private readonly ScholarshipSearchService $search,
    ) {}

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     * @return Collection<int, Scholarship>
     */
    public function search(array $filters, array $criteria): Collection
    {
        return $this->searchWithReport($filters, $criteria)['results'];
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     * @return array{
     *     results: Collection<int, Scholarship>,
     *     report: array<string, int>
     * }
     */
    public function searchWithReport(
        array $filters,
        array $criteria,
        ?string $correlationId = null,
    ): array {
        if (! $this->hasSearchIntent($filters)) {
            return [
                'results' => collect(),
                'report' => $this->emptyReport(),
            ];
        }

        $this->assertConfigured();
        $query = $this->providerQuery($filters);
        $tavily = $this->tavily->searchTargetedWithReport(
            $filters,
            $criteria,
            $correlationId,
            20,
        );
        $report = $this->emptyReport();
        $report['tavily_queries_executed'] = $tavily['queries_executed'];
        $report['tavily_results_returned'] = $tavily['tavily_results_returned'];

        $relevant = array_values(array_filter(
            $tavily['results'],
            fn (array $result): bool => $this->isLikelyRelevant($result),
        ));
        $report['relevance_rejected'] = count($tavily['results']) - count($relevant);

        $deduplicated = [];
        $seenUrls = [];

        foreach ($relevant as $result) {
            $normalizedUrl = $this->sourcePolicy->normalizeUrl($result['url']);

            if (isset($seenUrls[$normalizedUrl])) {
                $report['duplicates_skipped']++;

                continue;
            }

            $seenUrls[$normalizedUrl] = true;
            $deduplicated[] = $result;
        }

        usort($deduplicated, function (array $left, array $right): int {
            $officialOrder = (int) $this->sourcePolicy->isOfficialUrl($right['url'])
                <=> (int) $this->sourcePolicy->isOfficialUrl($left['url']);

            return $officialOrder !== 0
                ? $officialOrder
                : $right['score'] <=> $left['score'];
        });
        $selected = array_slice($deduplicated, 0, 20);
        $report['official_urls_selected'] = count(array_filter(
            $selected,
            fn (array $result): bool => $this->sourcePolicy->isOfficialUrl($result['url']),
        ));

        try {
            $extracted = $this->extractor->extract(
                array_column($selected, 'url'),
                $query,
            );
        } catch (ScholarshipDiscoveryException $exception) {
            $extracted = [];
            Log::warning('Tavily extraction failed; using search-result fallbacks.', [
                'reason' => $exception->getMessage(),
                'correlation_id' => $correlationId,
            ]);
        }

        $report['extraction_successful'] = count($extracted);
        $report['extraction_failed'] = count($selected) - count($extracted);
        $scholarships = collect();

        foreach ($selected as $result) {
            $normalizedUrl = $this->sourcePolicy->normalizeUrl($result['url']);
            $details = $extracted[$normalizedUrl] ?? [];
            $scholarship = (new Scholarship)->forceFill(
                $this->liveAttributes($result, $details),
            );
            $matchesQuery = $this->search->matchesCriteria(
                $scholarship,
                $filters,
                $criteria,
                true,
            );

            if (! $matchesQuery) {
                $report['query_matching_failures']++;

                continue;
            }

            $scholarships->push($scholarship);
            $report['query_matching_passes']++;
        }

        $report['final_live_results'] = $scholarships->count();

        return [
            'results' => $scholarships,
            'report' => $report,
        ];
    }

    /**
     * @param array{title: string, url: string, score: float, snippet?: string} $result
     * @param array<string, mixed> $details
     * @return array<string, mixed>
     */
    private function liveAttributes(array $result, array $details): array
    {
        $official = $this->sourcePolicy->isOfficialUrl($result['url']);
        $details = $this->detailsMatchResultTitle($result['title'], $details)
            ? $details
            : [];
        $title = $this->cleanTitle(
            is_string($details['title'] ?? null) && trim($details['title']) !== ''
                ? trim($details['title'])
                : $result['title'],
        );
        $snippet = is_string($result['snippet'] ?? null) ? trim($result['snippet']) : '';
        $description = is_string($details['description'] ?? null)
            && trim($details['description']) !== ''
            ? trim($details['description'])
            : ($snippet === '' ? null : $snippet);

        return [
            'title' => $title,
            'organization' => null,
            'country' => $this->resolveCountry(
                $details['country'] ?? null,
                $title,
                $snippet,
            ),
            'description' => $description,
            'degree_levels' => $details['degree_levels'] ?? null,
            'eligible_nationalities' => $details['eligible_nationalities'] ?? null,
            'academic_fields' => null,
            'eligibility_requirements' => $details['eligibility_requirements'] ?? null,
            'funding_type' => null,
            'benefits' => null,
            'application_opening_date' => null,
            'application_deadline' => $details['application_deadline'] ?? null,
            'official_application_url' => $details['official_application_url'] ?? null,
            'source_url' => $result['url'],
            'external_id_source' => null,
            'external_id' => null,
            'verification_status' => 'unverified',
            'last_verified_at' => null,
            'status' => 'pending_verification',
            'snippet' => $snippet === '' ? null : $snippet,
            'source_domain' => $this->sourcePolicy->hostFromUrl($result['url']),
            'source_status' => $official ? 'Official domain' : 'External source',
            'funding_amount' => $details['funding_amount'] ?? null,
            'extraction_status' => $details === [] ? 'search_result' : 'extracted',
        ];
    }

    /**
     * @param array{title: string, url: string, score: float, snippet?: string} $result
     */
    private function isLikelyRelevant(array $result): bool
    {
        if (trim($result['title']) === '') {
            return false;
        }

        $text = mb_strtolower(
            $result['title'].' '.$result['url'].' '.($result['snippet'] ?? ''),
        );
        $host = $this->sourcePolicy->hostFromUrl($result['url']);
        $official = $this->sourcePolicy->isOfficialUrl($result['url']);
        $title = trim($result['title']);

        if (
            preg_match(
                '/^(?:overview|degree level|admissions|course catalogue|study programme'
                    .'|study program|home)$/i',
                $title,
            ) === 1
        ) {
            return false;
        }

        if (
            $host !== null
            && (
                str_ends_with($host, '.youtube.com')
                || $host === 'youtu.be'
                || str_ends_with($host, '.facebook.com')
                || str_ends_with($host, '.instagram.com')
                || str_ends_with($host, '.tiktok.com')
                || str_ends_with($host, '.twitter.com')
                || $host === 'x.com'
                || str_ends_with($host, '.linkedin.com')
                || str_ends_with($host, '.pinterest.com')
                || str_ends_with($host, '.vimeo.com')
            )
        ) {
            return false;
        }

        if (
            ! $official
            && (
                str_contains($text, 'watch?v=')
                || str_contains($text, '/video/')
                || preg_match(
                    '/\b(?:top|best|latest|ultimate|complete)\b.*\b(?:scholarships?|funding)\b'
                        .'|\b(?:most prestigious|prestigious)\b.*\bscholarships?\b'
                        .'|\b\d+\s+(?:scholarships?|funding)\s+(?:to apply for|you should know)\b'
                        .'|\b\d+\s+(?:[\p{L}]+\s+){0,3}(?:scholarships?|funding)\b'
                        .'|\b(?:scholarship|funding)\s+(?:roundup|list|guide)\b'
                        .'|\b(?:guide|list|roundup|directory)\b.*\bscholarships?\b'
                        .'|\b(?:masters?|postgraduate|degree)\b.*\b(?:guide|list|roundup)\b'
                        .'|\bscholarships?\s+(?:in|for)\b'
                        .'|\b(?:which|what|do|does|can)\b.*\b(?:universities?|schools?|offers?|apply|before)\b'
                            .' .*\bscholarships?\b'
                        .'|\b(?:masters?|postgraduate|degree)\s+(?:programs?|programmes?)\b'
                            .'.*\bscholarships?\b/i',
                    $text,
                ) === 1
            )
        ) {
            return false;
        }

        if (
            preg_match(
                '/\b(?:scholarships?|funding)[\s\/_-]+(?:search|finder|directory|database|catalog(?:ue)?|index)\b'
                    .'|\b(?:browse|find|search)[\s\/_-]+(?:all[\s\/_-]+)?scholarships?\b/i',
                $text,
            ) === 1
        ) {
            return false;
        }

        if (
            ! $official
            && preg_match(
                '/\b(?:complete guide|guide to|list of|all\s+(?:masters?|postgraduate|international)'
                    .'|masters?\s+scholarships?\s+(?:in|for)|postgraduate\s+scholarships?\s+(?:in|for))\b/i',
                $text,
            ) === 1
        ) {
            return false;
        }

        return preg_match(
            '/\b(?:scholarships?|fellowships?|grants?|awards?|bursaries?|funding|financial aid)\b/i',
            $text,
        ) === 1;
    }

    private function resolveCountry(?string $extractedCountry, string $title, string $snippet): ?string
    {
        if (is_string($extractedCountry) && trim($extractedCountry) !== '') {
            return trim($extractedCountry);
        }

        foreach (config('scholarship_search.country_aliases', []) as $country => $aliases) {
            if (! is_string($country) || ! is_array($aliases)) {
                continue;
            }

            foreach (array_merge([$country], $aliases) as $alias) {
                if (
                    is_string($alias)
                    && preg_match(
                        '/(?<![\p{L}\p{N}])'.preg_quote($alias, '/').'(?![\p{L}\p{N}])/iu',
                        $title.' '.$snippet,
                    ) === 1
                ) {
                    return $country;
                }
            }
        }

        return null;
    }

    private function cleanTitle(string $title): string
    {
        return preg_replace(
            '/^\s*(?:\d+\s*[.)]|(?:\d{1,2}\s+-\s+))\s*/u',
            '',
            trim($title),
        ) ?? trim($title);
    }

    private function detailsMatchResultTitle(string $resultTitle, array $details): bool
    {
        $detailsTitle = $details['title'] ?? null;

        if (! is_string($detailsTitle) || trim($detailsTitle) === '') {
            return true;
        }

        $resultTitle = $this->cleanTitle($resultTitle);
        $detailsTitle = $this->cleanTitle($detailsTitle);

        if ($this->isGenericRoundupTitle($detailsTitle)) {
            return false;
        }

        $resultTokens = $this->specificTitleTokens($resultTitle);

        if ($resultTokens === []) {
            return true;
        }

        return array_intersect(
            $resultTokens,
            $this->specificTitleTokens($detailsTitle),
        ) !== [];
    }

    private function isGenericRoundupTitle(string $title): bool
    {
        return preg_match(
            '/\b(?:top|best|latest|ultimate|complete)\b.*\bscholarships?\b'
                .'|\b(?:guide|list|roundup)\b.*\b(?:masters?|postgraduate|degree|scholarships?)\b'
                .'|\b(?:masters?|postgraduate|degree|scholarships?)\b.*\b(?:guide|list|roundup)\b'
                .'|\bscholarships?\s+(?:in|for)\b'
                .'|\b\d+\s+(?:[\p{L}]+\s+){0,3}(?:scholarships?|funding)\b/i',
            $title,
        ) === 1;
    }

    /**
     * @return array<int, string>
     */
    private function specificTitleTokens(string $title): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($title), $matches);
        $generic = [
            'a', 'an', 'and', 'for', 'in', 'of', 'the', 'to', 'with', 'uk',
            'masters', 'master', 'degree', 'scholarship', 'scholarships', 'funding',
            'fully', 'funded', 'international', 'students', 'student',
        ];

        return array_values(array_unique(array_filter(
            $matches[0] ?? [],
            fn (string $token): bool => mb_strlen($token) > 2 && ! in_array($token, $generic, true),
        )));
    }

    /**
     * @return array<string, int>
     */
    private function emptyReport(): array
    {
        return [
            'tavily_queries_executed' => 0,
            'tavily_results_returned' => 0,
            'relevance_rejected' => 0,
            'official_urls_selected' => 0,
            'extraction_successful' => 0,
            'extraction_failed' => 0,
            'query_matching_passes' => 0,
            'query_matching_failures' => 0,
            'duplicates_skipped' => 0,
            'final_live_results' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function hasSearchIntent(array $filters): bool
    {
        if (trim((string) ($filters['q'] ?? '')) !== '') {
            return true;
        }

        foreach (['country', 'degree_level', 'funding_type', 'academic_field', 'nationality', 'ielts'] as $filter) {
            if (filled($filters[$filter] ?? null)) {
                return true;
            }
        }

        return filled($filters['deadline'] ?? null) && $filters['deadline'] !== 'all';
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function providerQuery(array $filters): string
    {
        $options = config('scholarship_search');
        $parts = [];
        $query = trim((string) ($filters['q'] ?? ''));

        if ($query !== '') {
            $parts[] = $query;
        }

        if (filled($filters['country'] ?? null)) {
            $parts[] = 'scholarships in '.$filters['country'];
        }

        if (filled($filters['degree_level'] ?? null)) {
            $label = $options['degree_levels'][$filters['degree_level']]['label'] ?? $filters['degree_level'];
            $parts[] = $label.' scholarships';
        }

        if (filled($filters['funding_type'] ?? null)) {
            $label = $options['funding_types'][$filters['funding_type']]['label'] ?? $filters['funding_type'];
            $parts[] = $label.' scholarships';
        }

        if (filled($filters['academic_field'] ?? null)) {
            $parts[] = $filters['academic_field'].' scholarships';
        }

        if (filled($filters['nationality'] ?? null)) {
            $nationality = $filters['nationality'];
            $parts[] = strcasecmp($nationality, 'International') === 0
                ? 'scholarships for international students'
                : 'scholarships for '.$nationality.' students';
        }

        if (
            filled($filters['deadline'] ?? null)
            && $filters['deadline'] !== 'all'
        ) {
            $label = $options['deadline_filters'][$filters['deadline']] ?? $filters['deadline'];
            $parts[] = 'scholarships '.$label;
        }

        if (filled($filters['ielts'] ?? null)) {
            $label = $options['ielts_filters'][$filters['ielts']] ?? $filters['ielts'];
            $parts[] = 'scholarships with '.$label;
        }

        return implode(' ', array_values(array_unique($parts)));
    }

    private function assertConfigured(): void
    {
        if (! is_string(config('services.tavily.key')) || trim(config('services.tavily.key')) === '') {
            throw new ScholarshipDiscoveryException(
                'Live scholarship search is not configured. Set: TAVILY_API_KEY.'
            );
        }
    }
}
