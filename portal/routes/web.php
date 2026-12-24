<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminScholarshipController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ScholarshipController;
use App\Http\Controllers\StudentDashboardController;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\RedirectGuestsToRegistration;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/about', function () {
        return view('about');
    })->name('about');
    Route::get('/contact', function () {
        return view('contact');
    })->name('contact');

    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('login.store');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(RedirectGuestsToRegistration::class)->group(function () {
    Route::get('/scholarships', [ScholarshipController::class, 'index'])->name('scholarships');
    Route::get('/scholarships/live-status/{cacheKey}', [ScholarshipController::class, 'liveStatus'])
        ->name('scholarships.live-status');
    Route::get('/scholarships/{scholarship}', [ScholarshipController::class, 'show'])
        ->whereNumber('scholarship')
        ->name('scholarships.show');

    Route::post('/scholarships/{scholarship}/save', [StudentDashboardController::class, 'save'])
        ->whereNumber('scholarship')
        ->name('scholarships.save');
    Route::delete('/scholarships/{scholarship}/save', [StudentDashboardController::class, 'remove'])
        ->whereNumber('scholarship')
        ->name('scholarships.unsave');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [StudentDashboardController::class, 'index'])->name('dashboard');
    Route::get('/opportunities', [ScholarshipController::class, 'available'])
        ->name('opportunities.available');
    Route::get('/dashboard/academic-preferences', [StudentDashboardController::class, 'preferences'])
        ->name('dashboard.preferences');
    Route::put('/dashboard/profile', [StudentDashboardController::class, 'updateProfile'])
        ->name('dashboard.profile.update');
    Route::get('/saved', [StudentDashboardController::class, 'saved'])->name('saved');
});

Route::middleware(['auth', EnsureAdministrator::class])->group(function () {
    Route::get('/admin', AdminDashboardController::class)->name('admin');
    Route::get('/admin/scholarships', [AdminScholarshipController::class, 'index'])
        ->name('admin.scholarships.index');
    Route::get('/admin/scholarships/create', [AdminScholarshipController::class, 'create'])
        ->name('admin.scholarships.create');
    Route::post('/admin/scholarships', [AdminScholarshipController::class, 'store'])
        ->name('admin.scholarships.store');
    Route::get('/admin/scholarships/{scholarship}/edit', [AdminScholarshipController::class, 'edit'])
        ->whereNumber('scholarship')
        ->name('admin.scholarships.edit');
    Route::put('/admin/scholarships/{scholarship}', [AdminScholarshipController::class, 'update'])
        ->whereNumber('scholarship')
        ->name('admin.scholarships.update');
    Route::delete('/admin/scholarships/{scholarship}', [AdminScholarshipController::class, 'destroy'])
        ->whereNumber('scholarship')
        ->name('admin.scholarships.destroy');
    Route::post('/admin/discovery', [AdminDashboardController::class, 'trigger'])
        ->middleware('throttle:3,1')
        ->name('admin.discovery.trigger');
});
