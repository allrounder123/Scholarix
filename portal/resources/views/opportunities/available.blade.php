@extends('layouts.dashboard')

@section('title', 'Available opportunities')
@section('description', 'Browse current, verified scholarship opportunities and official application links.')

@section('content')
    <div class="container py-4 py-lg-5">
        <header class="mb-4">
            <p class="sh-eyebrow mb-2">Verified opportunities</p>
            <h1 class="h2 mb-1">Available Opportunities</h1>
            <p class="text-muted mb-0">Browse current scholarships without entering a search.</p>
        </header>

        @if($scholarships->isEmpty())
            <div class="sh-empty">
                <span class="sh-gold-mark mb-3" aria-hidden="true"></span>
                <h2 class="h4">No available opportunities right now</h2>
                <p class="text-muted mb-0">Verified scholarships will appear here while their application deadlines are current.</p>
            </div>
        @else
            <p class="text-muted mb-3">{{ number_format($scholarships->total()) }} currently available opportunities</p>
            <div class="row g-3">
                @foreach($scholarships as $scholarship)
                    <div class="col-12 col-md-6 col-xl-4">
                        <article class="sh-card">
                            <div class="sh-card-body">
                                <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                                    <span class="badge rounded-pill sh-badge-verified">Verified source</span>
                                    <span class="small text-muted">{{ $scholarship->country ?? 'Country not stated' }}</span>
                                </div>
                                <h2 class="h5 sh-opportunity-title">{{ $scholarship->title }}</h2>
                                @if($scholarship->organization)
                                    <p class="text-muted mb-2">{{ $scholarship->organization }}</p>
                                @endif
                                @if($scholarship->description)
                                    <p class="small">{{ \Illuminate\Support\Str::limit($scholarship->description, 180) }}</p>
                                @endif
                                <dl class="small row mb-3">
                                    <dt class="col-5">Degree</dt>
                                    <dd class="col-7">{{ implode(', ', $scholarship->degree_levels ?? []) ?: 'Not stated' }}</dd>
                                    <dt class="col-5">Field</dt>
                                    <dd class="col-7">{{ implode(', ', $scholarship->academic_fields ?? []) ?: 'Not stated' }}</dd>
                                    <dt class="col-5">Funding</dt>
                                    <dd class="col-7">{{ $scholarship->funding_type ?? 'Not stated' }}</dd>
                                    <dt class="col-5">Eligibility</dt>
                                    <dd class="col-7">
                                        {{ implode(', ', $scholarship->eligible_nationalities ?? []) ?: 'See eligibility details' }}
                                    </dd>
                                    <dt class="col-5">Deadline</dt>
                                    <dd class="col-7">{{ $scholarship->application_deadline?->format('M j, Y') ?? 'Not stated' }}</dd>
                                </dl>
                                @if(($scholarship->eligibility_requirements ?? []) !== [])
                                    <p class="small text-muted"><strong>Criteria:</strong> {{ \Illuminate\Support\Str::limit(implode('; ', $scholarship->eligibility_requirements), 180) }}</p>
                                @endif
                                @if(($scholarship->benefits ?? []) !== [])
                                    <p class="small text-muted"><strong>Benefits:</strong> {{ \Illuminate\Support\Str::limit(implode(', ', $scholarship->benefits), 140) }}</p>
                                @endif
                                <div class="mt-auto d-grid gap-2">
                                    <a href="{{ route('scholarships.show', $scholarship) }}" class="btn btn-primary">View details</a>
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
                                    <a href="{{ $scholarship->source_url }}" target="_blank" rel="noopener noreferrer"
                                        class="btn btn-outline-secondary">Official source</a>
                                    @if($scholarship->official_application_url)
                                        <a href="{{ $scholarship->official_application_url }}" target="_blank"
                                            rel="noopener noreferrer" class="btn btn-outline-primary">Official application</a>
                                    @endif
                                </div>
                            </div>
                        </article>
                    </div>
                @endforeach
            </div>
            <nav class="mt-4" aria-label="Available opportunities pages">
                {{ $scholarships->links('pagination::bootstrap-5') }}
            </nav>
        @endif
    </div>
@endsection
