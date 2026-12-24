@extends('layouts.public')

@section('title', 'Scholarship discovery')
@section('description', 'Search verified scholarships and educational opportunities matched to your goals.')

@section('content')
    <section class="sh-hero">
        <div class="container sh-hero-content">
            <div class="row align-items-center g-5">
                <div class="col-lg-8 text-center text-lg-start">
                    <p class="sh-eyebrow mb-3">Make your next move count</p>
                    <h1>Find the scholarship that fits your future.</h1>
                    <p class="sh-hero-copy mx-lg-0">
                        Search opportunities from universities, governments and trusted organizations.
                        Tell us what you need in your own words.
                    </p>

                    <form method="GET" action="{{ route('scholarships') }}" class="sh-search-panel">
                        <label class="visually-hidden" for="home-scholarship-search">Describe the scholarship you are looking for</label>
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input id="home-scholarship-search" type="search" name="q" class="form-control"
                                    placeholder="e.g. Fully funded master's scholarships in Germany"
                                    autocomplete="off">
                            </div>
                            <div class="col-auto">
                                <button type="submit" class="btn btn-primary px-4">Search scholarships</button>
                            </div>
                        </div>
                    </form>

                    <p class="sh-hero-note mt-3 mb-0">
                        <strong>Search naturally.</strong> Filter by country, study level, field, funding and deadlines.
                    </p>
                    @guest
                        <div class="d-flex flex-wrap justify-content-center justify-content-lg-start gap-2 mt-4">
                            <a href="{{ route('register') }}" class="btn btn-light">Create a free account</a>
                            <a href="{{ route('about') }}" class="btn btn-outline-light">How it works</a>
                        </div>
                    @endguest
                </div>

                <div class="col-lg-4 d-none d-lg-block">
                    <div class="sh-hero-aside">
                        <p class="sh-eyebrow mb-2">Scholarix keeps it clear</p>
                        <div class="sh-hero-aside-item"><span class="sh-hero-check" aria-hidden="true">✓</span>Source-backed opportunity details</div>
                        <div class="sh-hero-aside-item"><span class="sh-hero-check" aria-hidden="true">✓</span>Eligibility and deadlines in one place</div>
                        <div class="sh-hero-aside-item"><span class="sh-hero-check" aria-hidden="true">✓</span>Save opportunities to your account</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="sh-section" id="opportunities">
        <div class="container">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
                <div class="sh-section-heading mx-0">
                    <p class="sh-eyebrow mb-2">Recently verified</p>
                    <h2 class="mb-2">Explore real opportunities</h2>
                    <p class="mb-0">Browse current records sourced from official publishers.</p>
                </div>
                <a href="{{ route('scholarships') }}" class="btn btn-outline-primary">View all scholarships</a>
            </div>

            @if($featuredScholarships->isEmpty())
                <div class="sh-empty">
                    <span class="sh-gold-mark mb-3" aria-hidden="true"></span>
                    <h3 class="h5">New opportunities are on their way</h3>
                    <p class="text-muted mb-3">No verified opportunities are available yet. Search the catalogue or check back later.</p>
                    <a href="{{ route('scholarships') }}" class="btn btn-primary">Search the catalogue</a>
                </div>
            @else
                <div class="row g-3">
                    @foreach($featuredScholarships as $scholarship)
                        <div class="col-md-6 col-xl-4">
                            <article class="sh-card">
                                <div class="sh-card-body">
                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                                        <span class="badge rounded-pill sh-badge-verified">Source verified</span>
                                        <span class="small text-muted">{{ $scholarship->country ?? 'Country not stated' }}</span>
                                    </div>
                                    <h3 class="h5 sh-opportunity-title">{{ $scholarship->title }}</h3>
                                    @if($scholarship->organization)
                                        <p class="text-muted mb-3">{{ $scholarship->organization }}</p>
                                    @endif
                                    <dl class="sh-opportunity-meta small row mb-3">
                                        <dt class="col-5">Degree</dt>
                                        <dd class="col-7">{{ implode(', ', $scholarship->degree_levels ?? []) ?: 'Not stated' }}</dd>
                                        <dt class="col-5">Funding</dt>
                                        <dd class="col-7">{{ $scholarship->funding_type ? str_replace('_', ' ', $scholarship->funding_type) : 'Not stated' }}</dd>
                                        <dt class="col-5">Deadline</dt>
                                        <dd class="col-7">{{ $scholarship->application_deadline?->format('M j, Y') ?? 'Not stated' }}</dd>
                                    </dl>
                                    <a href="{{ route('scholarships.show', $scholarship) }}" class="btn btn-outline-primary mt-auto">
                                        View opportunity
                                    </a>
                                </div>
                            </article>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="sh-section pt-0">
        <div class="container">
            <div class="sh-section-heading text-center mb-4">
                <p class="sh-eyebrow mb-2">A clearer way to search</p>
                <h2 class="mb-2">From discovery to your shortlist</h2>
                <p class="mb-0">Scholarix organizes published opportunities so you can focus on the next step.</p>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <article class="sh-info-card">
                        <span class="sh-step-number mb-3">01</span>
                        <h3 class="h5">Search your way</h3>
                        <p class="text-muted mb-0">Describe your study level, subject or destination in plain language and refine with practical filters.</p>
                    </article>
                </div>
                <div class="col-md-4">
                    <article class="sh-info-card">
                        <span class="sh-step-number mb-3">02</span>
                        <h3 class="h5">Review source-backed details</h3>
                        <p class="text-muted mb-0">Discovery combines public source information with structured extraction and validation checks.</p>
                    </article>
                </div>
                <div class="col-md-4">
                    <article class="sh-info-card">
                        <span class="sh-step-number mb-3">03</span>
                        <h3 class="h5">Keep track of next steps</h3>
                        <p class="text-muted mb-0">Save opportunities, compare deadlines and use your profile to surface relevant matches.</p>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <section class="sh-section pt-0">
        <div class="container">
            <div class="sh-callout p-4 p-lg-5">
                <div class="row align-items-center g-3">
                    <div class="col-lg-8">
                        <p class="sh-eyebrow mb-2">Build your shortlist</p>
                        <h2 class="h3 mb-2">A little preparation can open a lot of doors.</h2>
                        <p class="text-muted mb-0">Create an account to save opportunities and receive recommendations based on your academic preferences.</p>
                    </div>
                    <div class="col-lg-4 text-lg-end">
                        @auth
                            <a href="{{ route('dashboard') }}" class="btn btn-primary">Go to your dashboard</a>
                        @else
                            <a href="{{ route('register') }}" class="btn btn-primary">Get started</a>
                        @endauth
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
