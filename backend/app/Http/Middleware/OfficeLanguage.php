<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OfficeLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->query('lang'), ['en', 'km'], true)) {
            $request->session()->put('office.language', $request->query('lang'));
        }
        app()->setLocale($request->session()->get('office.language', 'en'));

        return $next($request);
    }
}
