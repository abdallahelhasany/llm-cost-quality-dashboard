<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateIngestToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        $token = $plain ? ApiToken::query()->where('token_hash', ApiToken::hash($plain))->whereNull('revoked_at')->first() : null;

        if ($token === null) {
            return response()->json(['message' => 'A valid ingest token is required (Authorization: Bearer <token>).'], 401);
        }

        $token->forceFill(['last_used_at' => now()])->save();

        return $next($request);
    }
}
