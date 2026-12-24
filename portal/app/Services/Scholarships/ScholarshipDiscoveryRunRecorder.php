<?php

namespace App\Services\Scholarships;

use App\Models\ScholarshipDiscoveryRun;
use Illuminate\Support\Str;
use Throwable;

class ScholarshipDiscoveryRunRecorder
{
    public function queue(string $trigger, ?int $requestedBy = null): ScholarshipDiscoveryRun
    {
        return ScholarshipDiscoveryRun::query()->create([
            'trigger' => $trigger,
            'requested_by' => $requestedBy,
            'status' => 'queued',
            'message' => 'Discovery job queued.',
        ]);
    }

    public function start(string $trigger, ?int $requestedBy = null): ScholarshipDiscoveryRun
    {
        $run = ScholarshipDiscoveryRun::query()->create([
            'trigger' => $trigger,
            'requested_by' => $requestedBy,
        ]);

        return $this->markRunning($run);
    }

    public function markRunning(ScholarshipDiscoveryRun $run): ScholarshipDiscoveryRun
    {
        $run->forceFill([
            'status' => 'running',
            'started_at' => now(),
            'completed_at' => null,
            'message' => 'Discovery is running.',
        ])->save();

        return $run;
    }

    /**
     * @param array{queries: int, results: int, created: int, updated: int, skipped: int, source_errors: int, expired: int} $report
     */
    public function succeed(ScholarshipDiscoveryRun $run, array $report): void
    {
        $run->forceFill([
            'status' => 'succeeded',
            'completed_at' => now(),
            'queries' => $report['queries'],
            'results' => $report['results'],
            'created_count' => $report['created'],
            'updated_count' => $report['updated'],
            'skipped_count' => $report['skipped'],
            'source_errors' => $report['source_errors'],
            'expired_count' => $report['expired'],
            'message' => sprintf(
                'Completed: %d results, %d created, %d updated, %d skipped, %d source errors, %d expired.',
                $report['results'],
                $report['created'],
                $report['updated'],
                $report['skipped'],
                $report['source_errors'],
                $report['expired'],
            ),
        ])->save();
    }

    public function fail(ScholarshipDiscoveryRun $run, Throwable $exception): void
    {
        $this->failWithMessage($run, $this->safeErrorMessage($exception));
    }

    public function failWithMessage(ScholarshipDiscoveryRun $run, string $message): void
    {
        $run->forceFill([
            'status' => 'failed',
            'completed_at' => now(),
            'message' => Str::limit($this->redact($message), 500),
        ])->save();
    }

    public function safeErrorMessage(Throwable $exception): string
    {
        $message = Str::before(trim($exception->getMessage()), "\n");

        if ($message === '') {
            $message = 'Discovery failed. Check the application logs for details.';
        }

        return Str::limit($this->redact($message), 500);
    }

    private function redact(string $message): string
    {
        $message = preg_replace(
            '/\b(api[_ -]?key|authorization|token|key)\b\s*([=:])\s*(?:Bearer\s+)?[^&\s,;]+/i',
            '$1$2[redacted]',
            $message,
        ) ?? $message;
        $message = preg_replace(
            '/([?&]|%3F|%26)key=([^&\s]+)/i',
            '$1key=[redacted]',
            $message,
        ) ?? $message;

        return preg_replace(
            '/\b(?:AIza[0-9A-Za-z_-]{20,}|tvly-[0-9A-Za-z_-]{16,})\b/',
            '[redacted]',
            $message,
        ) ?? $message;
    }
}
