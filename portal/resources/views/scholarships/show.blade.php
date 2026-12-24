@extends('layouts.dashboard')

@section('title', $scholarship->title)
@section('description', 'Scholarship details, eligibility, deadlines and official source information.')

@section('content')
    <div class="container py-4 py-lg-5">
        <nav aria-label="Breadcrumb" class="mb-3">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('scholarships') }}">Scholarships</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ \Illuminate\Support\Str::limit($scholarship->title, 48) }}</li>
            </ol>
        </nav>

        @if(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        <article>
            <header class="sh-details-header mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div class="flex-grow-1">
                        <p class="sh-eyebrow mb-2">
                            {{ str_replace('_', ' ', ucfirst($scholarship->verification_status)) }} source
                        </p>
                        <h1 class="display-6 fw-bold mb-2">{{ $scholarship->title }}</h1>
                        @if($scholarship->organization)
                            <p class="text-muted fs-5 mb-0">{{ $scholarship->organization }}</p>
                        @endif
                    </div>
                    <span class="badge rounded-pill sh-badge-soft">{{ str_replace('_', ' ', ucfirst($scholarship->status)) }}</span>
                </div>

                <div class="d-flex flex-wrap gap-2 mt-4">
                    @if($scholarship->official_application_url)
                        <a href="{{ $scholarship->official_application_url }}" target="_blank" rel="noopener noreferrer"
                            class="btn btn-light">Visit official application</a>
                    @else
                        <span class="align-self-center text-white-50 small">Application link not stated in source</span>
                    @endif
                    @auth
                        @if($isSaved)
                            <form method="POST" action="{{ route('scholarships.unsave', $scholarship) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-light">Remove from saved</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('scholarships.save', $scholarship) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-light">Save scholarship</button>
                            </form>
                        @endif
                    @else
                        <a href="{{ route('login') }}" class="btn btn-outline-light">Log in to save</a>
                    @endauth
                    <a href="{{ $scholarship->source_url }}" target="_blank" rel="noopener noreferrer"
                        class="btn btn-outline-light">Open original source</a>
                </div>
            </header>

            <div class="row g-4">
                <div class="col-lg-8">
                    <section class="sh-panel p-4 p-lg-5 mb-4">
                        <p class="sh-eyebrow mb-2">Opportunity overview</p>
                        <h2 class="h4 mb-3">About this scholarship</h2>
                        <p class="mb-0">{{ $scholarship->description ?: 'A description was not available in the published source.' }}</p>
                    </section>

                    <section class="sh-panel p-4 p-lg-5 mb-4">
                        <p class="sh-eyebrow mb-2">Who can apply</p>
                        <h2 class="h4 mb-3">Eligibility</h2>
                        <div class="row g-4">
                            <div class="col-12">
                                @if(($scholarship->eligible_nationalities ?? []) !== [])
                                    <p><strong>Eligible nationalities:</strong> {{ implode(', ', $scholarship->eligible_nationalities) }}</p>
                                @endif
                                @if(($scholarship->eligibility_requirements ?? []) !== [])
                                    <h3 class="h6 text-uppercase text-muted">Source-stated requirements</h3>
                                    <ul class="mb-0">
                                        @foreach($scholarship->eligibility_requirements as $requirement)
                                            <li class="mb-2">{{ $requirement }}</li>
                                        @endforeach
                                    </ul>
                                @elseif(($scholarship->eligible_nationalities ?? []) === [])
                                    <p class="text-muted mb-0">Specific eligibility details were not stated in the available source information.</p>
                                @endif
                            </div>
                        </div>
                    </section>

                    <section class="sh-panel p-4 p-lg-5 mb-4">
                        <p class="sh-eyebrow mb-2">Award information</p>
                        <h2 class="h4 mb-3">Funding and benefits</h2>
                        <div class="row g-4">
                            <div class="col-md-6">
                                <h3 class="h6 text-uppercase text-muted">Funding type</h3>
                                <p class="mb-0">{{ $scholarship->funding_type ? str_replace('_', ' ', $scholarship->funding_type) : 'Not stated in available source details.' }}</p>
                            </div>
                            <div class="col-md-6">
                                <h3 class="h6 text-uppercase text-muted">Benefits</h3>
                                @if(($scholarship->benefits ?? []) !== [])
                                    <ul class="mb-0">
                                        @foreach($scholarship->benefits as $benefit)
                                            <li class="mb-2">{{ $benefit }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    <p class="text-muted mb-0">Benefits were not stated in the available source details.</p>
                                @endif
                            </div>
                        </div>
                    </section>

                    <section class="sh-panel p-4 p-lg-5 mb-4">
                        <p class="sh-eyebrow mb-2">Academic fit</p>
                        <h2 class="h4 mb-3">Academic and language requirements</h2>
                        <dl class="row mb-0">
                            <dt class="col-sm-4">Degree level</dt>
                            <dd class="col-sm-8">{{ implode(', ', $scholarship->degree_levels ?? []) ?: 'Not stated in available source details.' }}</dd>
                            <dt class="col-sm-4">Academic fields</dt>
                            <dd class="col-sm-8">{{ implode(', ', $scholarship->academic_fields ?? []) ?: 'Not stated in available source details.' }}</dd>
                            <dt class="col-sm-4">Language tests</dt>
                            <dd class="col-sm-8">
                                @if($languageRequirements !== [])
                                    <ul class="mb-0">
                                        @foreach($languageRequirements as $requirement)
                                            <li>{{ $requirement }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    Not stated in available source details.
                                @endif
                            </dd>
                        </dl>
                    </section>

                    <section class="sh-panel p-4 p-lg-5 mb-4">
                        <h2 class="h4 mb-3">Required documents</h2>
                        @if($requiredDocuments !== [])
                            <ul class="mb-0">
                                @foreach($requiredDocuments as $document)
                                    <li class="mb-2">{{ $document }}</li>
                                @endforeach
                            </ul>
                        @else
                            <p class="text-muted mb-0">Not stated in available source details.</p>
                        @endif
                    </section>

                    <section class="sh-panel p-4 p-lg-5">
                        <h2 class="h4 mb-3">Application procedure</h2>
                        @if($applicationProcedure !== [])
                            @foreach($applicationProcedure as $step)
                                <p class="mb-2">{{ $step }}</p>
                            @endforeach
                        @else
                            <p class="text-muted mb-0">Not stated in available source details.</p>
                        @endif
                    </section>
                </div>

                <aside class="col-lg-4">
                    <section class="sh-panel p-4 mb-4">
                        <p class="sh-eyebrow mb-2">At a glance</p>
                        <h2 class="h5 mb-3">Key details</h2>
                        <dl class="sh-opportunity-meta mb-0">
                            <dt class="mb-1">Study country</dt>
                            <dd class="mb-3">{{ $scholarship->country ?? 'Not stated in source' }}</dd>
                            <dt class="mb-1">Degree level</dt>
                            <dd class="mb-3">{{ implode(', ', $scholarship->degree_levels ?? []) ?: 'Not stated in source' }}</dd>
                            <dt class="mb-1">Academic fields</dt>
                            <dd class="mb-3">{{ implode(', ', $scholarship->academic_fields ?? []) ?: 'Not stated in source' }}</dd>
                            <dt class="mb-1">Funding type</dt>
                            <dd class="mb-3">{{ $scholarship->funding_type ? str_replace('_', ' ', $scholarship->funding_type) : 'Not stated in source' }}</dd>
                            <dt class="mb-1">Application opens</dt>
                            <dd class="mb-3">{{ $scholarship->application_opening_date?->format('M j, Y') ?? 'Not stated in source' }}</dd>
                            <dt class="mb-1">Application deadline</dt>
                            <dd class="mb-0">{{ $scholarship->application_deadline?->format('M j, Y') ?? 'Not stated in source' }}</dd>
                        </dl>
                    </section>

                    <section class="sh-panel p-4">
                        <h2 class="h6 mb-2">Source and verification</h2>
                        @if($scholarship->official_application_url)
                            <p class="small text-muted mb-1">Official application URL</p>
                            <a class="sh-source-url d-block mb-3" href="{{ $scholarship->official_application_url }}"
                                target="_blank" rel="noopener noreferrer">{{ $scholarship->official_application_url }}</a>
                        @endif
                        <p class="small text-muted mb-1">Original source</p>
                        <a class="sh-source-url d-block mb-3" href="{{ $scholarship->source_url }}"
                            target="_blank" rel="noopener noreferrer">{{ $scholarship->source_url }}</a>
                        <p class="small text-muted mb-1">Last source verification</p>
                        <p class="mb-0">{{ $scholarship->last_verified_at?->format('M j, Y') ?? 'Not recorded' }}</p>
                    </section>
                </aside>
            </div>
        </article>
    </div>
@endsection
