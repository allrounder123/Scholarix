<?php

namespace App\Services\Scholarships;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class ScholarshipDataValidator
{
    public function __construct(
        private readonly ScholarshipSourcePolicy $sourcePolicy,
    ) {}

    /**
     * Return only values supported by the fetched official page.
     *
     * @param array<string, mixed> $extracted
     * @param array{url: string, host: string, text: string, links: array<int, string>, official: bool} $source
     * @return array<string, mixed>|null
     */
    public function validatedAttributes(array $extracted, array $source): ?array
    {
        if (($source['official'] ?? false) !== true || ! is_string($source['text'] ?? null)) {
            return null;
        }

        $text = $source['text'];
        $evidence = is_array($extracted['evidence'] ?? null) ? $extracted['evidence'] : [];
        $title = $this->supportedString($extracted['title'] ?? null, $evidence['title'] ?? null, $text);

        if ($title === null) {
            return null;
        }

        $opportunityType = $this->supportedOpportunityType(
            $extracted['opportunity_type'] ?? null,
            $evidence['opportunity_type'] ?? null,
            $text,
        );

        if (
            $opportunityType !== 'individual_scholarship'
            || $this->looksLikeDirectory($title, $text)
        ) {
            return null;
        }

        $attributes = [
            'title' => $title,
            'organization' => null,
            'country' => null,
            'description' => null,
            'degree_levels' => [],
            'eligible_nationalities' => [],
            'academic_fields' => [],
            'eligibility_requirements' => [],
            'funding_type' => null,
            'benefits' => [],
            'application_opening_date' => null,
            'application_deadline' => null,
            'official_application_url' => null,
            'external_id' => null,
            'external_id_source' => 'ai_discovery',
            'source_url' => $source['url'],
            'verification_status' => 'verified',
            'last_verified_at' => now(),
        ];

        foreach (['organization', 'country', 'funding_type'] as $field) {
            $value = $this->supportedString(
                $extracted[$field] ?? null,
                $evidence[$field] ?? null,
                $text,
            );

            if ($value !== null) {
                $attributes[$field] = $value;
            }
        }

        $description = $extracted['description'] ?? null;
        $descriptionEvidence = $evidence['description'] ?? null;

        if (
            is_string($description)
            && is_string($descriptionEvidence)
            && $this->quoteAppearsInSource($descriptionEvidence, $text)
            && $this->normalizeText($description) === $this->normalizeText($descriptionEvidence)
        ) {
            $attributes['description'] = $descriptionEvidence;
        }

        foreach ([
            'degree_levels',
            'eligible_nationalities',
            'academic_fields',
            'eligibility_requirements',
            'benefits',
        ] as $field) {
            $values = $this->supportedList(
                $extracted[$field] ?? null,
                $evidence[$field] ?? null,
                $text,
            );

            if ($values !== []) {
                $attributes[$field] = $values;
            }
        }

        foreach (['application_opening_date', 'application_deadline'] as $field) {
            $date = $this->supportedDate(
                $extracted[$field] ?? null,
                $evidence[$field] ?? null,
                $text,
            );

            if ($date !== null) {
                $attributes[$field] = $date;
            }
        }

        $applicationUrl = $extracted['official_application_url'] ?? null;
        $applicationEvidence = $evidence['official_application_url'] ?? null;

        if (
            is_string($applicationUrl)
            && is_string($applicationEvidence)
            && $this->quoteAppearsInSource($applicationEvidence, $text)
            && $this->sourcePolicy->isPublicHttpsUrl($applicationUrl)
            && $this->linkAppearsOnPage($applicationUrl, $source['links'])
        ) {
            $attributes['official_application_url'] = $this->sourcePolicy->normalizeUrl($applicationUrl);
        }

        $externalId = $this->supportedString(
            $extracted['external_id'] ?? null,
            $evidence['external_id'] ?? null,
            $text,
        );

        if ($externalId !== null) {
            $attributes['external_id'] = $externalId;
            $attributes['external_id_source'] = $source['host'];
        }

        $attributes['status'] = $this->validatedStatus($extracted, $evidence, $text, $attributes);

        if (! $this->hasSufficientOpportunityDetails($attributes)) {
            return null;
        }

        return $attributes;
    }

