@extends('layouts.dashboard')

@section('title', 'Saved scholarships')

@section('content')
    <div class="container py-4 py-lg-5">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <p class="sh-eyebrow mb-2">Your shortlist</p>
                <h1 class="h2 mb-1">Saved scholarships</h1>
                <p class="text-muted mb-0">Opportunities saved to your Scholarix account.</p>
            </div>
            <a href="{{ route('scholarships') }}" class="btn btn-primary">Explore opportunities</a>
        </header>

        @if(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        @if($savedScholarships->isEmpty())
            <div class="sh-empty">
                <span class="sh-gold-mark mb-3" aria-hidden="true"></span>
                <h2 class="h4">Your saved list is empty</h2>
                <p class="text-muted mb-3">Find an opportunity that fits your goals and save it here for later.</p>
                <a href="{{ route('scholarships') }}" class="btn btn-primary">Find scholarships</a>
            </div>
        @else
            <p class="text-muted mb-3">{{ $savedScholarships->count() }} saved {{ \Illuminate\Support\Str::plural('opportunity', $savedScholarships->count()) }}</p>
            <div class="row g-3">
                @foreach($savedScholarships as $scholarship)
                    <div class="col-12 col-md-6 col-xl-4">
                        @include('dashboard.partials.scholarship-card', [
                            'scholarship' => $scholarship,
                            'savedScholarshipIds' => $savedScholarshipIds,
                        ])
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection
