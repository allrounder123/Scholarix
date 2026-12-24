@extends('layouts.app')

@section('navigation')
    <header>
        <nav class="navbar navbar-expand-lg sh-navbar">
            <div class="container">
                <a class="navbar-brand sh-brand order-1" href="{{ route('dashboard') }}" aria-label="Scholarix dashboard">
                    <span class="sh-brand-mark" aria-hidden="true">S</span>
                    <span>Scholarix</span>
                </a>
                <button class="navbar-toggler order-2 d-lg-none" type="button" data-bs-toggle="collapse"
                    data-bs-target="#scholarixDashboardNav" aria-controls="scholarixDashboardNav"
                    aria-expanded="false" aria-label="Toggle dashboard navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <div class="dropdown order-3 order-lg-3 ms-auto ms-lg-3">
                    <button class="btn btn-link sh-account-toggle d-flex align-items-center gap-2"
                        type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Open profile menu">
                        <span class="sh-user-avatar" aria-hidden="true">
                            {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                        </span>
                        <span class="d-none d-lg-inline fw-semibold">{{ auth()->user()->name }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item" href="{{ route('dashboard.preferences') }}">Academic Preferences</a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item">Logout</button>
                            </form>
                        </li>
                    </ul>
                </div>

                <div class="collapse navbar-collapse order-4 order-lg-2" id="scholarixDashboardNav">
                    <ul class="navbar-nav me-lg-auto align-items-lg-center gap-lg-2 py-3 py-lg-0">
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"
                                href="{{ route('dashboard') }}">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('scholarships*') ? 'active' : '' }}"
                                href="{{ route('scholarships') }}">Find Scholarships</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('opportunities.available') ? 'active' : '' }}"
                                href="{{ route('opportunities.available') }}">Available Opportunities</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('saved') ? 'active' : '' }}"
                                href="{{ route('saved') }}">Saved Scholarships</a>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
    </header>
@endsection

@section('footer')
    <footer class="sh-dashboard-footer">
        <div class="container py-3 d-flex flex-wrap justify-content-between gap-2">
            <span>Scholarix</span>
            <span>Opportunities sourced from their official publishers.</span>
        </div>
    </footer>
@endsection
