<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\ApiToken;
use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateBearerToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $bearerToken = $request->bearerToken();

        if (! $bearerToken) {
            return response()->json(['message' => 'Token de autenticação não fornecido.'], Response::HTTP_UNAUTHORIZED);
        }

        $apiToken = ApiToken::findByPlaintext($bearerToken);

        if (! $apiToken) {
            return response()->json(['message' => 'Token inválido ou expirado.'], Response::HTTP_UNAUTHORIZED);
        }

        $businessOwnerRole = Role::where('name', UserRole::BusinessOwner->value)->first();

        $owner = User::where('tenant_id', $apiToken->tenant_id)
            ->when($businessOwnerRole, fn ($query) => $query->where('role_id', $businessOwnerRole->id))
            ->oldest()
            ->first();

        if (! $owner) {
            return response()->json(['message' => 'Tenant sem responsável ativo.'], Response::HTTP_UNAUTHORIZED);
        }

        auth()->setUser($owner);
        $apiToken->update(['last_used_at' => now()]);
        $request->attributes->set('api_token', $apiToken);

        return $next($request);
    }
}
