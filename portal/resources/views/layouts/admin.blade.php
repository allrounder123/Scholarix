@extends('layouts.app')

@section('navigation')
    <header>
        <nav class="navbar navbar-expand-lg sh-navbar">
            <div class="container">
                <a class="navbar-brand sh-brand" href="{{ route('admin') }}" aria-label="Scholarix administration">
                    <span class="sh-brand-mark" aria-hidden="true">S</span>
                    <span>Scholarix <span class="sh-admin-label">Admin</span></span>
                </a>
                <a class="nav-link ms-auto me-3" href="{{ route('admin') }}">Monitoring</a>
                <a class="nav-link me-3" href="{{ route('admin.scholarships.index') }}">Manage Scholarships</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary btn-sm">Logout</button>
                </form>
            </div>
        </nav>
    </header>
@endsection

@section('footer')
    <footer class="sh-dashboard-footer">
        <div class="container py-3 d-flex justify-content-between gap-2">
            <span>Scholarix administration</span>
            <span>System monitoring</span>
        </div>
    </footer>
@endsection
