@extends('layouts.dashboard')

@section('title', 'Student dashboard')

@section('content')
    <div class="container py-4 py-xl-5">
        @if(session('status'))
            <div class="alert alert-success sh-dashboard-alert" role="status">{{ session('status') }}</div>
        @endif

        <header class="sh-dashboard-welcome mb-4 mb-xl-5">
            <div class="row align-items-center g-4">
                <div class="col-12 col-lg-7">
                    <p class="sh-eyebrow mb-2">Student dashboard</p>
                    <h1 class="sh-dashboard-title mb-2">Welcome back, {{ $student->name }}</h1>
                    <p class="sh-dashboard-intro mb-3">
                        Your scholarship matches, saved opportunities and upcoming dates, all in one place.
                    </p>
                    <a href="{{ route('scholarships') }}" class="btn btn-primary">
                        Find scholarships
                    </a>
                </div>
                <div class="col-12 col-lg-5">
                    <div class="sh-dashboard-progress">
                        <div class="d-flex justify-content-between align-items-center gap-3 mb-2">
                            <span class="fw-semibold">Profile strength</span>
                            <span class="sh-dashboard-progress-value">{{ $profileCompletionPercent }}%</span>
                        </div>
                        <div class="progress sh-dashboard-progress-track" role="progressbar"
                            aria-label="Profile completeness"
                            aria-valuenow="{{ $profileCompletionPercent }}"
                            aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar" style="width: {{ $profileCompletionPercent }}%"></div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center gap-2 mt-2">
                            <span class="small text-muted">
                                {{ $completedProfileFields }} of {{ $totalProfileFields }} profile sections complete
                            </span>
                            <a href="{{ route('dashboard.preferences') }}" class="small fw-semibold text-nowrap">
                                Refine profile
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <section class="row g-3 mb-4 mb-xl-5" aria-label="Your scholarship activity">
            <div class="col-12 col-sm-4">
                <div class="sh-dashboard-stat">
                    <span class="sh-dashboard-stat-label">Personalized matches</span>
                    <span class="sh-dashboard-stat-value">{{ $recommendations->count() }}</span>
                    <span class="sh-dashboard-stat-note">Selected for your profile</span>
                </div>
            </div>
            <div class="col-12 col-sm-4">
                <div class="sh-dashboard-stat">
                    <span class="sh-dashboard-stat-label">Saved scholarships</span>
                    <span class="sh-dashboard-stat-value">{{ $savedScholarshipCount }}</span>
                    <span class="sh-dashboard-stat-note">In your personal shortlist</span>
                </div>
            </div>
            <div class="col-12 col-sm-4">
                <div class="sh-dashboard-stat">
                    <span class="sh-dashboard-stat-label">Deadlines ahead</span>
                    <span class="sh-dashboard-stat-value">{{ $upcomingDeadlineCount }}</span>
                    <span class="sh-dashboard-stat-note">Within the next 30 days</span>
                </div>
            </div>
        </section>

        <section id="recommendations" class="sh-dashboard-panel mb-4 mb-xl-5"
            aria-labelledby="recommendations-heading">
            <div class="sh-dashboard-section-heading">
                <div>
                    <p class="sh-eyebrow mb-1">Matched to your profile</p>
                    <h2 class="h3 mb-0" id="recommendations-heading">Recommended scholarships</h2>
                </div>
                <a href="{{ route('scholarships') }}" class="btn btn-sm btn-outline-primary">
                    Explore scholarships
                </a>
            </div>

            @if($recommendations->isEmpty())
                <div class="sh-dashboard-empty">
                    <span class="sh-dashboard-empty-mark" aria-hidden="true">S</span>
                    <h3 class="h5 mb-2">
                        {{ $hasRecommendationProfile ? 'No matches just yet' : "Let's tailor your matches" }}
                    </h3>
                    <p class="text-muted mb-3">
                        @if(! $hasRecommendationProfile)
                            Add your academic preferences to see opportunities selected for you.
                        @else
                            No published opportunities currently match your saved profile. You can update your preferences or browse all available opportunities.
                        @endif
                    </p>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="{{ route('dashboard.preferences') }}" class="btn btn-sm btn-outline-primary">
                            Update preferences
                        </a>
                        <a href="{{ route('opportunities.available') }}" class="btn btn-sm btn-primary">
                            Browse available opportunities
                        </a>
                    </div>
                </div>
            @else
                <div class="row g-3">
                    @foreach($recommendations->take(3) as $scholarship)
                        <div class="col-12 col-md-6 col-xl-4">
                            @include('dashboard.partials.scholarship-card', [
                                'scholarship' => $scholarship,
                                'savedScholarshipIds' => $savedScholarshipIds,
                            ])
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="row g-4">
            <div class="col-12 col-xl-7">
                <section id="deadlines" class="sh-dashboard-panel h-100"
                    aria-labelledby="deadlines-heading">
                    <div class="sh-dashboard-section-heading">
                        <div>
                            <p class="sh-eyebrow mb-1">Keep on track</p>
                            <h2 class="h4 mb-0" id="deadlines-heading">Upcoming deadlines</h2>
                        </div>
                        <span class="sh-dashboard-count">
                            {{ $upcomingDeadlineCount }}
                            {{ \Illuminate\Support\Str::plural('deadline', $upcomingDeadlineCount) }} in 30 days
                        </span>
                    </div>
                    @if($upcomingDeadlines->isEmpty())
                        <div class="sh-dashboard-compact-empty">
                            <p class="text-muted mb-2">No application deadlines in the next 30 days.</p>
                            <a href="{{ route('opportunities.available') }}" class="small fw-semibold">
                                Browse available opportunities
                            </a>
                        </div>
                    @else
                        <div class="sh-dashboard-list">
                            @foreach($upcomingDeadlines as $scholarship)
                                <a href="{{ route('scholarships.show', $scholarship) }}"
                                    class="sh-dashboard-deadline">
                                    <span class="sh-dashboard-deadline-title">{{ $scholarship->title }}</span>
                                    <span class="sh-dashboard-deadline-date">
                                        {{ $scholarship->application_deadline->format('M j') }}
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </section>
            </div>

            <div class="col-12 col-xl-5">
                <section id="saved" class="sh-dashboard-panel h-100"
                    aria-labelledby="saved-heading">
                    <div class="sh-dashboard-section-heading">
                        <div>
                            <p class="sh-eyebrow mb-1">Your shortlist</p>
                            <h2 class="h4 mb-0" id="saved-heading">Saved scholarships</h2>
                        </div>
                        <a href="{{ route('saved') }}" class="btn btn-sm btn-outline-primary">View all</a>
                    </div>
                    @if($savedScholarships->isEmpty())
                        <div class="sh-dashboard-compact-empty">
                            <p class="text-muted mb-2">Your shortlist is ready when you are.</p>
                            <a href="{{ route('scholarships') }}" class="small fw-semibold">Find scholarships</a>
                        </div>
                    @else
                        <div class="sh-dashboard-list">
                            @foreach($savedScholarships as $scholarship)
                                <div class="sh-dashboard-saved">
                                    <div class="min-w-0">
                                        <a class="sh-dashboard-saved-title"
                                            href="{{ route('scholarships.show', $scholarship) }}">
                                            {{ $scholarship->title }}
                                        </a>
                                        <span class="sh-dashboard-saved-meta">
                                            {{ $scholarship->country ?? 'Country not stated' }}
                                            @if($scholarship->application_deadline)
                                                &middot; Due {{ $scholarship->application_deadline->format('M j') }}
                                            @endif
                                        </span>
                                    </div>
                                    <form method="POST" action="{{ route('scholarships.unsave', $scholarship) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-secondary"
                                            aria-label="Remove {{ $scholarship->title }} from saved scholarships">
                                            Remove
                                        </button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            </div>
        </div>
    </div>
@endsection
