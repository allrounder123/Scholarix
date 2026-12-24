<?php

namespace App\Console\Commands;

use App\Services\Scholarships\ScholarshipDiscoveryService;
use App\Services\Scholarships\ScholarshipDiscoveryRunRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class DiscoverScholarshipsCommand extends Command
{
    protected $signature = 'scholarships:discover {--query=* : Add focused web search queries}';

    protected $description = 'Discover and verify scholarship opportunities from official sources';

    public function handle(
        ScholarshipDiscoveryService $discovery,
        ScholarshipDiscoveryRunRecorder $runs,
    ): int
    {
        $run = $runs->start('command');

        try {
            $queries = $this->option('query');
            $report = $discovery->discover($queries === [] ? null : $queries);
        } catch (Throwable $exception) {
            $runs->fail($run, $exception);
            $message = $runs->safeErrorMessage($exception);
            Log::error('Scholarship discovery command failed.', [
                'run_id' => $run->getKey(),
                'message' => $message,
            ]);
            $this->error($message);

            return self::FAILURE;
        }

        $runs->succeed($run, $report);
        $this->info(sprintf(
            'Discovery complete: %d queries, %d results, %d created, %d updated, %d skipped, %d source errors, %d expired.',
            $report['queries'],
            $report['results'],
            $report['created'],
            $report['updated'],
            $report['skipped'],
            $report['source_errors'],
            $report['expired'],
        ));

        return self::SUCCESS;
    }
}
