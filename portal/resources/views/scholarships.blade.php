@extends('layouts.dashboard')

@section('title', 'Find scholarships')
@section('description', 'Search scholarships by study level, country, subject, funding and deadline using verified records and official web sources.')

@section('content')
    <div class="container pb-5">
        <header class="sh-page-head">
            <p class="sh-eyebrow mb-2">Scholarship finder</p>
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3">
                <div>
                    <h1 class="display-6 mb-2">Find your next opportunity</h1>
                    <p class="text-muted mb-0">Search naturally, then narrow your results with practical filters.</p>
                </div>
                <span class="small text-muted">Database + live web search</span>
            </div>
        </header>

        @if(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if($liveDiscovery['status']['state'] === 'failed')
            <div class="alert alert-warning" role="status">
                {{ $liveDiscovery['status']['error'] ?? 'Live discovery failed.' }}
                Matching database results are still shown.
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <p class="fw-semibold mb-1">Please review your search fields.</p>
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="GET" action="{{ route('scholarships') }}" class="sh-filter-card mb-4">
            <div class="mb-3">
                <label for="q" class="form-label">What are you looking for?</label>
                <input id="q" name="q" type="search" class="form-control form-control-lg"
                    value="{{ $filters['q'] ?? '' }}"
                    placeholder="e.g. Fully funded master's scholarships for Pakistani students in Germany">
            </div>

            <div class="row g-3">
                <div class="col-12 col-sm-6 col-xl-3">
                    <label for="country" class="form-label">Study country</label>
                    <select id="country" name="country" class="form-select">
                        <option value="">Any country</option>
                        @foreach($countries as $country)
                            <option value="{{ $country }}" @selected(($filters['country'] ?? '') === $country)>{{ $country }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <label for="degree_level" class="form-label">Degree level</label>
                    <select id="degree_level" name="degree_level" class="form-select">
                        <option value="">Any level</option>
                        @foreach($degreeLevels as $value => $option)
                            <option value="{{ $value }}" @selected(($filters['degree_level'] ?? '') === $value)>{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <label for="funding_type" class="form-label">Funding</label>
                    <select id="funding_type" name="funding_type" class="form-select">
                        <option value="">Any funding</option>
                        @foreach($fundingTypes as $value => $option)
                            <option value="{{ $value }}" @selected(($filters['funding_type'] ?? '') === $value)>{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <label for="academic_field" class="form-label">Academic field</label>
                    <input id="academic_field" name="academic_field" class="form-control"
                        list="academic-field-options" value="{{ $filters['academic_field'] ?? '' }}"
                        placeholder="Any field">
                    <datalist id="academic-field-options">
                        @foreach($academicFields as $field)
                            <option value="{{ $field }}"></option>
                        @endforeach
                    </datalist>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <label for="nationality" class="form-label">Eligible nationality</label>
                    <select id="nationality" name="nationality" class="form-select">
                        <option value="">Any nationality</option>
                        @foreach($nationalities as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['nationality'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <label for="deadline" class="form-label">Application deadline</label>
                    <select id="deadline" name="deadline" class="form-select">
                        <option value="">Any deadline</option>
                        @foreach($deadlineFilters as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['deadline'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <label for="ielts" class="form-label">English test</label>
                    <select id="ielts" name="ielts" class="form-select">
                        <option value="">Any requirement</option>
                        @foreach($ieltsFilters as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['ielts'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <label for="sort" class="form-label">Sort results</label>
                    <select id="sort" name="sort" class="form-select">
                        <option value="relevance" @selected(($filters['sort'] ?? 'relevance') === 'relevance')>Most relevant</option>
                        <option value="deadline_soonest" @selected(($filters['sort'] ?? '') === 'deadline_soonest')>Deadline: soonest</option>
                        <option value="deadline_latest" @selected(($filters['sort'] ?? '') === 'deadline_latest')>Deadline: latest</option>
                        <option value="newest" @selected(($filters['sort'] ?? '') === 'newest')>Recently added</option>
                    </select>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-4">
                <button type="submit" class="btn btn-primary px-4">Search opportunities</button>
                <a href="{{ route('scholarships') }}" class="btn btn-outline-primary">Clear filters</a>
            </div>
        </form>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <p class="text-muted mb-0" role="status">
                <strong class="text-dark">{{ number_format($scholarships->total()) }}</strong>
                {{ Illuminate\Support\Str::plural('opportunity', $scholarships->total()) }} found
                @if(($scholarships->getOptions()['database_count'] ?? 0) > 0
                    || ($scholarships->getOptions()['live_count'] ?? 0) > 0)
                    <span class="d-block small">
                        {{ number_format($scholarships->getOptions()['database_count'] ?? 0) }}
                        verified database
                        + {{ number_format($scholarships->getOptions()['live_count'] ?? 0) }}
                        live search {{ Illuminate\Support\Str::plural('result', $scholarships->getOptions()['live_count'] ?? 0) }}
                    </span>
                @endif
            </p>
            @auth
                <a href="{{ route('saved') }}" class="small fw-semibold">View saved scholarships</a>
            @endauth
        </div>

        @if(in_array($liveDiscovery['status']['state'], ['pending', 'running'], true))
            <div id="live-discovery-status"
                class="alert alert-info"
                role="status"
                data-live-status-url="{{ route('scholarships.live-status', $liveDiscovery['cache_key']) }}">
                Searching live scholarship sources in the background. Database matches are shown now.
            </div>
        @elseif($liveDiscovery['status']['state'] === 'succeeded'
            && ($liveDiscovery['status']['count'] ?? 0) === 0
            && $scholarships->isEmpty())
            <div class="alert alert-info" role="status">
                No matching live scholarship results were found.
            </div>
        @endif

        <div id="live-results" class="row g-3 mb-4"></div>

        @if($scholarships->isEmpty()
            && ! in_array($liveDiscovery['status']['state'], ['pending', 'running'], true))
            <div class="sh-empty">
                <span class="sh-gold-mark mb-3" aria-hidden="true"></span>
                <h2 class="h4">No matching opportunities found — no matching opportunity was verified</h2>
                <p class="text-muted mx-auto mb-3 sh-copy-width">
                    No matching opportunity was verified. Try a broader query or remove a filter.
                </p>
                <a href="{{ route('opportunities.available') }}" class="btn btn-outline-primary">Browse available opportunities</a>
            </div>
        @else
            @if($scholarships->getCollection()->contains(
                fn ($scholarship): bool => $scholarship->verification_status !== 'verified'
            ))
                <p class="small text-muted mb-3">
                    Live search results are not verified. Confirm details and deadlines at the source.
                </p>
            @endif
            <div class="row g-3">
                @foreach($scholarships as $scholarship)
                    <div class="col-12 col-md-6 col-xl-4">
                        <article class="sh-card">
                            <div class="sh-card-body">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                    @if($scholarship->verification_status === 'verified')
                                        <span class="badge rounded-pill sh-badge-verified">Verified in Scholarix</span>
                                    @elseif($scholarship->source_status)
                                        <span class="badge rounded-pill sh-badge-soft">{{ $scholarship->source_status }}</span>
                                    @else
                                        <span class="badge rounded-pill sh-badge-soft">Pending verification</span>
                                    @endif
                                    <span class="badge rounded-pill sh-badge-soft">
                                        {{ $scholarship->source_status
                                            ? 'Search result - not verified'
                                            : ($scholarship->status === 'pending_verification'
                                            ? 'Availability unconfirmed'
                                            : str_replace('_', ' ', ucfirst($scholarship->status))) }}
                                    </span>
                                </div>
                                <h2 class="h5 sh-opportunity-title">{{ $scholarship->title }}</h2>
                                @if($scholarship->organization)
                                    <p class="text-muted mb-3">{{ $scholarship->organization }}</p>
                                @endif
                                <dl class="sh-opportunity-meta small row mb-3">
                                    <dt class="col-5">Country</dt>
                                    <dd class="col-7">{{ $scholarship->country ?? 'Not stated' }}</dd>
                                    <dt class="col-5">Degree</dt>
                                    <dd class="col-7">{{ implode(', ', $scholarship->degree_levels ?? []) ?: 'Not stated' }}</dd>
                                    <dt class="col-5">Funding</dt>
                                    <dd class="col-7">{{ $scholarship->funding_type ? str_replace('_', ' ', $scholarship->funding_type) : 'Not stated' }}</dd>
                                    <dt class="col-5">Deadline</dt>
                                    <dd class="col-7">{{ $scholarship->application_deadline?->format('M j, Y') ?? 'Not stated in source' }}</dd>
                                </dl>
                                <div class="d-grid gap-2 mt-auto">
                                    @if($scholarship->exists)
                                        <a href="{{ route('scholarships.show', $scholarship) }}" class="btn btn-primary">
                                            View scholarship
                                        </a>
                                        @auth
                                            @if(in_array($scholarship->getKey(), $savedScholarshipIds, true))
                                                <form method="POST" action="{{ route('scholarships.unsave', $scholarship) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-outline-primary w-100">Remove from saved</button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('scholarships.save', $scholarship) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline-primary w-100">Save scholarship</button>
                                                </form>
                                            @endif
                                        @endauth
                                    @elseif($scholarship->source_url)
                                        <a href="{{ $scholarship->source_url }}" target="_blank"
                                            rel="noopener noreferrer" class="btn btn-primary">
                                            {{ $scholarship->source_status ? 'Open source' : 'Review official source' }}
                                        </a>
                                    @endif
                                    @if($scholarship->source_url && $scholarship->exists)
                                        <a href="{{ $scholarship->source_url }}" target="_blank"
                                            rel="noopener noreferrer" class="btn btn-outline-primary">
                                            Official source
                                        </a>
                                    @endif
                                    @if($scholarship->official_application_url)
                                        <a href="{{ $scholarship->official_application_url }}" target="_blank"
                                            rel="noopener noreferrer" class="btn btn-outline-primary">
                                            {{ $scholarship->source_status ? 'Application page' : 'Official application' }}
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </article>
                    </div>
                @endforeach
            </div>

            <nav class="mt-4" aria-label="Scholarship results pages">
                {{ $scholarships->links('pagination::bootstrap-5') }}
            </nav>
        @endif
    </div>

    @if(in_array($liveDiscovery['status']['state'], ['pending', 'running'], true))
        <script>
            (() => {
                const statusElement = document.getElementById('live-discovery-status');
                const resultsElement = document.getElementById('live-results');
                const statusUrl = statusElement?.dataset.liveStatusUrl;

                if (!statusElement || !resultsElement || !statusUrl) {
                    return;
                }

                let attempts = 0;
                const maxAttempts = 30;

                const poll = () => {
                    attempts++;

                    fetch(statusUrl, {
                        headers: {'Accept': 'application/json'},
                        credentials: 'same-origin',
                    })
                        .then(response => response.ok ? response.json() : Promise.reject())
                        .then(data => {
                            if (data.state === 'succeeded') {
                                statusElement.textContent = data.count > 0
                                    ? `${data.count} live scholarship search result${data.count === 1 ? '' : 's'} found.`
                                    : 'No matching live scholarship results were found.';
                                statusElement.classList.replace('alert-info', 'alert-success');

                                if (data.html) {
                                    resultsElement.insertAdjacentHTML('beforeend', data.html);
                                }

                                return;
                            }

                            if (data.state === 'failed') {
                                statusElement.textContent = data.error
                                    ? `${data.error} Matching database results are still shown.`
                                    : 'Live discovery failed. Matching database results are still shown.';
                                statusElement.classList.replace('alert-info', 'alert-warning');

                                return;
                            }

                            if (attempts >= maxAttempts) {
                                statusElement.textContent = 'Live discovery is still running. Matching database results are still shown.';
                                statusElement.classList.replace('alert-info', 'alert-warning');

                                return;
                            }

                            window.setTimeout(poll, 2000);
                        })
                        .catch(() => {
                            if (attempts >= maxAttempts) {
                                statusElement.textContent = 'Live discovery status is unavailable. Matching database results are still shown.';
                                statusElement.classList.replace('alert-info', 'alert-warning');

                                return;
                            }

                            window.setTimeout(poll, 2000);
                        });
                };

                poll();
            })();
        </script>
    @endif
@endsection