    /**
     * Return safe field-level reasons for a rejected extraction.
     *
     * @param array<string, mixed> $extracted
     * @param array<string, mixed> $source
     * @return array<int, array{field: string, reason: string, index?: int}>
     */
    public function rejectionReasons(array $extracted, array $source): array
    {
        $reasons = [];
        $add = static function (string $field, string $reason, ?int $index = null) use (&$reasons): void {
            $item = ['field' => $field, 'reason' => $reason];

            if ($index !== null) {
                $item['index'] = $index;
            }

            $reasons[] = $item;
        };

        if (($source['official'] ?? false) !== true) {
            return [['field' => 'source', 'reason' => 'unsupported_field']];
        }

        $text = is_string($source['text'] ?? null) ? $source['text'] : '';
        $evidence = is_array($extracted['evidence'] ?? null) ? $extracted['evidence'] : [];
        $titleReason = $this->stringEvidenceFailureReason(
            $extracted['title'] ?? null,
            $evidence['title'] ?? null,
            $text,
        );

        if ($titleReason !== null) {
            $add('title', $titleReason);
        }

        $type = $extracted['opportunity_type'] ?? null;
        $typeQuote = $evidence['opportunity_type'] ?? null;
        $typeValid = false;
        $nonSpecificPageRejected = false;

        if (! is_string($type) || $type === '') {
            $add('opportunity_type', 'unsupported_field');
        } elseif ($type !== 'individual_scholarship') {
            $add('opportunity_type', 'non_specific_page');
            $nonSpecificPageRejected = true;
        } elseif (! is_string($typeQuote) || trim($typeQuote) === '') {
            $add('opportunity_type', 'missing_evidence');
        } elseif (! $this->quoteAppearsInSource($typeQuote, $text)) {
            $add('opportunity_type', 'quote_mismatch');
        } else {
            $typeValid = true;
        }

        $title = is_string($extracted['title'] ?? null) ? $extracted['title'] : '';
        $isDirectory = $title !== '' && $this->looksLikeDirectory($title, $text);

        if ($isDirectory) {
            $add('opportunity_type', 'non_specific_page');
            $nonSpecificPageRejected = true;
        }

        if ($nonSpecificPageRejected) {
            Log::info('Opportunity type rejected as non-specific page.', [
                'source_host' => is_string($source['host'] ?? null) ? $source['host'] : null,
                'extracted_opportunity_type' => $type,
                'extracted_title' => is_string($extracted['title'] ?? null)
                    ? $extracted['title']
                    : null,
                'looks_like_directory' => $isDirectory,
            ]);
        }

        foreach (['organization', 'country', 'funding_type', 'external_id', 'opportunity_status'] as $field) {
            $value = $extracted[$field] ?? null;

            if ($value === null) {
                continue;
            }

            $reason = $this->stringEvidenceFailureReason($value, $evidence[$field] ?? null, $text);

            if ($reason !== null) {
                $add($field, $reason);
            }
        }

        $description = $extracted['description'] ?? null;

        if ($description !== null) {
            $descriptionEvidence = $evidence['description'] ?? null;

            if (! is_string($description)) {
                $add('description', 'unsupported_field');
            } elseif (! is_string($descriptionEvidence) || trim($descriptionEvidence) === '') {
                $add('description', 'missing_evidence');
            } elseif (
                ! $this->quoteAppearsInSource($descriptionEvidence, $text)
                || $this->normalizeText($description) !== $this->normalizeText($descriptionEvidence)
            ) {
                $add('description', 'quote_mismatch');
            }
        }

        foreach ([
            'degree_levels',
            'eligible_nationalities',
            'academic_fields',
            'eligibility_requirements',
            'benefits',
        ] as $field) {
            $values = $extracted[$field] ?? [];
            $quotes = $evidence[$field] ?? null;

            if (! is_array($values) || ! array_is_list($values)) {
                $add($field, 'unsupported_field');

                continue;
            }

            if (! is_array($quotes) || ! array_is_list($quotes)) {
                if ($values !== []) {
                    $add($field, 'missing_evidence');
                }

                continue;
            }

            foreach ($values as $index => $value) {
                $quote = $quotes[$index] ?? null;

                if (! is_string($value) || trim($value) === '') {
                    $add($field, 'unsupported_field', $index);
                } elseif (! is_string($quote) || trim($quote) === '') {
                    $add($field, 'missing_evidence', $index);
                } elseif (
                    ! $this->quoteAppearsInSource($quote, $text)
                    || stripos($quote, trim($value)) === false
                ) {
                    $add($field, 'quote_mismatch', $index);
                }
            }

            if (count($quotes) > count($values)) {
                $add($field, 'unsupported_field');
            }
        }

        foreach (['application_opening_date', 'application_deadline'] as $field) {
            $value = $extracted[$field] ?? null;

            if ($value === null) {
                continue;
            }

            $quote = $evidence[$field] ?? null;

            if (! is_string($quote) || trim($quote) === '') {
                $add($field, 'missing_evidence');
            } elseif (! $this->quoteAppearsInSource($quote, $text)) {
                $add($field, 'quote_mismatch');
            } elseif ($this->supportedDate($value, $quote, $text) === null) {
                $add($field, 'invalid_date');
            }
        }

        $applicationUrl = $extracted['official_application_url'] ?? null;

        if ($applicationUrl !== null) {
            $quote = $evidence['official_application_url'] ?? null;

            if (! is_string($quote) || trim($quote) === '') {
                $add('official_application_url', 'missing_evidence');
            } elseif (! $this->quoteAppearsInSource($quote, $text)) {
                $add('official_application_url', 'quote_mismatch');
            } elseif (
                ! is_string($applicationUrl)
                || ! $this->sourcePolicy->isPublicHttpsUrl($applicationUrl)
                || ! $this->linkAppearsOnPage($applicationUrl, $source['links'] ?? [])
            ) {
                $add('official_application_url', 'unsupported_field');
            }
        }

        if (
            $titleReason === null
            && $typeValid
            && ! $isDirectory
            && $this->validatedAttributes($extracted, $source) === null
        ) {
            $add('record', 'insufficient_supported_details');
        }

        $uniqueReasons = [];

        foreach ($reasons as $reason) {
            $key = $reason['field'].'|'.$reason['reason'].'|'.($reason['index'] ?? '');
            $uniqueReasons[$key] = $reason;
        }

        return array_values($uniqueReasons);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function hasSufficientOpportunityDetails(array $attributes): bool
    {
        $detailCount = 0;

        foreach ([
            'organization',
            'country',
            'description',
            'degree_levels',
            'eligible_nationalities',
            'academic_fields',
            'eligibility_requirements',
            'funding_type',
            'benefits',
            'application_opening_date',
            'application_deadline',
            'official_application_url',
        ] as $field) {
            $value = $attributes[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $detailCount++;
            } elseif (is_array($value) && $value !== []) {
                $detailCount++;
            }
        }

        foreach ([
            'eligibility_requirements',
            'funding_type',
            'benefits',
            'application_opening_date',
            'application_deadline',
            'official_application_url',
        ] as $field) {
            $value = $attributes[$field] ?? null;

            if ((is_string($value) && trim($value) !== '') || (is_array($value) && $value !== [])) {
                return $detailCount >= 2;
            }
        }

        return false;
    }

    private function looksLikeDirectory(string $title, string $text): bool
    {
        $pageHeading = strtolower($title.' '.substr($text, 0, 1800));

        return preg_match(
            '/\b(?:scholarship|funding)\s+(?:directory|database|finder|catalog(?:ue)?)\b'
                .'|\b(?:list|directory|database)\s+of\s+(?:available\s+)?(?:scholarships|funding opportunities)\b/i',
            $pageHeading,
        ) === 1;
    }

    private function supportedString(mixed $value, mixed $quote, string $text): ?string
    {
        if (! is_string($value) || trim($value) === '' || ! is_string($quote)) {
            return null;
        }

        $value = trim($value);
        $quote = trim($quote);

        if (
            $quote === ''
            || ! $this->quoteAppearsInSource($quote, $text)
            || stripos($quote, $value) === false
        ) {
            return null;
        }

        return $value;
    }

    private function stringEvidenceFailureReason(mixed $value, mixed $quote, string $text): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return 'unsupported_field';
        }

