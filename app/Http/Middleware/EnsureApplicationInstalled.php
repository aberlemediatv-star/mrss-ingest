<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureApplicationInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Installer::isInstalled()) {
            return $next($request);
        }

        if ($request->is('install', 'install/*') || $request->is('up')) {
            return $next($request);
        }

        return redirect()->route('install.welcome');
    }
}
