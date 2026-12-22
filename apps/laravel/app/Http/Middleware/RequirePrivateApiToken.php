<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePrivateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('security.api_token');
        $provided = $request->bearerToken();

        if (strlen($expected) < 32 || ! is_string($provided) || ! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Not found.'], 404)
                ->header('Cache-Control', 'no-store');
        }

        return $next($request)->header('Cache-Control', 'no-store');
    }
}
