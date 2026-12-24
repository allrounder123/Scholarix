<div class="col-12 col-md-6 col-xl-4" data-live-source="{{ $scholarship->source_url }}">
    <article class="sh-card">
        <div class="sh-card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <span class="badge rounded-pill sh-badge-soft">{{ $scholarship->source_status ?? 'External source' }}</span>
                <span class="badge rounded-pill sh-badge-soft">Search result - not verified</span>
            </div>
            <h2 class="h5 sh-opportunity-title">{{ $scholarship->title }}</h2>
            @if($scholarship->source_domain)
                <p class="text-muted mb-3">{{ $scholarship->source_domain }}</p>
            @endif
            @if($scholarship->snippet)
                <p class="text-muted mb-3">{{ $scholarship->snippet }}</p>
            @endif
            <dl class="sh-opportunity-meta small row mb-3">
                <dt class="col-5">Country</dt>
                <dd class="col-7">{{ $scholarship->country ?? 'Not stated' }}</dd>
                <dt class="col-5">Degree</dt>
                <dd class="col-7">{{ implode(', ', $scholarship->degree_levels ?? []) ?: 'Not stated' }}</dd>
                <dt class="col-5">Funding</dt>
                <dd class="col-7">{{ $scholarship->funding_amount ?? 'Not stated' }}</dd>
                <dt class="col-5">Deadline</dt>
                <dd class="col-7">{{ $scholarship->application_deadline?->format('M j, Y') ?? 'Not stated in source' }}</dd>
            </dl>
            <div class="d-grid gap-2 mt-auto">
                @if($scholarship->source_url)
                    <a href="{{ $scholarship->source_url }}" target="_blank"
                        rel="noopener noreferrer" class="btn btn-primary">Open source</a>
                @endif
                @if($scholarship->official_application_url)
                    <a href="{{ $scholarship->official_application_url }}" target="_blank"
                        rel="noopener noreferrer" class="btn btn-outline-primary">Application page</a>
                @endif
            </div>
        </div>
    </article>
</div>
