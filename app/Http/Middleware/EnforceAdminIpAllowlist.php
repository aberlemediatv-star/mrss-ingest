<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnforceAdminIpAllowlist
{
    public function handle(Request $request, Closure $next): Response
    {
        $raw = (string) config('mrss.admin_ip_allowlist', '');
        if ($raw === '') {
            return $next($request);
        }

        $allowed = array_filter(array_map('trim', explode(',', $raw)));
        if ($allowed === []) {
            return $next($request);
        }

        if (in_array($request->ip(), $allowed, true)) {
            return $next($request);
        }

        abort(403, 'Zugriff von dieser IP-Adresse ist nicht erlaubt.');
    }
}
