<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIngestBridgeToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('services.ingest.bridge_token');
        $provided = $request->bearerToken();

        if (! is_string($expected) || $expected === '' || ! is_string($provided) || ! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Tidak terotorisasi.'], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
