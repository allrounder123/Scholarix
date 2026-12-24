<?php

namespace App\Services\Scholarships;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class ScholarshipDiscoveryService
{
    public function __construct(
        private readonly TavilyScholarshipSearch $search,
        private readonly ScholarshipSourcePolicy $sourcePolicy,
        private readonly ScholarshipSourceFetcher $sourceFetcher,
        private readonly GeminiScholarshipExtractor $extractor,
        private readonly ScholarshipDataValidator $validator,
        private readonly ScholarshipRecordRepository $records,
    ) {}

    /**
     * @param array<int, string>|null $queries
     * @return array{queries: int, results: int, created: int, updated: int, skipped: int, source_errors: int, expired: int}
     */
    public function discover(?array $queries = null): array
    {
        $this->assertConfigured();

        $queries = array_values(array_unique(array_filter(
            $queries ?? config('scholarship_discovery.queries', []),
            fn (mixed $query): bool => is_string($query) && trim($query) !== '',
        )));

        if ($queries === []) {
            throw new InvalidArgumentException('At least one scholarship search query is required.');
        }

        $report = [
            'queries' => count($queries),
            'results' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'source_errors' => 0,
            'expired' => 0,
        ];
        $seenUrls = [];

        foreach ($queries as $query) {
            foreach ($this->search->search(trim($query)) as $result) {
                $report['results']++;
                $url = $result['url'];

                if (! $this->sourcePolicy->isOfficialUrl($url)) {
                    $report['skipped']++;

                    continue;
                }

                $normalizedUrl = $this->sourcePolicy->normalizeUrl($url);

                if (isset($seenUrls[$normalizedUrl])) {
                    $report['skipped']++;

                    continue;
                }

                $seenUrls[$normalizedUrl] = true;

                try {
                    $source = $this->sourceFetcher->fetch($url);
                } catch (ConnectionException $exception) {
                    Log::warning('Scholarship source retrieval failed.', [
                        'host' => $this->sourcePolicy->hostFromUrl($url),
                    ]);
                    $report['source_errors']++;

                    continue;
                }

                if ($source === null) {
                    $report['skipped']++;

                    continue;
                }

                try {
                    $extracted = $this->extractor->extract($source);
                } catch (ScholarshipExtractionException $exception) {
                    Log::warning('Scholarship extraction rejected.', [
                        'host' => $source['host'],
                        'reason' => $exception->reasonCode,
                        'field' => $exception->field,
                        'index' => $exception->itemIndex,
                    ]);
                    $report['skipped']++;

                    continue;
                }

                $attributes = $this->validator->validatedAttributes($extracted, $source);

                if ($attributes === null) {
                    Log::info('Scholarship extraction failed evidence validation.', [
                        'host' => $source['host'],
                        'rejections' => $this->validator->rejectionReasons($extracted, $source),
                    ]);
                    $report['skipped']++;

                    continue;
                }

                $resultType = $this->records->store($attributes);
                $report[$resultType]++;
            }
        }

        $report['expired'] = $this->records->markExpired();

        return $report;
    }

    private function assertConfigured(): void
    {
        $missing = [];

        if (! is_string(config('services.tavily.key')) || trim(config('services.tavily.key')) === '') {
            $missing[] = 'TAVILY_API_KEY';
        }

        if (! is_string(config('services.gemini.key')) || trim(config('services.gemini.key')) === '') {
            $missing[] = 'GEMINI_API_KEY';
        }

        if (! is_string(config('services.gemini.model')) || trim(config('services.gemini.model')) === '') {
            $missing[] = 'GEMINI_MODEL';
        }

        if ($missing !== []) {
            throw new ScholarshipDiscoveryException(
                'Scholarship discovery is not configured. Set: '.implode(', ', $missing).'.'
            );
        }
    }
}