        if (! is_string($quote) || trim($quote) === '') {
            return 'missing_evidence';
        }

        if (
            ! $this->quoteAppearsInSource($quote, $text)
            || stripos($quote, trim($value)) === false
        ) {
            return 'quote_mismatch';
        }

        return null;
    }

    private function supportedOpportunityType(mixed $value, mixed $quote, string $text): ?string
    {
        if (
            ! is_string($value)
            || $value !== 'individual_scholarship'
            || ! is_string($quote)
            || ! $this->quoteAppearsInSource($quote, $text)
        ) {
            return null;
        }

        return $value;
    }

    /**
     * @return array<int, string>
     */
    private function supportedList(mixed $values, mixed $quotes, string $text): array
    {
        if (! is_array($values) || ! is_array($quotes)) {
            return [];
        }

        $supported = [];

        foreach ($values as $index => $value) {
            $quote = $quotes[$index] ?? null;

            if (
                is_string($value)
                && is_string($quote)
                && trim($value) !== ''
                && $this->quoteAppearsInSource($quote, $text)
                && stripos($quote, trim($value)) !== false
            ) {
                $supported[] = trim($value);
            }
        }

        return array_values(array_unique($supported));
    }

    private function supportedDate(mixed $value, mixed $quote, string $text): ?string
    {
        if (
            ! is_string($value)
            || ! is_string($quote)
            || ! $this->quoteAppearsInSource($quote, $text)
            || ! $this->isIsoDate($value)
        ) {
            return null;
        }

        return $this->dateInEvidence($quote) === $value ? $value : null;
    }

    private function isIsoDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year);
    }

    private function dateInEvidence(string $quote): ?string
    {
        if (preg_match_all('/\b\d{4}-\d{2}-\d{2}\b/', $quote, $matches)) {
            foreach ($matches[0] as $date) {
                if ($this->isIsoDate($date)) {
                    return $date;
                }
            }
        }

        $months = 'Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|'
            .'Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?';
        $patterns = [
            '/\b(?:'.$months.')\s+\d{1,2}(?:st|nd|rd|th)?[,]?\s+\d{4}\b/i',
            '/\b\d{1,2}(?:st|nd|rd|th)?\s+(?:'.$months.')[,]?\s+\d{4}\b/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $quote, $matches)) {
                foreach ($matches[0] as $candidate) {
                    $candidate = preg_replace('/(?<=\d)(st|nd|rd|th)\b/i', '', $candidate) ?? $candidate;
                    $timestamp = strtotime($candidate.' UTC');

                    if ($timestamp !== false) {
                        return gmdate('Y-m-d', $timestamp);
                    }
                }
            }
        }

        return null;
    }

    private function validatedStatus(array $extracted, array $evidence, string $text, array $attributes): string
    {
        $today = Carbon::today()->toDateString();
        $deadline = $attributes['application_deadline'] ?? null;
        $openingDate = $attributes['application_opening_date'] ?? null;
        $status = $this->supportedString(
            $extracted['opportunity_status'] ?? null,
            $evidence['opportunity_status'] ?? null,
            $text,
        );

        if (is_string($deadline) && $deadline < $today) {
            return 'expired';
        }

        if (in_array($status, ['closed', 'expired'], true)) {
            return $status;
        }

        if (is_string($openingDate) && $openingDate > $today) {
            return 'upcoming';
        }

        return in_array($status, ['active', 'upcoming', 'closed', 'expired'], true)
            ? $status
            : 'pending_verification';
    }

    private function quoteAppearsInSource(string $quote, string $text): bool
    {
        return stripos($this->normalizeText($text), $this->normalizeText($quote)) !== false;
    }

    private function normalizeText(string $text): string
    {
        return strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
    }

    /**
     * @param array<int, string> $links
     */
    private function linkAppearsOnPage(string $url, array $links): bool
    {
        $normalizedUrl = $this->sourcePolicy->normalizeUrl($url);

        foreach ($links as $link) {
            if ($this->sourcePolicy->normalizeUrl($link) === $normalizedUrl) {
                return true;
            }
        }

        return false;
    }
}
