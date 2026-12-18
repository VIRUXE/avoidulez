<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->isBanned(), 403, 'Your account has been stopped from sending camera reports.');

        return $next($request);
    }
}
