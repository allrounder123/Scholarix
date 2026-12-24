<?php

namespace App\Services\Scholarships;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TavilyScholarshipSearch
{
    public function __construct(
        private readonly ScholarshipSourcePolicy $sourcePolicy,
    ) {}

    /**
     * @return array<int, array{title: string, url: string, score: float, snippet: string}>
     */
    public function search(
        string $query,
        array $includeDomains = [],
        ?int $maxResults = null,
    ): array
    {
        $key = config('services.tavily.key');

        if (! is_string($key) || trim($key) === '') {
            throw new ScholarshipDiscoveryException('TAVILY_API_KEY is not configured.');
        }

        $maxResults ??= (int) config('scholarship_discovery.max_results');
        $maxResults = max(0, min(20, $maxResults));
        $payload = [
            'api_key' => $key,
            'query' => $query,
            'topic' => 'general',
            'search_depth' => 'basic',
            'max_results' => $maxResults,
            'include_answer' => false,
            'include_raw_content' => false,
        ];

        if ($includeDomains !== []) {
            $payload['include_domains'] = array_values(array_unique($includeDomains));
        }

        $response = null;
        $lastConnectionException = null;

        for ($attempt = 0; $attempt <= 1; $attempt++) {
            try {
                $response = Http::acceptJson()
                    ->asJson()
                    ->timeout(config('scholarship_discovery.timeout'))
                    ->post('https://api.tavily.com/search', $payload);
            } catch (ConnectionException $exception) {
                $lastConnectionException = $exception;

                if ($attempt === 0) {
                    usleep(250_000);

                    continue;
                }

                break;
            }

            if (
                $attempt === 0
                && in_array($response->status(), [429, 503], true)
            ) {
                usleep(250_000);

                continue;
            }

            break;
        }

        if ($response === null) {
            throw new ScholarshipDiscoveryException(
                'Tavily search could not be reached.',
                previous: $lastConnectionException,
            );
        }

        if ($response->status() === 429) {
            $retryAfter = $response->header('Retry-After');
            $message = 'Tavily rate limit reached.';

            if ($retryAfter !== null) {
                $message .= ' Retry after '.$retryAfter.' seconds.';
            }

            throw new ScholarshipDiscoveryException($message);
        }

        if (! $response->successful()) {
            throw new ScholarshipDiscoveryException(
                'Tavily search failed with HTTP '.$response->status().'.'
            );
        }

        $results = $response->json('results');

        if (! is_array($results)) {
            throw new ScholarshipDiscoveryException('Tavily returned an invalid search response.');
        }

        $results = array_values(array_filter(array_map(
            function (array $result): ?array {
                $url = $result['url'] ?? null;

                if (! is_string($url) || ! $this->sourcePolicy->isPublicHttpsUrl($url)) {
                    return null;
                }

                return [
                    'title' => is_string($result['title'] ?? null) ? $result['title'] : '',
                    'url' => $url,
                    'score' => is_numeric($result['score'] ?? null) ? (float) $result['score'] : 0.0,
                    'snippet' => is_string($result['content'] ?? null)
                        ? trim($result['content'])
                        : '',
                ];
            },
            array_filter($results, 'is_array'),
        )));

        usort($results, function (array $left, array $right): int {
            $officialOrder = (int) $this->sourcePolicy->isOfficialUrl($right['url'])
                <=> (int) $this->sourcePolicy->isOfficialUrl($left['url']);

            return $officialOrder !== 0
                ? $officialOrder
                : $right['score'] <=> $left['score'];
        });

        return $results;
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     * @return array<int, array{title: string, url: string, score: float, snippet: string}>
     */
    public function searchTargeted(array $filters, array $criteria): array
    {
        return $this->searchTargetedWithReport($filters, $criteria)['results'];
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     * @return array{
     *     results: array<int, array{title: string, url: string, score: float, snippet: string}>,
     *     queries_executed: int,
     *     tavily_results_returned: int
     * }
     */
    public function searchTargetedWithReport(
        array $filters,
        array $criteria,
        ?string $correlationId = null,
        ?int $maxResults = null,
    ): array
    {
        $maxResults ??= (int) config('scholarship_discovery.max_results');
        $maxResults = max(0, min(20, $maxResults));
        $queries = $this->targetedQueries($filters, $criteria);
        $results = [];
        $seenUrls = [];
        $failures = [];
        $queriesExecuted = 0;
        $tavilyResultsReturned = 0;

        foreach ($queries as $query) {
            $queriesExecuted++;

            try {
                $queryResults = $this->search($query, [], $maxResults);
                $tavilyResultsReturned += count($queryResults);

                foreach ($queryResults as $result) {
                    $normalizedUrl = $this->sourcePolicy->normalizeUrl($result['url']);

                    if (isset($seenUrls[$normalizedUrl])) {
                        continue;
                    }

                    $seenUrls[$normalizedUrl] = true;
                    $results[] = $result;
                }
            } catch (ScholarshipDiscoveryException $exception) {
                $failures[] = $exception;
                Log::warning('Targeted Tavily query failed; continuing with other queries.', [
                    'query' => $query,
                    'message' => $exception->getMessage(),
                    'correlation_id' => $correlationId,
                ]);
            }
        }

        if ($results === [] && $failures !== []) {
            throw $failures[0];
        }

        usort($results, function (array $left, array $right): int {
            $officialOrder = (int) $this->sourcePolicy->isOfficialUrl($right['url'])
                <=> (int) $this->sourcePolicy->isOfficialUrl($left['url']);

            return $officialOrder !== 0
                ? $officialOrder
                : $right['score'] <=> $left['score'];
        });

        return [
            'results' => array_slice($results, 0, $maxResults),
            'queries_executed' => $queriesExecuted,
            'tavily_results_returned' => $tavilyResultsReturned,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     * @return array<int, string>
     */
    public function targetedQueries(array $filters, array $criteria): array
    {
        $parts = [];
        $query = trim((string) ($filters['q'] ?? ''));

        if ($query !== '') {
            $parts[] = $query;
        }

        $country = $filters['country'] ?? ($criteria['country_terms'][0] ?? null);
        $degree = $filters['degree_level'] ?? ($criteria['degree_levels'][0] ?? null);
        $funding = $filters['funding_type'] ?? ($criteria['funding_types'][0] ?? null);
        $nationality = $filters['nationality'] ?? ($criteria['nationality_terms'][0] ?? null);
        $field = $filters['academic_field'] ?? ($criteria['academic_fields'][0] ?? null);

        if (is_string($country) && trim($country) !== '') {
            $parts[] = 'in '.$country;
        }

        if (is_string($degree) && trim($degree) !== '') {
            $label = config('scholarship_search.degree_levels.'.$degree.'.label', $degree);
            $parts[] = $label.' scholarships';
        }

        if (is_string($funding) && trim($funding) !== '') {
            $label = config('scholarship_search.funding_types.'.$funding.'.label', $funding);
            $parts[] = $label.' scholarships';
        }

        if (is_string($nationality) && trim($nationality) !== '') {
            $parts[] = strcasecmp($nationality, 'International') === 0
                ? 'for international students'
                : 'for '.$nationality.' students';
        }

        if (is_string($field) && trim($field) !== '') {
            $parts[] = $field.' scholarships';
        }

        $base = implode(' ', array_values(array_unique(array_filter(
            $parts,
            fn (string $part): bool => trim($part) !== '',
        ))));

        if ($base === '') {
            $base = 'scholarship opportunities';
        }

        return array_values(array_unique([
            'official university '.$base.' postgraduate research coursework scholarship pages',
            'official government '.$base.' scholarship programmes',
            'official international student funding '.$base,
            'university research coursework '.$base.' scholarship funding',
        ]));
    }
}
