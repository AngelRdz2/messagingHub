<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentica al sistema que llama a la API con su llave: "Authorization: Bearer hub_...".
 * La empresa autenticada queda en $request->attributes->get('tenant').
 */
class AuthenticateTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Tenant::findByApiKey((string) $request->bearerToken());

        if ($tenant === null) {
            return response()->json(['message' => 'Llave de API inválida o empresa inactiva.'], 401);
        }

        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
