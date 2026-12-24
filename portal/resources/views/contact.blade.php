@extends('layouts.public')

@section('title', 'Contact Scholarix')
@section('description', 'Contact the Scholarix team with questions about the platform.')

@section('content')
    <section class="sh-section">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="sh-panel p-4 p-lg-5 text-center">
                        <span class="sh-gold-mark mb-3" aria-hidden="true"></span>
                        <p class="sh-eyebrow mb-2">We are here to help</p>
                        <h1 class="h2 mb-3">Contact Scholarix</h1>
                        <p class="text-muted mx-auto mb-4 sh-copy-width">
                            Have a question about using the portal or spotted an issue with a source link?
                            Send us a note and include the opportunity URL if it is relevant.
                        </p>
                        <a class="btn btn-primary btn-lg" href="mailto:info@scholarhub.com?subject=Scholarix%20support">
                            Email the Scholarix team
                        </a>
                        <p class="small text-muted mt-3 mb-0">info@scholarhub.com</p>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
