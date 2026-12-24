<?php

namespace App\Http\Controllers;

use App\Jobs\DiscoverScholarshipsJob;
use App\Models\Scholarship;
use App\Models\ScholarshipDiscoveryRun;
use App\Models\User;
use App\Services\Scholarships\ScholarshipDiscoveryRunRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AdminDashboardController extends Controller
{
    public function __invoke(
        ScholarshipDiscoveryRunRecorder $runs,
    ): View {
        $incomplete = Scholarship::query()
            ->where(function (Builder $query): void {
                $query->where('verification_status', '!=', 'verified')
                    ->orWhereNull('country')
                    ->orWhereNull('degree_levels')
                    ->orWhere('degree_levels', '[]')
                    ->orWhereNull('eligible_nationalities')
                    ->orWhere('eligible_nationalities', '[]')
                    ->orWhereNull('eligibility_requirements')
                    ->orWhere('eligibility_requirements', '[]')
                    ->orWhereNull('official_application_url');
            })
            ->count();

        $runStatusCounts = ScholarshipDiscoveryRun::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $failedJobs = DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->limit(10)
            ->get(['id', 'payload', 'exception', 'failed_at'])
            ->map(function (object $job) use ($runs): object {
                $payload = json_decode($job->payload, true);
                $job->name = is_array($payload) && is_string($payload['displayName'] ?? null)
                    ? $payload['displayName']
                    : 'Unknown queued job';
                $job->safe_error = $runs->safeErrorMessage(
                    new RuntimeException($job->exception),
                );

                return $job;
            });

        return view('admin', [
            'totalScholarships' => Scholarship::query()->count(),
            'activeScholarships' => $this->availableScholarships()->count(),
            'expiredScholarships' => Scholarship::query()
                ->where(function (Builder $query): void {
                    $query->where('status', 'expired')
                        ->orWhereDate('application_deadline', '<', today()->toDateString());
                })
                ->count(),
            'unverifiedOrIncomplete' => $incomplete,
            'totalUsers' => User::query()->count(),
            'studentUsers' => User::query()->where('role', 'student')->count(),
            'adminUsers' => User::query()->where('role', 'admin')->count(),
            'runStatusCounts' => $runStatusCounts,
            'recentRuns' => ScholarshipDiscoveryRun::query()
                ->with('requester:id,name')
                ->orderByDesc('created_at')
                ->limit(10)
                ->get(),
            'lastSuccessfulRun' => ScholarshipDiscoveryRun::query()
                ->where('status', 'succeeded')
                ->orderByDesc('completed_at')
                ->first(),
            'failedJobsCount' => DB::table('failed_jobs')->count(),
            'failedJobs' => $failedJobs,
            'apiConfiguration' => [
                [
                    'name' => 'Tavily web search',
                    'environment' => 'TAVILY_API_KEY',
                    'configured' => filled(config('services.tavily.key')),
                ],
                [
                    'name' => 'Gemini extraction',
                    'environment' => 'GEMINI_API_KEY and GEMINI_MODEL',
                    'configured' => filled(config('services.gemini.key'))
                        && filled(config('services.gemini.model')),
                ],
            ],
            'scheduledDiscoveryEnabled' => (bool) config('scholarship_discovery.enabled'),
            'queuedAndRunningCount' => (int) ($runStatusCounts['queued'] ?? 0)
                + (int) ($runStatusCounts['running'] ?? 0),
        ]);
    }

    public function trigger(
        Request $request,
        ScholarshipDiscoveryRunRecorder $runs,
    ): RedirectResponse {
        $run = $runs->queue('manual', $request->user()->getKey());
        $missingConfiguration = $this->missingConfiguration();

        if ($missingConfiguration !== []) {
            $message = 'Discovery was not started. Configure: '.implode(', ', $missingConfiguration).'.';
            $runs->failWithMessage($run, $message);

            return back()->with('error', $message);
        }

        try {
            DiscoverScholarshipsJob::dispatch(
                $run->getKey(),
                'manual',
                $request->user()->getKey(),
            );
        } catch (Throwable $exception) {
            $runs->fail($run, $exception);
            $message = $runs->safeErrorMessage($exception);
            Log::error('Manual scholarship discovery dispatch failed.', [
                'run_id' => $run->getKey(),
                'message' => $message,
            ]);

            return back()->with('error', 'Discovery could not be started: '.$message);
        }

        $run->refresh();

        if ($run->status === 'failed') {
            return back()->with('error', 'Discovery failed: '.$run->message);
        }

        return back()->with(
            'status',
            $run->status === 'succeeded'
                ? 'Discovery completed. '.$run->message
                : 'Discovery run queued for processing.',
        );
    }

    private function availableScholarships(): Builder
    {
        return Scholarship::query()
            ->where('verification_status', 'verified')
            ->whereNotIn('status', ['expired', 'archived'])
            ->where(function (Builder $query): void {
                $query->whereNull('application_deadline')
                    ->orWhereDate('application_deadline', '>=', today()->toDateString());
            });
    }

    /**
     * @return array<int, string>
     */
    private function missingConfiguration(): array
    {
        $missing = [];

        if (! is_string(config('services.tavily.key')) || trim(config('services.tavily.key')) === '') {
            $missing[] = 'TAVILY_API_KEY';
        }

        if (! is_string(config('services.gemini.key')) || trim(config('services.gemini.key')) === '') {
            $missing[] = 'GEMINI_API_KEY';
        }

        if (! is_string(config('services.gemini.model')) || trim(config('services.gemini.model')) === '') {
            $missing[] = 'GEMINI_MODEL';
        }

        return $missing;
    }
}
