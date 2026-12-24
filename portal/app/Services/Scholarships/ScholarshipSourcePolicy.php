<?php

namespace App\Services\Scholarships;

class ScholarshipSourcePolicy
{
    public function isOfficialUrl(string $url): bool
    {
        $host = $this->hostFromUrl($url);

        if ($host === null) {
            return false;
        }

        foreach (config('scholarship_discovery.official_domains', []) as $domain) {
            $domain = strtolower($domain);

            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        foreach (config('scholarship_discovery.official_domain_suffixes', []) as $suffix) {
            if (str_ends_with($host, strtolower($suffix))) {
                return true;
            }
        }

        return false;
    }

    public function isPublicHttpsUrl(string $url): bool
    {
        return $this->hostFromUrl($url) !== null;
    }

    public function hostFromUrl(string $url): ?string
    {
        $parts = parse_url($url);

        if (
            ! is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || ! isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)
        ) {
            return null;
        }

        $host = strtolower(rtrim($parts['host'], '.'));

        if (
            $host === ''
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
        ) {
            return null;
        }

        return $host;
    }

    public function normalizeUrl(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return $url;
        }

        $normalized = strtolower($parts['scheme']).'://'.strtolower($parts['host']);

        if (isset($parts['port']) && $parts['port'] !== 443) {
            $normalized .= ':'.$parts['port'];
        }

        $normalized .= $parts['path'] ?? '/';

        if (isset($parts['query'])) {
            $normalized .= '?'.$parts['query'];
        }

        return $normalized;
    }
}
