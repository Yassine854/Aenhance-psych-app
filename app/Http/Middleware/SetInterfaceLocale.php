<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetInterfaceLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie('interface_locale');
        $user = $request->user();

        if (in_array($locale, ['fr', 'en', 'ar'], true)) {
            if ($user && $user->locale !== $locale) {
                $user->locale = $locale;
                $user->save();
            }
        } else {
            $locale = $user?->locale ?? 'fr';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
