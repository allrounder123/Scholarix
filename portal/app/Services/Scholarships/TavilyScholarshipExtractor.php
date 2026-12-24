<?php

namespace App\Services\Scholarships;

use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class TavilyScholarshipExtractor
{
    public function __construct(
        private readonly ScholarshipSourcePolicy $sourcePolicy,
    ) {}

    /**
     * @param array<int, string> $urls
     * @return array<string, array<string, mixed>>
     */
    public function extract(array $urls, string $query): array
    {
        $urls = array_values(array_unique(array_filter(
            $urls,
            fn (mixed $url): bool => is_string($url)
                && trim($url) !== ''
                && $this->sourcePolicy->isPublicHttpsUrl($url),
        )));

        if ($urls === []) {
            return [];
        }

        $key = config('services.tavily.key');

        if (! is_string($key) || trim($key) === '') {
            throw new ScholarshipDiscoveryException('TAVILY_API_KEY is not configured.');
        }

        $payload = [
            'api_key' => $key,
            'urls' => array_slice($urls, 0, 20),
            'query' => trim($query),
            'extract_depth' => 'basic',
            'chunks_per_source' => 3,
            'include_images' => false,
            'include_favicon' => false,
            'include_published_date' => false,
            'format' => 'markdown',
        ];
        $response = null;
        $lastConnectionException = null;

        for ($attempt = 0; $attempt <= 1; $attempt++) {
            try {
                $response = Http::acceptJson()
                    ->asJson()
                    ->timeout(config('scholarship_discovery.timeout'))
                    ->post('https://api.tavily.com/extract', $payload);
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
                'Tavily extraction could not be reached.',
                previous: $lastConnectionException,
            );
        }

        if ($response->status() === 429) {
            throw new ScholarshipDiscoveryException('Tavily extraction rate limit reached.');
        }

        if (! $response->successful()) {
            throw new ScholarshipDiscoveryException(
                'Tavily extraction failed with HTTP '.$response->status().'.'
            );
        }

        $results = $response->json('results');

        if (! is_array($results)) {
            throw new ScholarshipDiscoveryException('Tavily returned an invalid extraction response.');
        }

        $extracted = [];

        foreach ($results as $result) {
            if (! is_array($result)) {
                continue;
            }

            $url = $result['url'] ?? null;
            $rawContent = $result['raw_content'] ?? null;

            if (
                ! is_string($url)
                || ! is_string($rawContent)
                || ! $this->sourcePolicy->isPublicHttpsUrl($url)
            ) {
                continue;
            }

            $extracted[$this->sourcePolicy->normalizeUrl($url)] = $this->parseContent($rawContent);
        }

        return $extracted;
    }

    /**
     * @return array{
     *     title: ?string,
     *     description: ?string,
     *     degree_levels: ?array<int, string>,
     *     country: ?string,
     *     eligible_nationalities: ?array<int, string>,
     *     eligibility_requirements: ?array<int, string>,
     *     funding_amount: ?string,
     *     application_deadline: ?string,
     *     official_application_url: ?string
     * }
     */
    private function parseContent(string $rawContent): array
    {
        $text = trim($rawContent);

        return [
            'title' => $this->extractTitle($text),
            'description' => $this->extractDescription($text),
            'degree_levels' => $this->extractDegrees($text),
            'country' => $this->extractCountry($text),
            'eligible_nationalities' => $this->extractNationalities($text),
            'eligibility_requirements' => $this->extractEligibility($text),
            'funding_amount' => $this->extractFundingAmount($text),
            'application_deadline' => $this->extractDeadline($text),
            'official_application_url' => $this->extractApplicationUrl($text),
        ];
    }

    private function extractTitle(string $text): ?string
    {
        if (preg_match('/^#{1,3}\s+(.+?)\s*$/m', $text, $matches) !== 1) {
            return null;
        }

        $title = preg_replace(
            '/^\s*(?:\d+\s*[.)]|(?:\d{1,2}\s+-\s+))\s*/u',
            '',
            $this->plainText($matches[1]),
        ) ?? $this->plainText($matches[1]);

        return $title === '' ? null : mb_substr($title, 0, 200);
    }

    private function extractDescription(string $text): ?string
    {
        foreach (preg_split('/\n\s*\n/', $text) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '' || str_starts_with($paragraph, '#')) {
                continue;
            }

            $description = $this->plainText($paragraph);

            if (mb_strlen($description) >= 40) {
                return mb_substr($description, 0, 1000);
            }
        }

        return null;
    }

    /**
     * @return array<int, string>|null
     */
    private function extractDegrees(string $text): ?array
    {
        $candidates = [];
        $text = preg_replace('/^#{1,3}\s+.+$/m', '', $text) ?? $text;

        foreach (config('scholarship_search.degree_levels', []) as $option) {
            if (! is_array($option)) {
                continue;
            }

            $label = is_string($option['label'] ?? null) ? trim($option['label']) : '';
            $terms = is_array($option['terms'] ?? null) ? $option['terms'] : [];

            foreach ($terms as $term) {
                if (
                    is_string($term)
                    && $this->containsTerm($text, $term)
                ) {
                    if ($label !== '') {
                        $candidates[] = [
                            'label' => $label,
                            'term' => $term,
                            'term_length' => strlen($term),
                        ];
                    }

                    break;
                }
            }
        }

        usort($candidates, fn (array $left, array $right): int =>
            $right['term_length'] <=> $left['term_length']
                ?: strlen($left['label']) <=> strlen($right['label'])
        );
        $degrees = [];
        $matchedTerms = [];

        foreach ($candidates as $candidate) {
            if (
                ! isset($matchedTerms[$candidate['term']])
                && ! in_array($candidate['label'], $degrees, true)
            ) {
                $degrees[] = $candidate['label'];
                $matchedTerms[$candidate['term']] = true;
            }
        }

        return $degrees === [] ? null : $degrees;
    }

    private function extractCountry(string $text): ?string
    {
        $countryAliases = config('scholarship_search.country_aliases', []);

        foreach (config('scholarship_search.country_nationalities', []) as $country => $nationalities) {
            if (! is_string($country)) {
                continue;
            }

            $aliases = [$country];

            if (is_array($countryAliases[$country] ?? null)) {
                $aliases = array_merge($aliases, $countryAliases[$country]);
            }

            foreach ($aliases as $alias) {
                if (
                    is_string($alias)
                    && preg_match(
                        '/(?:country|host country|study country|study in|located in|location)'
                            .'\\s*(?:is|:|-)?\\s*'
                            .preg_quote($alias, '/').'(?![\p{L}\p{N}])/iu',
                        $text,
                    ) === 1
                ) {
                    return $country;
                }
            }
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
                        $text,
                    ) === 1
                ) {
                    return $country;
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, string>|null
     */
    private function extractNationalities(string $text): ?array
    {
        $section = $this->extractSection($text, [
            'eligible nationalities',
            'nationality',
            'open to',
            'available to',
        ]);

        if ($section === null) {
            return null;
        }

        $nationalities = [];

        if ($this->containsTerm($section, 'international')) {
            $nationalities[] = 'International';
        }

        foreach (config('scholarship_search.country_nationalities', []) as $country => $terms) {
            if (! is_string($country) || ! is_array($terms)) {
                continue;
            }

            foreach (array_merge([$country], $terms) as $term) {
                if (is_string($term) && $this->containsTerm($section, $term)) {
                    $nationalities[] = $country;

                    break;
                }
            }
        }

        return $nationalities === [] ? null : array_values(array_unique($nationalities));
    }

    /**
     * @return array<int, string>|null
     */
    private function extractEligibility(string $text): ?array
    {
        $section = $this->extractSection($text, [
            'eligibility',
            'eligibility requirements',
            'who can apply',
            'requirements',
        ]);

        if ($section === null) {
            return null;
        }

        $section = $this->plainText($section);

        return $section === '' ? null : [mb_substr($section, 0, 1000)];
    }

    private function extractFundingAmount(string $text): ?string
    {
        if (
            preg_match(
                '/(?:funding|award|amount|benefit|stipend|bursary|support|coverage|covers'
                    .'|value|worth|tuition)[^0-9]{0,40}'
                    .'((?:£|\$|€|USD|GBP|EUR)\s?\d[\d,]*(?:\.\d+)?'
                    .'(?:\s*(?:per|\/)\s*(?:year|month|annum))?)/i',
                $text,
                $matches,
            ) !== 1
        ) {
            return null;
        }

        return trim($matches[1]);
    }

    private function extractDeadline(string $text): ?string
    {
        $date = '(?:\d{4}-\d{1,2}-\d{1,2}'
            .'|\d{1,2}\s+(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?'
            .'|Jul(?:y)?|Aug(?:ust)?|Sep(?:tember)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)'
            .'\\s+\d{4}'
            .'|(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?'
            .'|Jul(?:y)?|Aug(?:ust)?|Sep(?:tember)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)'
            .'\\s+\d{1,2},?\s+\d{4})';

        if (
            preg_match(
                '/(?:application deadline|deadline|closing date|apply by|applications close)'
                    .'[^0-9]{0,30}('.$date.')/i',
                $text,
                $matches,
            ) !== 1
        ) {
            return null;
        }

        return $this->parseExactDate($matches[1]);
    }

    private function parseExactDate(string $date): ?string
    {
        foreach ([
            'Y-m-d',
            'd F Y',
            'd M Y',
            'F d, Y',
            'M d, Y',
        ] as $format) {
            try {
                $parsed = Carbon::createFromFormat('!'.$format, $date);
                $errors = $parsed->getLastErrors();

                if (
                    ($errors === false || (($errors['warning_count'] ?? 0) === 0
                        && ($errors['error_count'] ?? 0) === 0))
                    && $parsed->format($format) === $date
                ) {
                    return $parsed->toDateString();
                }
            } catch (InvalidFormatException) {
                continue;
            }
        }

        return null;
    }

    private function extractApplicationUrl(string $text): ?string
    {
        if (
            preg_match(
                '/\[(?:apply|application|apply now|application form|how to apply)[^\]]*\]'
                    .'\\((https?:\\/\\/[^)\\s]+)\\)/i',
                $text,
                $matches,
            ) !== 1
            || ! $this->sourcePolicy->isPublicHttpsUrl($matches[1])
        ) {
            return null;
        }

        return $matches[1];
    }

    /**
     * @param array<int, string> $labels
     */
    private function extractSection(string $text, array $labels): ?string
    {
        $labelPattern = implode('|', array_map(
            fn (string $label): string => preg_quote($label, '/'),
            $labels,
        ));

        if (
            preg_match(
                '/(?:^|\n)#{1,6}\s*(?:'.$labelPattern.')\s*(?:[:\-]\s*)?(.*?)(?=\n#{1,6}\s+|\z)/is',
                $text,
                $matches,
            ) === 1
        ) {
            $section = trim($matches[1]);

            if ($section !== '') {
                return $section;
            }
        }

        if (
            preg_match(
                '/(?:^|\n)(?:'.$labelPattern.')\s*[:\-]\s*(.+)$/im',
                $text,
                $matches,
            ) === 1
        ) {
            return trim($matches[1]);
        }

        return null;
    }

    private function containsTerm(string $text, string $term): bool
    {
        return preg_match(
            '/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'(?![\p{L}\p{N}])/iu',
            $text,
        ) === 1;
    }

    private function plainText(string $text): string
    {
        $text = preg_replace('/!\[[^\]]*\]\([^)]+\)/', '', $text) ?? $text;
        $text = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $text) ?? $text;
        $text = preg_replace('/[`*_>#]/', '', $text) ?? $text;
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return trim($text);
    }
}
