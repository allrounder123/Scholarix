<?php

namespace App\Services\Scholarships;

use App\Models\Scholarship;

class ScholarshipDuplicateDetector
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function find(array $attributes): ?Scholarship
    {
        if (
            is_string($attributes['external_id_source'] ?? null)
            && is_string($attributes['external_id'] ?? null)
        ) {
            $existing = Scholarship::query()
                ->where('external_id_source', $attributes['external_id_source'])
                ->where('external_id', $attributes['external_id'])
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        if (
            is_string($attributes['source_url'] ?? null)
            && is_string($attributes['title'] ?? null)
        ) {
            return Scholarship::query()
                ->where('source_url', $attributes['source_url'])
                ->where('title', $attributes['title'])
                ->first();
        }

        return null;
    }
}
