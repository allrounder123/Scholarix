<?php

use App\Jobs\DiscoverScholarshipsJob;
use App\Services\Scholarships\ScholarshipDiscoveryRunRecorder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (ScholarshipDiscoveryRunRecorder $runs): void {
    $run = $runs->queue('scheduled');
    DiscoverScholarshipsJob::dispatch($run->getKey(), 'scheduled');
})
    ->daily()
    ->when(fn (): bool => (bool) config('scholarship_discovery.enabled'))
    ->name('scholarship-discovery')
    ->withoutOverlapping();
