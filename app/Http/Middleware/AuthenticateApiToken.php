<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentica peticiones API mediante Bearer token (tabla "api_tokens").
 * También soporta autenticación opcional o validación por rol/tipo:
 * - middleware('api.auth') -> cualquier usuario o cliente autenticado
 * - middleware('api.auth:cliente') -> solo clientes
 * - middleware('api.auth:staff') -> administrador o cocina
 * - middleware('api.auth:administrador') -> solo administrador
 * - middleware('api.auth:cocina') -> solo cocina
 * - middleware('api.auth:administrador,cocina') -> administrador o cocina
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, string ...$perfiles): Response
    {
        $bearer = $request->bearerToken();
        $apiToken = ApiToken::buscarPorBearer($bearer);

        if (! $apiToken) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado. Envía un Bearer token válido en el header Authorization.',
            ], 401);
        }

        $apiToken->forceFill(['ultimo_uso_en' => now()])->save();
        $request->attributes->set('api_token', $apiToken);

        if ($apiToken->usuario_id) {
            $usuario = $apiToken->usuario()->with('rol')->first();

            if (! $usuario || ! $usuario->activo) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cuenta de usuario inactiva o no encontrada.',
                ], 403);
            }

            Auth::guard('web')->setUser($usuario);
            $request->setUserResolver(fn () => $usuario);

            if (! empty($perfiles)) {
                $rol = $usuario->rolNombre();
                $permitido = in_array('staff', $perfiles, true)
                    || in_array($rol, $perfiles, true);

                if (! $permitido) {
                    return response()->json([
                        'success' => false,
                        'message' => 'No tienes permisos para acceder a este recurso.',
                    ], 403);
                }
            }

            return $next($request);
        }

        if ($apiToken->cliente_id) {
            $cliente = $apiToken->cliente;

            if (! $cliente || ! $cliente->activo) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cuenta de cliente inactiva o no encontrada.',
                ], 403);
            }

            Auth::guard('cliente')->setUser($cliente);
            $request->setUserResolver(fn () => $cliente);

            if (! empty($perfiles) && ! in_array('cliente', $perfiles, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tienes permisos para acceder a este recurso.',
                ], 403);
            }

            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Token inválido.',
        ], 401);
    }
}

