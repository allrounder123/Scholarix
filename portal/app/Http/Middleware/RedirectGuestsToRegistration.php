<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectGuestsToRegistration
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null) {
            return $next($request);
        }

        $request->session()->put('url.intended', $this->intendedPath($request));

        return redirect()->route('register');
    }

    private function intendedPath(Request $request): string
    {
        if ($request->route()?->getName() === 'scholarships') {
            return route('scholarships', $request->query(), false);
        }

        return route(
            'scholarships.show',
            ['scholarship' => $request->route('scholarship')],
            false,
        );
    }
}
