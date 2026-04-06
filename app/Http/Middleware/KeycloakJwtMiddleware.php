<?php

namespace App\Http\Middleware;

use Closure;
use Exception;
use Firebase\JWT\JWT;
use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class KeycloakJwtMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json(['message' => 'Unauthorized: No token provided'], 401);
        }

        try {
            JWT::$leeway = 60; // tolerate up to 60s clock skew
            $jwks = $this->getJwks();
            $keys = JWK::parseKeySet($jwks);

            $decoded = JWT::decode($token, $keys);

            // Validate Issuer
            $expectedIssuer = config('services.keycloak.url') . '/realms/' . config('services.keycloak.realm');
            if ($decoded->iss !== $expectedIssuer) {
                return response()->json(['message' => 'Unauthorized: Invalid issuer'], 401);
            }

            // Add user info to request if needed
            $request->attributes->add(['user' => $decoded]);

            return $next($request);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Unauthorized: ' . $e->getMessage()
            ], 401);
        }
    }

    /**
     * Get JWKS from Keycloak or Cache.
     */
    private function getJwks(): array
    {
        return Cache::remember('keycloak_jwks', 3600, function () {
            $url = config('services.keycloak.url') . '/realms/' . config('services.keycloak.realm') . '/protocol/openid-connect/certs';
            $response = Http::withoutVerifying()->get($url);

            if ($response->failed()) {
                throw new Exception('Could not fetch JWKS from Keycloak');
            }

            return $response->json();
        });
    }
}
