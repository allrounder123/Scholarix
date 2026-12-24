<?php

namespace App\Jobs;

use App\Models\ScholarshipDiscoveryRun;
use App\Services\Scholarships\ScholarshipDiscoveryService;
use App\Services\Scholarships\ScholarshipDiscoveryRunRecorder;
use App\Services\Scholarships\ScholarshipLiveDiscoveryCoordinator;
use App\Services\Scholarships\ScholarshipWebSearchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class DiscoverScholarshipsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public ?int $runId = null,
        public string $trigger = 'scheduled',
        public ?int $requestedBy = null,
        public array $filters = [],
        public array $criteria = [],
        public ?string $cacheKey = null,
        public ?string $correlationId = null,
    ) {}

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(
        ScholarshipDiscoveryService $discovery,
        ScholarshipDiscoveryRunRecorder $runs,
        ScholarshipWebSearchService $webSearch,
        ScholarshipLiveDiscoveryCoordinator $liveDiscovery,
    ): void {
        $startedAt = microtime(true);
        $this->correlationId ??= Str::uuid()->toString();

        if ($this->cacheKey !== null) {
            $this->handleLiveDiscovery($webSearch, $liveDiscovery, $startedAt);

            return;
        }

        $run = $this->runId === null
            ? $runs->start($this->trigger, $this->requestedBy)
            : ScholarshipDiscoveryRun::query()->findOrFail($this->runId);
        $this->runId = $run->getKey();
        $runs->markRunning($run);

        try {
            $report = $discovery->discover();
            $runs->succeed($run, $report);
            Log::info('Scholarship discovery job completed.', [
                'run_id' => $run->getKey(),
                'correlation_id' => $this->correlationId,
                'execution_time_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ...$report,
            ]);
        } catch (Throwable $exception) {
            $runs->fail($run, $exception);
            Log::error('Scholarship discovery job failed.', [
                'run_id' => $run->getKey(),
                'correlation_id' => $this->correlationId,
                'execution_time_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'message' => $runs->safeErrorMessage($exception),
            ]);

            throw $exception;
        }
    }

    private function handleLiveDiscovery(
        ScholarshipWebSearchService $webSearch,
        ScholarshipLiveDiscoveryCoordinator $liveDiscovery,
        float $startedAt,
    ): void {
        $cacheKey = $this->cacheKey;

        if ($cacheKey === null) {
            return;
        }

        $liveDiscovery->markRunning($cacheKey);

        try {
            $discovery = $webSearch->searchWithReport(
                $this->filters,
                $this->criteria,
                $this->correlationId,
            );
            $results = $discovery['results']
                ->map(fn ($scholarship): array => $scholarship->attributesToArray())
                ->all();
            $liveDiscovery->markSucceeded($cacheKey, $results);
            $this->logStageReports($discovery['report'], $startedAt);
        } catch (Throwable $exception) {
            $liveDiscovery->markFailed($cacheKey, $exception);
            $safeMessage = app(ScholarshipDiscoveryRunRecorder::class)
                ->safeErrorMessage($exception);
            Log::info('Live discovery stage.', [
                'correlation_id' => $this->correlationId,
                'query_hash' => $cacheKey,
                'stage' => 'failed',
                'error' => $safeMessage,
            ]);
            Log::error('Live scholarship discovery job failed.', [
                'cache_key' => $cacheKey,
                'correlation_id' => $this->correlationId,
                'query_hash' => $cacheKey,
                'execution_time_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'message' => $safeMessage,
            ]);

            throw $exception;
        }
    }

    /**
     * @param array<string, int> $report
     */
    private function logStageReports(array $report, float $startedAt): void
    {
        $stages = [
            'tavily' => [
                'tavily_queries_executed',
                'tavily_results_returned',
            ],
            'relevance_filter' => ['relevance_rejected'],
            'official_urls' => ['official_urls_selected'],
            'tavily_extraction' => [
                'extraction_successful',
                'extraction_failed',
            ],
            'query_matching' => [
                'query_matching_passes',
                'query_matching_failures',
            ],
            'deduplication_expiration' => [
                'duplicates_skipped',
            ],
            'final_results' => ['final_live_results'],
        ];

        foreach ($stages as $stage => $fields) {
            $context = [
                'correlation_id' => $this->correlationId,
                'query_hash' => $this->cacheKey,
                'stage' => $stage,
            ];

            foreach ($fields as $field) {
                $context[$field] = $report[$field] ?? 0;
            }

            Log::info('Live discovery stage.', $context);
        }

        Log::info('Live discovery completed.', [
            'correlation_id' => $this->correlationId,
            'query_hash' => $this->cacheKey,
            'execution_time_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'final_live_results' => $report['final_live_results'] ?? 0,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->runId === null || $exception === null) {
            return;
        }

        $run = ScholarshipDiscoveryRun::query()->find($this->runId);

        if ($run !== null && $run->status !== 'succeeded') {
            app(ScholarshipDiscoveryRunRecorder::class)->fail($run, $exception);
        }
    }
}
