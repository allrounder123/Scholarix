@extends('layouts.public')

@section('title', 'About Scholarix')
@section('description', 'Learn how Scholarix organizes source-backed scholarship information.')

@section('content')
    <section class="sh-hero">
        <div class="container sh-hero-content text-center">
            <p class="sh-eyebrow mb-3">About Scholarix</p>
            <h1 class="mx-auto">More clarity between you and your next opportunity.</h1>
            <p class="sh-hero-copy">A focused way to discover scholarships, understand eligibility and keep important dates in view.</p>
        </div>
    </section>

    <section class="sh-section">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-9">
                    <div class="sh-panel p-4 p-lg-5">
                        <p class="sh-eyebrow mb-2">Our purpose</p>
                        <h2 class="h3 mb-3">Make opportunity information easier to use.</h2>
                        <p class="text-muted mb-0">
                            Scholarship details are spread across university, government and organization websites.
                            Scholarix brings published opportunity information into one searchable catalogue, preserving
                            source links so students can review the original terms before applying.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="sh-section pt-0">
        <div class="container">
            <div class="sh-section-heading text-center mb-4">
                <p class="sh-eyebrow mb-2">How we work</p>
                <h2 class="mb-2">Discovery with source context</h2>
                <p class="mb-0">Automation helps organize information; the official publisher remains the authority.</p>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <article class="sh-info-card">
                        <span class="sh-step-number mb-3">01</span>
                        <h3 class="h5">Find public sources</h3>
                        <p class="text-muted mb-0">The discovery system searches for opportunities and prioritizes official publishers.</p>
                    </article>
                </div>
                <div class="col-md-4">
                    <article class="sh-info-card">
                        <span class="sh-step-number mb-3">02</span>
                        <h3 class="h5">Structure and validate</h3>
                        <p class="text-muted mb-0">AI-assisted extraction is checked against accessible source information before records are stored.</p>
                    </article>
                </div>
                <div class="col-md-4">
                    <article class="sh-info-card">
                        <span class="sh-step-number mb-3">03</span>
                        <h3 class="h5">Confirm before applying</h3>
                        <p class="text-muted mb-0">Use the official application link and confirm current eligibility and deadlines with the provider.</p>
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
                        <h2 class="h3 mb-2">Ready to explore?</h2>
                        <p class="text-muted mb-0">Search verified opportunities or create an account to save your shortlist.</p>
                    </div>
                    <div class="col-lg-4 d-flex flex-wrap gap-2 justify-content-lg-end">
                        <a href="{{ route('scholarships') }}" class="btn btn-primary">Find scholarships</a>
                        @guest
                            <a href="{{ route('register') }}" class="btn btn-outline-primary">Join Scholarix</a>
                        @endguest
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
