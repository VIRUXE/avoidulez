<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The group scanner posts from a browser, so the endpoint answers CORS
 * preflights. The token is the real door; this only lets the browser talk
 * to the site from any origin.
 */
class GroupSyncCors
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        return $response
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Access-Control-Allow-Methods', 'POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type, X-Group-Token, Authorization, Accept')
            ->header('Access-Control-Max-Age', '86400');
    }
}
