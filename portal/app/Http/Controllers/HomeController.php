<?php

namespace App\Http\Controllers;

use App\Models\Scholarship;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $featuredScholarships = Scholarship::query()
            ->publiclyAvailable()
            ->orderByDesc('last_verified_at')
            ->limit(3)
            ->get();

        return view('welcome', compact('featuredScholarships'));
    }
}
