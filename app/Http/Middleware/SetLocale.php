<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->getPreferredLanguage(['es', 'en']) ?: 'es';

        // Solo aceptamos 'es' o 'en', cualquier otra cosa será 'es'
        if (!in_array($locale, ['es', 'en'])) {
            $locale = 'es';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
