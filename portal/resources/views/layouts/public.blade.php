@extends('layouts.app')

@section('navigation')
    <header>
        <nav class="navbar navbar-expand-lg sh-navbar">
            <div class="container">
                <a class="navbar-brand sh-brand" href="{{ route('home') }}" aria-label="Scholarix home">
                    <span class="sh-brand-mark" aria-hidden="true">S</span>
                    <span>Scholarix</span>
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#scholarixPublicNav"
                    aria-controls="scholarixPublicNav" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <div class="collapse navbar-collapse" id="scholarixPublicNav">
                    <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2 py-3 py-lg-0">
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}" href="{{ route('home') }}">Home</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('scholarships*') ? 'active' : '' }}"
                                href="{{ route('scholarships') }}">Explore Opportunities</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('about') ? 'active' : '' }}" href="{{ route('about') }}">About</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('contact') ? 'active' : '' }}" href="{{ route('contact') }}">Contact</a>
                        </li>
                        <li class="nav-item ms-lg-2">
                            <a class="nav-link" href="{{ route('login') }}">Login</a>
                        </li>
                        <li class="nav-item">
                            <a class="btn btn-primary btn-sm px-3" href="{{ route('register') }}">Sign Up</a>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
    </header>
@endsection

@section('footer')
    <footer class="sh-footer">
        <div class="container">
            <div class="row g-4 py-5">
                <div class="col-lg-5">
                    <a class="navbar-brand sh-brand sh-brand--footer" href="{{ route('home') }}">
                        <span class="sh-brand-mark" aria-hidden="true">S</span>
                        <span>Scholarix</span>
                    </a>
                    <p class="sh-footer-copy mt-3 mb-0">
                        Helping students discover verified scholarships and plan their next academic step.
                    </p>
                </div>
                <div class="col-6 col-lg-3">
                    <h2 class="sh-footer-heading">Explore</h2>
                    <a class="sh-footer-link" href="{{ route('scholarships') }}">Explore opportunities</a>
                    <a class="sh-footer-link" href="{{ route('about') }}">About Scholarix</a>
                    <a class="sh-footer-link" href="{{ route('contact') }}">Contact</a>
                </div>
                <div class="col-6 col-lg-4">
                    <h2 class="sh-footer-heading">Your account</h2>
                    <a class="sh-footer-link" href="{{ route('register') }}">Create an account</a>
                    <a class="sh-footer-link" href="{{ route('login') }}">Log in</a>
                </div>
            </div>
            <div class="sh-footer-bottom d-flex flex-wrap justify-content-between gap-2 py-3">
                <span>© {{ date('Y') }} Scholarix</span>
                <span>Opportunities sourced from their official publishers.</span>
            </div>
        </div>
    </footer>
@endsection
