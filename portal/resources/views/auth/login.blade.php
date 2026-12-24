@extends('layouts.public')

@section('title', 'Log in')
@section('main-class', 'sh-auth-shell')

@section('content')
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-12 col-xl-10">
                <div class="sh-auth-card">
                    <div class="row g-0">
                        <aside class="col-lg-5 d-none d-lg-block">
                            <div class="sh-auth-aside d-flex flex-column justify-content-between">
                                <div>
                                    <p class="sh-eyebrow mb-3">Welcome back</p>
                                    <h1 class="display-6 fw-bold">Your next opportunity is waiting.</h1>
                                    <p class="mt-3 mb-0">Sign in to revisit saved scholarships, check deadlines and explore recommendations matched to your profile.</p>
                                </div>
                                <div class="mt-5">
                                    <span class="sh-gold-mark mb-3" aria-hidden="true"></span>
                                    <p class="small mb-0">Scholarship details link back to their published sources.</p>
                                </div>
                            </div>
                        </aside>
                        <section class="col-12 col-lg-7">
                            <div class="sh-auth-form">
                                <p class="sh-eyebrow mb-2">Scholarix account</p>
                                <h2 class="h3 mb-2">Log in</h2>
                                <p class="text-muted mb-4">Use the email address and password linked to your account.</p>

                                @if(session('status'))
                                    <div class="alert alert-success" role="status">{{ session('status') }}</div>
                                @endif
                                @if($errors->any())
                                    <div class="alert alert-danger" role="alert">
                                        Please check your email and password, then try again.
                                    </div>
                                @endif

                                <form method="POST" action="{{ route('login.store') }}">
                                    @csrf
                                    <div class="mb-3">
                                        <label for="email" class="form-label">Email address</label>
                                        <input id="email" name="email" type="email"
                                            class="form-control @error('email') is-invalid @enderror"
                                            value="{{ old('email') }}" autocomplete="email" required autofocus
                                            aria-describedby="email-error">
                                        @error('email')
                                            <div id="email-error" class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="mb-3">
                                        <label for="password" class="form-label">Password</label>
                                        <input id="password" name="password" type="password"
                                            class="form-control @error('password') is-invalid @enderror"
                                            autocomplete="current-password" required
                                            aria-describedby="password-error">
                                        @error('password')
                                            <div id="password-error" class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="form-check mb-4">
                                        <input id="remember" name="remember" type="checkbox" class="form-check-input" value="1">
                                        <label for="remember" class="form-check-label">Keep me signed in</label>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-lg w-100">Log in</button>
                                </form>

                                <p class="text-center text-muted mt-4 mb-0">
                                    New to Scholarix? <a href="{{ route('register') }}" class="fw-semibold">Create an account</a>
                                </p>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
