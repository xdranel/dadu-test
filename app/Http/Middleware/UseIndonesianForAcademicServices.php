<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseIndonesianForAcademicServices
{
    public static function appliesTo(Request $request): bool
    {
        return $request->routeIs('sidang-ta-*', 'admin.sidang-ta-*', 'graduation-*', 'admin.graduation-*');
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::appliesTo($request)) {
            return $next($request);
        }

        $previousLocale = app()->getLocale();
        app()->setLocale('id');

        try {
            return $next($request);
        } finally {
            app()->setLocale($previousLocale);
        }
    }
}
