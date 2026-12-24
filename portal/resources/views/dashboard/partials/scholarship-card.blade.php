<article class="sh-card">
    <div class="sh-card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
            <span class="badge rounded-pill sh-badge-verified">Verified source</span>
            <span class="small text-muted">{{ $scholarship->country ?? 'Country not stated' }}</span>
        </div>
        <h3 class="h5 sh-opportunity-title">{{ $scholarship->title }}</h3>
        @if($scholarship->organization)
            <p class="text-muted mb-2">{{ $scholarship->organization }}</p>
        @endif
        @if(filled($scholarship->recommendation_reason ?? null))
            <p class="small alert alert-light border-start border-3 border-warning py-2 px-3 mb-2">
                <strong>Why this matches:</strong> {{ $scholarship->recommendation_reason }}
            </p>
        @endif
        <p class="small mb-2 text-capitalize">
            {{ implode(', ', $scholarship->degree_levels ?? []) ?: 'Degree level not stated' }}
            @if($scholarship->funding_type)
                &middot; {{ str_replace('_', ' ', $scholarship->funding_type) }}
            @endif
        </p>
        @if(($scholarship->benefits ?? []) !== [])
            <p class="small mb-2">
                <strong>Benefits:</strong> {{ \Illuminate\Support\Str::limit(implode(', ', $scholarship->benefits), 100) }}
            </p>
        @endif
        @if(($scholarship->eligible_nationalities ?? []) !== [] || ($scholarship->eligibility_requirements ?? []) !== [])
            <p class="small text-muted mb-2">
                <strong>Eligibility:</strong>
                @if(($scholarship->eligible_nationalities ?? []) !== [])
                    {{ implode(', ', $scholarship->eligible_nationalities) }}
                @endif
                @if(($scholarship->eligibility_requirements ?? []) !== [])
                    @if(($scholarship->eligible_nationalities ?? []) !== []) · @endif
                    {{ \Illuminate\Support\Str::limit($scholarship->eligibility_requirements[0], 95) }}
                @endif
            </p>
        @endif
        <p class="small text-muted">
            Deadline: {{ $scholarship->application_deadline?->format('M j, Y') ?? 'Not stated in source' }}
        </p>
        <div class="mt-auto d-grid gap-2">
            <a href="{{ route('scholarships.show', $scholarship) }}" class="btn btn-sm btn-primary">
                View details
            </a>
            @if(in_array($scholarship->getKey(), $savedScholarshipIds, true))
                <form method="POST" action="{{ route('scholarships.unsave', $scholarship) }}" class="d-grid">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-primary">Remove saved</button>
                </form>
            @else
                <form method="POST" action="{{ route('scholarships.save', $scholarship) }}" class="d-grid">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-primary">Save scholarship</button>
                </form>
            @endif
        </div>
    </div>
</article>
