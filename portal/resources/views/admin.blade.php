@extends('layouts.admin')

@section('title', 'Admin monitoring')

@section('content')
    <div class="container py-4 py-lg-5">
        <header class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
            <div>
                <p class="sh-eyebrow mb-2">Scholarix operations</p>
                <h1 class="h2 mb-1">Discovery monitoring</h1>
                <p class="text-muted mb-0">Review system activity, discovery health, and scholarship records.</p>
            </div>
            <form method="POST" action="{{ route('admin.discovery.trigger') }}">
                @csrf
                <button type="submit" class="btn btn-primary">Run discovery now</button>
            </form>
        </header>

        @if(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif

        <section class="row g-3 mb-4" aria-label="Scholarship statistics">
            <div class="col-6 col-xl-3">
                <div class="sh-stat-card">
                    <span class="sh-stat-value">{{ number_format($totalScholarships) }}</span>
                    <span class="d-block small text-muted mt-1">Total discovered</span>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="sh-stat-card">
                    <span class="sh-stat-value">{{ number_format($activeScholarships) }}</span>
                    <span class="d-block small text-muted mt-1">Active opportunities</span>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="sh-stat-card">
                    <span class="sh-stat-value">{{ number_format($expiredScholarships) }}</span>
                    <span class="d-block small text-muted mt-1">Expired opportunities</span>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="sh-stat-card">
                    <span class="sh-stat-value">{{ number_format($unverifiedOrIncomplete) }}</span>
                    <span class="d-block small text-muted mt-1">Unverified or incomplete</span>
                </div>
            </div>
        </section>

        <div class="row g-4 mb-4">
            <div class="col-12 col-xl-7">
                <section class="sh-panel p-4 h-100" aria-labelledby="discovery-status-heading">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                        <div>
                            <p class="sh-eyebrow mb-1">Operations</p>
                            <h2 class="h4 mb-0" id="discovery-status-heading">Discovery status</h2>
                        </div>
                        <span class="badge rounded-pill align-self-start {{ $scheduledDiscoveryEnabled ? 'sh-badge-verified' : 'text-bg-secondary' }}">
                            Daily schedule {{ $scheduledDiscoveryEnabled ? 'enabled' : 'disabled' }}
                        </span>
                    </div>
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <div class="sh-subtle-panel h-100">
                                <span class="small text-muted">Last successful discovery</span>
                                <p class="fw-semibold mb-0">
                                    {{ $lastSuccessfulRun?->completed_at?->format('M j, Y · H:i') ?? 'No successful run recorded' }}
                                </p>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="sh-subtle-panel h-100">
                                <span class="small text-muted">Queued / running</span>
                                <p class="h4 mb-0">{{ number_format($queuedAndRunningCount) }}</p>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="sh-subtle-panel h-100">
                                <span class="small text-muted">Failed jobs</span>
                                <p class="h4 mb-0">{{ number_format($failedJobsCount) }}</p>
                            </div>
                        </div>
                    </div>
                    <p class="small text-muted mt-3 mb-0">
                        The Laravel scheduler must be running to dispatch daily discovery. A queue worker is also required when an asynchronous queue is configured.
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        @forelse($runStatusCounts as $status => $count)
                            <span class="badge rounded-pill sh-status-{{ $status }}">
                                {{ ucfirst($status) }} · {{ number_format($count) }}
                            </span>
                        @empty
                            <span class="small text-muted">No discovery runs recorded yet.</span>
                        @endforelse
                    </div>
                </section>
            </div>

            <div class="col-12 col-xl-5">
                <section class="sh-panel p-4 h-100" aria-labelledby="configuration-heading">
                    <p class="sh-eyebrow mb-1">Provider health</p>
                    <h2 class="h4 mb-2" id="configuration-heading">API configuration</h2>
                    <p class="small text-muted">Only presence is shown. Secret values are never displayed.</p>
                    <ul class="list-group list-group-flush">
                        @foreach($apiConfiguration as $provider)
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-3">
                                <span class="sh-min-w-0">
                                    <span class="d-block fw-semibold">{{ $provider['name'] }}</span>
                                    <span class="small text-muted text-break">{{ $provider['environment'] }}</span>
                                </span>
                                <span class="badge rounded-pill {{ $provider['configured'] ? 'sh-badge-verified' : 'sh-badge-warning' }}">
                                    {{ $provider['configured'] ? 'Configured' : 'Missing' }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if(collect($apiConfiguration)->contains(fn (array $provider): bool => ! $provider['configured']))
                        <div class="sh-config-note mt-3">
                            Discovery cannot run until the missing environment variables are configured.
                        </div>
                    @endif
                </section>
            </div>
        </div>

        <section class="sh-panel p-3 p-lg-4 mb-4" aria-labelledby="runs-heading">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
                <div>
                    <p class="sh-eyebrow mb-1">Recent discovery logs</p>
                    <h2 class="h4 mb-0" id="runs-heading">Run history</h2>
                </div>
                <span class="small text-muted">Latest {{ $recentRuns->count() }} runs</span>
            </div>
            @if($recentRuns->isEmpty())
                <p class="text-muted mb-0">No discovery runs have been recorded.</p>
            @else
                <div class="table-responsive">
                    <table class="table sh-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Run time</th>
                                <th scope="col">Trigger</th>
                                <th scope="col">Status</th>
                                <th scope="col">Summary</th>
                                <th scope="col">Requested by</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentRuns as $run)
                                <tr>
                                    <td class="text-nowrap">{{ $run->started_at?->format('M j, Y H:i') ?? $run->created_at->format('M j, Y H:i') }}</td>
                                    <td>{{ ucfirst($run->trigger) }}</td>
                                    <td><span class="badge rounded-pill sh-status-{{ $run->status }}">{{ ucfirst($run->status) }}</span></td>
                                    <td>
                                        <span>{{ $run->message ?? 'No run summary available.' }}</span>
                                        @if($run->status === 'succeeded')
                                            <span class="d-block small text-muted mt-1">
                                                {{ $run->queries }} queries · {{ $run->results }} results ·
                                                {{ $run->created_count }} created · {{ $run->updated_count }} updated ·
                                                {{ $run->skipped_count }} skipped · {{ $run->source_errors }} source errors ·
                                                {{ $run->expired_count }} expired
                                            </span>
                                        @endif
                                    </td>
                                    <td>{{ $run->requester?->name ?? ($run->trigger === 'manual' ? 'Former user' : 'System') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="row g-4">
            <div class="col-12 col-xl-8">
                <section class="sh-panel p-3 p-lg-4 h-100" aria-labelledby="failed-jobs-heading">
                    <p class="sh-eyebrow mb-1">Queue health</p>
                    <h2 class="h4 mb-3" id="failed-jobs-heading">Recent failed jobs</h2>
                    @if($failedJobs->isEmpty())
                        <p class="text-muted mb-0">No failed queue jobs recorded.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table sh-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col">Failed at</th>
                                        <th scope="col">Job</th>
                                        <th scope="col">Error summary</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($failedJobs as $job)
                                        <tr>
                                            <td class="text-nowrap">{{ $job->failed_at }}</td>
                                            <td class="small">{{ $job->name }}</td>
                                            <td class="small">{{ $job->safe_error }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>

            <div class="col-12 col-xl-4">
                <section class="sh-panel p-4 h-100" aria-labelledby="users-heading">
                    <p class="sh-eyebrow mb-1">Community</p>
                    <h2 class="h4 mb-3" id="users-heading">User statistics</h2>
                    <dl class="sh-user-stats mb-0">
                        <div><dt>Registered users</dt><dd>{{ number_format($totalUsers) }}</dd></div>
                        <div><dt>Students</dt><dd>{{ number_format($studentUsers) }}</dd></div>
                        <div><dt>Administrators</dt><dd>{{ number_format($adminUsers) }}</dd></div>
                    </dl>
                </section>
            </div>
        </div>
    </div>
@endsection
