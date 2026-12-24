@extends('layouts.public')

@section('title', 'Create an account')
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
                                    <p class="sh-eyebrow mb-3">Start with a shortlist</p>
                                    <h1 class="display-6 fw-bold">Make space for your next big step.</h1>
                                    <p class="mt-3 mb-0">Save verified opportunities and get recommendations based on the study path you choose.</p>
                                </div>
                                <div class="mt-5">
                                    <span class="sh-gold-mark mb-3" aria-hidden="true"></span>
                                    <p class="small mb-0">Your account is private. Registration does not grant administrator access.</p>
                                </div>
                            </div>
                        </aside>
                        <section class="col-12 col-lg-7">
                            <div class="sh-auth-form">
                                <p class="sh-eyebrow mb-2">Join Scholarix</p>
                                <h2 class="h3 mb-2">Create your account</h2>
                                <p class="text-muted mb-4">Set up your student account to build and manage a personal shortlist.</p>

                                <form method="POST" action="{{ route('register.store') }}">
                                    @csrf
                                    <div class="mb-3">
                                        <label for="name" class="form-label">Full name</label>
                                        <input id="name" name="name" type="text"
                                            class="form-control @error('name') is-invalid @enderror"
                                            value="{{ old('name') }}" autocomplete="name" required autofocus
                                            maxlength="255" aria-describedby="name-error">
                                        @error('name')
                                            <div id="name-error" class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="mb-3">
                                        <label for="email" class="form-label">Email address</label>
                                        <input id="email" name="email" type="email"
                                            class="form-control @error('email') is-invalid @enderror"
                                            value="{{ old('email') }}" autocomplete="email" required
                                            maxlength="255" aria-describedby="email-error">
                                        @error('email')
                                            <div id="email-error" class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="mb-3">
                                        <label for="password" class="form-label">Password</label>
                                        <input id="password" name="password" type="password"
                                            class="form-control @error('password') is-invalid @enderror"
                                            autocomplete="new-password" minlength="8" required
                                            aria-describedby="password-hint password-error">
                                        <div id="password-hint" class="form-text">Use at least 8 characters.</div>
                                        @error('password')
                                            <div id="password-error" class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="mb-4">
                                        <label for="password_confirmation" class="form-label">Confirm password</label>
                                        <input id="password_confirmation" name="password_confirmation" type="password"
                                            class="form-control" autocomplete="new-password" minlength="8" required>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-lg w-100">Create account</button>
                                </form>

                                <p class="text-center text-muted mt-4 mb-0">
                                    Already registered? <a href="{{ route('login') }}" class="fw-semibold">Log in</a>
                                </p>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
