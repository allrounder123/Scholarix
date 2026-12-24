<?php

namespace App\Services\Scholarships;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ScholarshipSourceFetcher
{
    private array $robotsPolicies = [];

    private array $lastRequestAt = [];

    public function __construct(
        private readonly ScholarshipSourcePolicy $sourcePolicy,
    ) {}

    /**
     * @return array{url: string, host: string, text: string, links: array<int, string>, official: bool}|null
     */
    public function fetch(string $url): ?array
    {
        $currentUrl = $url;
        $visited = [];

        for ($redirectCount = 0; $redirectCount <= 3; $redirectCount++) {
            $host = $this->sourcePolicy->hostFromUrl($currentUrl);

            if ($host === null || ! $this->sourcePolicy->isOfficialUrl($currentUrl)) {
                return null;
            }

            $normalizedUrl = $this->sourcePolicy->normalizeUrl($currentUrl);

            if (isset($visited[$normalizedUrl])) {
                Log::info('Scholarship source redirect loop skipped.', [
                    'url' => $this->sanitizedUrl($currentUrl),
                ]);

                return null;
            }

            $visited[$normalizedUrl] = true;

            if (! $this->allowedByRobots($currentUrl, $host)) {
                Log::info('Scholarship source skipped by robots.txt or unavailable robots policy.', [
                    'host' => $host,
                ]);

                return null;
            }

            $this->waitForCrawlDelay($host);
            $this->lastRequestAt[$host] = microtime(true);

            try {
                $response = Http::accept('text/html, text/plain')
                    ->withUserAgent(config('scholarship_discovery.user_agent'))
                    ->timeout(config('scholarship_discovery.timeout'))
                    ->withOptions(['allow_redirects' => false])
                    ->get($currentUrl);
            } catch (ConnectionException $exception) {
                $this->lastRequestAt[$host] = microtime(true);

                throw $exception;
            }

            $this->lastRequestAt[$host] = microtime(true);

            if (in_array($response->status(), [301, 302], true)) {
                $location = $response->header('Location');
                $targetUrl = is_string($location)
                    ? $this->resolveRedirect($location, $currentUrl)
                    : null;

                if ($redirectCount === 3 || $targetUrl === null) {
                    Log::info('Scholarship source redirect skipped.', [
                        'url' => $this->sanitizedUrl($currentUrl),
                        'status' => $response->status(),
                        'reason' => $redirectCount === 3 ? 'redirect_limit' : 'invalid_location',
                    ]);

                    return null;
                }

                $targetHost = $this->sourcePolicy->hostFromUrl($targetUrl);

                if ($targetHost === null || ! $this->sourcePolicy->isOfficialUrl($targetUrl)) {
                    Log::info('Scholarship source redirect skipped.', [
                        'url' => $this->sanitizedUrl($currentUrl),
                        'status' => $response->status(),
                        'reason' => $targetHost === null ? 'non_https_or_invalid_destination' : 'unapproved_destination',
                    ]);

                    return null;
                }

                $currentUrl = $targetUrl;

                continue;
            }

            if (! $response->successful()) {
                Log::warning('Scholarship source returned an unsuccessful HTTP response.', [
                    'url' => $this->sanitizedUrl($currentUrl),
                    'status' => $response->status(),
                ]);

                return null;
            }

            $contentType = strtolower((string) $response->header('Content-Type'));

            if (! str_contains($contentType, 'text/html') && ! str_contains($contentType, 'text/plain')) {
                Log::info('Scholarship source skipped because it is not HTML or plain text.', [
                    'url' => $this->sanitizedUrl($currentUrl),
                ]);

                return null;
            }

            $html = $response->body();

            if (
                strlen($html) > config('scholarship_discovery.max_page_bytes')
                || trim($html) === ''
            ) {
                Log::info('Scholarship source skipped because its content is empty or too large.', [
                    'url' => $this->sanitizedUrl($currentUrl),
                ]);

                return null;
            }

            $links = $this->extractLinks($html, $currentUrl);
            $text = $this->extractText($html);

            if ($text === '') {
                return null;
            }

            return [
                'url' => $this->sourcePolicy->normalizeUrl($currentUrl),
                'host' => $host,
                'text' => mb_substr($text, 0, config('scholarship_discovery.max_page_characters')),
                'links' => $links,
                'official' => true,
            ];
        }

        return null;
    }

