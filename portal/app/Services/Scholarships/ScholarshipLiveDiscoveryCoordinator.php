<?php

namespace App\Services\Scholarships;

use App\Jobs\DiscoverScholarshipsJob;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class ScholarshipLiveDiscoveryCoordinator
{
    private const PENDING_TTL_MINUTES = 30;
    private const EMPTY_RESULT_TTL_MINUTES = 5;
    private const FAILED_TTL_MINUTES = 1;
    private const NON_EMPTY_RESULT_TTL_HOURS = 6;

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $criteria
     * @return array{cache_key: string, status: array<string, mixed>, results: Collection<int, array<string, mixed>>}
     */
    public function start(array $filters, array $criteria, ?int $requestedBy = null): array
    {
        $cacheKey = $this->cacheKey($filters);
        $statusKey = $this->statusKey($cacheKey);
        $status = $this->status($cacheKey);

        if (! in_array($status['state'], ['pending', 'running', 'succeeded', 'failed'], true)) {
            $lock = Cache::lock($this->dispatchLockKey($cacheKey), 10);

            if ($lock->get()) {
                try {
                    $status = $this->pendingStatus();
                    $this->putStatus($statusKey, $status, self::PENDING_TTL_MINUTES);
                    $correlationId = Str::uuid()->toString();

                    DiscoverScholarshipsJob::dispatch(
                        null,
                        'student_search',
                        $requestedBy,
                        $filters,
                        $criteria,
                        $cacheKey,
                        $correlationId,
                    );
                } catch (Throwable $exception) {
                    $status = $this->failedStatus($exception);
                    $this->putStatus($statusKey, $status, self::FAILED_TTL_MINUTES);
                } finally {
                    $lock->release();
                }
            }

            $status = $this->status($cacheKey);
        }

        return [
            'cache_key' => $cacheKey,
            'status' => $status,
            'results' => $this->resultsFor($cacheKey),
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function cacheKey(array $filters): string
    {
        $normalized = [];

        foreach ([
            'q',
            'country',
            'degree_level',
            'funding_type',
            'academic_field',
            'nationality',
            'deadline',
            'ielts',
        ] as $field) {
            $value = $filters[$field] ?? null;
            $normalized[$field] = is_string($value)
                ? $this->normalizeText($value)
                : $value;
        }

        return sha1(json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public function status(string $cacheKey): array
    {
        $status = Cache::get($this->statusKey($cacheKey));

        if (! is_array($status) || ! is_string($status['state'] ?? null)) {
            return [
                'state' => 'not_started',
                'completed' => false,
                'count' => 0,
            ];
        }

        return $status;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function resultsFor(string $cacheKey): Collection
    {
        if ($this->status($cacheKey)['state'] !== 'succeeded') {
            return collect();
        }

        $results = Cache::get($this->resultsKey($cacheKey));

        return is_array($results)
            ? collect(array_values(array_filter($results, 'is_array')))
            : collect();
    }

    public function markRunning(string $cacheKey): void
    {
        $this->putStatus($this->statusKey($cacheKey), [
            'state' => 'running',
            'completed' => false,
            'count' => 0,
        ], self::PENDING_TTL_MINUTES);
    }

    /**
     * @param array<int, array<string, mixed>> $results
     */
    public function markSucceeded(string $cacheKey, array $results): void
    {
        $ttlMinutes = $results === []
            ? self::EMPTY_RESULT_TTL_MINUTES
            : self::NON_EMPTY_RESULT_TTL_HOURS * 60;
        Cache::put(
            $this->resultsKey($cacheKey),
            $results,
            now()->addMinutes($ttlMinutes),
        );
        $this->putStatus($this->statusKey($cacheKey), [
            'state' => 'succeeded',
            'completed' => true,
            'count' => count($results),
        ], $ttlMinutes);
    }

    public function markFailed(string $cacheKey, Throwable $exception): void
    {
        $this->putStatus(
            $this->statusKey($cacheKey),
            $this->failedStatus($exception),
            self::FAILED_TTL_MINUTES,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingStatus(): array
    {
        return [
            'state' => 'pending',
            'completed' => false,
            'count' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function failedStatus(Throwable $exception): array
    {
        $message = app(ScholarshipDiscoveryRunRecorder::class)
            ->safeErrorMessage($exception);

        return [
            'state' => 'failed',
            'completed' => true,
            'count' => 0,
            'error' => 'Live web search failed: '.$message,
        ];
    }

    private function statusKey(string $cacheKey): string
    {
        return 'scholarship-live:'.$cacheKey.':status';
    }

    private function resultsKey(string $cacheKey): string
    {
        return 'scholarship-live:'.$cacheKey.':results';
    }

    private function dispatchLockKey(string $cacheKey): string
    {
        return 'scholarship-live:'.$cacheKey.':dispatch';
    }

    /**
     * @param array<string, mixed> $status
     */
    private function putStatus(string $key, array $status, int $ttlMinutes): void
    {
        Cache::put($key, $status, now()->addMinutes($ttlMinutes));
    }

    private function normalizeText(string $value): string
    {
        $normalized = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(trim($value))) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $normalized) ?? '');
    }
}
