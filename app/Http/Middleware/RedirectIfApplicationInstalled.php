<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RedirectIfApplicationInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Installer::isInstalled()) {
            return $next($request);
        }

        return redirect()->to('/admin');
    }
}