    private function resolveRedirect(string $location, string $currentUrl): ?string
    {
        $location = trim($location);

        if ($location === '') {
            return null;
        }

        if (str_starts_with($location, '//')) {
            return 'https:'.$location;
        }

        $parts = parse_url($location);

        if ($parts === false) {
            return null;
        }

        if (isset($parts['scheme']) || isset($parts['host'])) {
            return $location;
        }

        $current = parse_url($currentUrl);

        if (! is_array($current) || ! isset($current['host'])) {
            return null;
        }

        $origin = 'https://'.$current['host'];
        $path = $current['path'] ?? '/';

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        if (str_starts_with($location, '?')) {
            return $origin.$path.$location;
        }

        if (str_starts_with($location, '#')) {
            return $origin.$path.(isset($current['query']) ? '?'.$current['query'] : '');
        }

        $directory = rtrim(dirname($path), '/');
        $relativePath = $directory === '' ? '/'.$location : $directory.'/'.$location;
        $resolved = $origin.$relativePath;

        return isset($parts['query']) ? $resolved.'?'.$parts['query'] : $resolved;
    }

    private function sanitizedUrl(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['host'])) {
            return '[invalid-url]';
        }

        return 'https://'.strtolower($parts['host']).($parts['path'] ?? '/');
    }

    private function allowedByRobots(string $url, string $host): bool
    {
        if (array_key_exists($host, $this->robotsPolicies)) {
            return $this->robotsPolicies[$host]['allowed'];
        }

        $parts = parse_url($url);
        $origin = 'https://'.$host.((isset($parts['port']) && $parts['port'] !== 443) ? ':'.$parts['port'] : '');

        try {
            $response = Http::accept('text/plain')
                ->withUserAgent(config('scholarship_discovery.user_agent'))
                ->timeout(config('scholarship_discovery.timeout'))
                ->withOptions(['allow_redirects' => false])
                ->get($origin.'/robots.txt');
        } catch (ConnectionException $exception) {
            if ($this->transportErrorCategory($exception) === 'timeout') {
                try {
                    $response = Http::accept('text/plain')
                        ->withUserAgent(config('scholarship_discovery.user_agent'))
                        ->timeout(config('scholarship_discovery.timeout'))
                        ->withOptions(['allow_redirects' => false])
                        ->get($origin.'/robots.txt');
                } catch (ConnectionException $retryException) {
                    Log::warning('Could not read robots.txt; source fetch denied.', [
                        'host' => $host,
                        'exception_class' => get_class($retryException),
                        'transport_error' => $this->transportErrorCategory($retryException),
                    ]);
                    $this->robotsPolicies[$host] = ['allowed' => false, 'crawl_delay' => 0.0];

                    return false;
                }
            } else {
                Log::warning('Could not read robots.txt; source fetch denied.', [
                    'host' => $host,
                    'exception_class' => get_class($exception),
                    'transport_error' => $this->transportErrorCategory($exception),
                ]);
                $this->robotsPolicies[$host] = ['allowed' => false, 'crawl_delay' => 0.0];

                return false;
            }
        }

        if ($response->status() === 404) {
            $this->robotsPolicies[$host] = ['allowed' => true, 'crawl_delay' => 0.0];
            $this->lastRequestAt[$host] = microtime(true);

            return true;
        }

        if (! $response->successful()) {
            Log::warning('robots.txt could not be read; source fetch denied.', [
                'host' => $host,
                'status' => $response->status(),
            ]);
            $this->robotsPolicies[$host] = ['allowed' => false, 'crawl_delay' => 0.0];

            return false;
        }

        $this->robotsPolicies[$host] = $this->robotsPolicy($response->body(), $url);
        $this->lastRequestAt[$host] = microtime(true);

        return $this->robotsPolicies[$host]['allowed'];
    }

    private function transportErrorCategory(ConnectionException $exception): string
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if (method_exists($current, 'getHandlerContext')) {
                $context = $current->getHandlerContext();

                if (is_array($context) && is_numeric($context['errno'] ?? null)) {
                    return $this->curlErrorCategory((int) $context['errno']);
                }
            }

            if (preg_match('/cURL error\s+(\d+)/i', $current->getMessage(), $matches) === 1) {
                return $this->curlErrorCategory((int) $matches[1]);
            }
        }

        return 'network_transport';
    }

    private function curlErrorCategory(int $code): string
    {
        return match ($code) {
            5 => 'proxy_dns',
            6 => 'dns_resolution',
            7 => 'connection_unreachable',
            28 => 'timeout',
            35 => 'tls_handshake',
            51, 58, 59, 60, 64, 77, 83, 90 => 'tls_verification',
            default => 'network_transport',
        };
    }

    private function robotsPolicy(string $robots, string $url): array
    {
        $groups = [];
        $agents = [];
        $rules = [];
        $crawlDelay = 0.0;
        $directivesPresent = false;

        foreach (preg_split('/\r\n|\r|\n/', $robots) ?: [] as $line) {
            $line = trim(explode('#', $line, 2)[0]);

            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }

            [$directive, $value] = array_map('trim', explode(':', $line, 2));
            $directive = strtolower($directive);

            if ($directive === 'user-agent') {
                if ($directivesPresent) {
                    $groups[] = [
                        'agents' => $agents,
                        'rules' => $rules,
                        'crawl_delay' => $crawlDelay,
                    ];
                    $agents = [];
                    $rules = [];
                    $crawlDelay = 0.0;
                    $directivesPresent = false;
                }

                $agents[] = strtolower($value);
            } elseif (in_array($directive, ['allow', 'disallow'], true) && $agents !== []) {
                $rules[] = ['allow' => $directive === 'allow', 'path' => $value];
                $directivesPresent = true;
            } elseif ($directive === 'crawl-delay' && $agents !== [] && is_numeric($value)) {
                $crawlDelay = max(0.0, (float) $value);
                $directivesPresent = true;
            }
        }

        if ($agents !== []) {
            $groups[] = [
                'agents' => $agents,
                'rules' => $rules,
                'crawl_delay' => $crawlDelay,
            ];
        }

        $bot = strtolower(config('scholarship_discovery.user_agent'));
        $specificGroups = array_filter(
            $groups,
            fn (array $group): bool => collect($group['agents'])->contains(
                fn (string $agent): bool => $agent !== '*' && str_contains($bot, $agent)
            ),
        );
        $selectedGroups = $specificGroups !== []
            ? $specificGroups
            : array_filter($groups, fn (array $group): bool => in_array('*', $group['agents'], true));
        $crawlDelay = 0.0;

        $parts = parse_url($url);
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        $matchedRule = null;

        foreach ($selectedGroups as $group) {
            $crawlDelay = max($crawlDelay, $group['crawl_delay']);

            foreach ($group['rules'] as $rule) {
                if ($rule['path'] === '') {
                    continue;
                }

                $pattern = preg_quote($rule['path'], '#');
                $pattern = str_replace('\\*', '.*', $pattern);
                $pattern = str_ends_with($rule['path'], '$')
                    ? substr($pattern, 0, -2).'$'
                    : $pattern;

                if (preg_match('#^'.$pattern.'#', $path) !== 1) {
                    continue;
                }

                if (
                    $matchedRule === null
                    || strlen($rule['path']) > strlen($matchedRule['path'])
                    || (
                        strlen($rule['path']) === strlen($matchedRule['path'])
                        && $rule['allow']
                    )
                ) {
                    $matchedRule = $rule;
                }
            }
        }

        return [
            'allowed' => $matchedRule === null || $matchedRule['allow'],
            'crawl_delay' => $crawlDelay,
        ];
    }

    private function waitForCrawlDelay(string $host): void
    {
        $delay = $this->robotsPolicies[$host]['crawl_delay'] ?? 0.0;
        $lastRequest = $this->lastRequestAt[$host] ?? null;

        if ($delay > 0 && $lastRequest !== null) {
            $remaining = $delay - (microtime(true) - $lastRequest);

            if ($remaining > 0) {
                usleep((int) ceil($remaining * 1_000_000));
            }
        }
    }

    /**
     * @return array<int, string>
     */
    private function extractLinks(string $html, string $pageUrl): array
    {
        preg_match_all('/href\s*=\s*(["\'])(.*?)\1/is', $html, $matches);

        $links = [];

        foreach ($matches[2] ?? [] as $href) {
            $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5));

            if ($href === '' || str_starts_with($href, '#')) {
                continue;
            }

            $resolved = $this->resolveLink($href, $pageUrl);

            if ($resolved !== null && $this->sourcePolicy->isPublicHttpsUrl($resolved)) {
                $links[] = $this->sourcePolicy->normalizeUrl($resolved);
            }
        }

        return array_values(array_unique($links));
    }

    private function resolveLink(string $href, string $pageUrl): ?string
    {
        if (preg_match('/^https:\/\//i', $href) === 1) {
            return $href;
        }

        if (str_starts_with($href, '//')) {
            return 'https:'.$href;
        }

        $parts = parse_url($pageUrl);

        if (! is_array($parts) || ! isset($parts['host'])) {
            return null;
        }

        $origin = 'https://'.$parts['host'];

        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }

        $directory = rtrim(dirname($parts['path'] ?? '/'), '/');

        return $origin.($directory === '' ? '' : $directory).'/'.$href;
    }

    private function extractText(string $html): string
    {
        $html = preg_replace(
            '~<(script|style|noscript|svg)\b[^>]*>.*?</\1>~is',
            ' ',
            $html,
        ) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
