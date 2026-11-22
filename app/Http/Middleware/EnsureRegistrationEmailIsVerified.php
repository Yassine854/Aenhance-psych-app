<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;

class EnsureRegistrationEmailIsVerified extends EnsureEmailIsVerified
{
    public function handle($request, Closure $next, $redirectToRoute = null)
    {
        if ($request->user()?->needsEmailVerification()) {
            return parent::handle($request, $next, $redirectToRoute);
        }

        return $next($request);
    }
}
