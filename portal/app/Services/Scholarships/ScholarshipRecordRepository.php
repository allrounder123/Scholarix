<?php

namespace App\Services\Scholarships;

use App\Models\Scholarship;
use Illuminate\Database\QueryException;

class ScholarshipRecordRepository
{
    public function __construct(
        private readonly ScholarshipDuplicateDetector $duplicateDetector,
    ) {}

    /**
     * @param array<string, mixed> $attributes
     * @return 'created'|'updated'
     */
    public function store(array $attributes): string
    {
        $existing = $this->duplicateDetector->find($attributes);

        if ($existing !== null) {
            $this->update($existing, $attributes);

            return 'updated';
        }

        try {
            Scholarship::create($attributes);
        } catch (QueryException $exception) {
            $existing = $this->duplicateDetector->find($attributes);

            if ($existing === null) {
                throw $exception;
            }

            $this->update($existing, $attributes);

            return 'updated';
        }

        return 'created';
    }

    public function markExpired(): int
    {
        return Scholarship::query()
            ->whereNotNull('application_deadline')
            ->whereDate('application_deadline', '<', today()->toDateString())
            ->whereNotIn('status', ['expired', 'archived'])
            ->update([
                'status' => 'expired',
                'updated_at' => now(),
            ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function update(Scholarship $scholarship, array $attributes): void
    {
        if (($attributes['external_id'] ?? null) === null) {
            unset($attributes['external_id']);

            if (
                $scholarship->external_id !== null
                || ! in_array($attributes['external_id_source'] ?? null, ['ai_discovery', 'manual_admin'], true)
            ) {
                unset($attributes['external_id_source']);
            }
        }

        if ($scholarship->external_id_source === 'manual_admin') {
            unset(
                $attributes['external_id'],
                $attributes['external_id_source'],
                $attributes['verification_status'],
                $attributes['last_verified_at'],
                $attributes['status'],
            );
        }

        $scholarship->fill($attributes)->save();
    }
}
