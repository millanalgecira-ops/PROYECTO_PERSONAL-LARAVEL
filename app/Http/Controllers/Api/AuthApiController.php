<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Cliente;
use App\Models\Usuario;
use App\Services\PasswordRecoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthApiController extends Controller
{
    public function __construct(private readonly PasswordRecoveryService $recovery) {}

    /**
     * POST /api/auth/login
     * Autentica tanto personal interno (Administrador/Cocina) como Clientes
     * y devuelve un Bearer token para usar en Flutter.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Debe ingresar un correo electrónico válido y su contraseña.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = trim((string) $request->input('email'));
        $password = trim((string) $request->input('password'));
        $deviceName = trim((string) $request->input('device_name', 'flutter-app')) ?: 'flutter-app';

        // 1. Verificar en tabla "usuarios" (staff: administrador / cocina)
        $usuario = Usuario::with('rol')->where('correo', $email)->first();

        if ($usuario) {
            if (! $usuario->activo) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tu cuenta de usuario está inactiva. Contacta al administrador.',
                ], 403);
            }

            if (! Hash::check($password, $usuario->password_hash)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Correo o contraseña incorrectos.',
                ], 401);
            }

            $usuario->forceFill(['ultimo_acceso' => now()])->save();
            $token = ApiToken::emitirParaUsuario($usuario, $deviceName);

            return response()->json([
                'success' => true,
                'message' => 'Inicio de sesión exitoso',
                'token_type' => 'Bearer',
                'token' => $token,
                'tipo_cuenta' => 'staff',
                'rol' => $usuario->rolNombre(),
                'user' => [
                    'id' => $usuario->id,
                    'nombre' => $usuario->nombre,
                    'correo' => $usuario->correo,
                    'telefono' => $usuario->telefono,
                    'rol_id' => $usuario->rol_id,
                    'rol' => $usuario->rolNombre(),
                    'activo' => (bool) $usuario->activo,
                    'ultimo_acceso' => $usuario->ultimo_acceso?->toIso8601String(),
                ],
            ]);
        }

        // 2. Verificar en tabla "clientes"
        $cliente = Cliente::where('correo', $email)->first();

        if (! $cliente) {
            return response()->json([
                'success' => false,
                'message' => 'Correo o contraseña incorrectos.',
            ], 401);
        }

        if (! $cliente->activo) {
            return response()->json([
                'success' => false,
                'message' => 'Tu cuenta está inactiva. Contacta al administrador del asadero.',
            ], 403);
        }

        if (! Hash::check($password, $cliente->password_hash)) {
            return response()->json([
                'success' => false,
                'message' => 'Correo o contraseña incorrectos.',
            ], 401);
        }

        $cliente->forceFill(['ultimo_acceso' => now()])->save();
        $token = ApiToken::emitirParaCliente($cliente, $deviceName);

        return response()->json([
            'success' => true,
            'message' => 'Inicio de sesión exitoso',
            'token_type' => 'Bearer',
            'token' => $token,
            'tipo_cuenta' => 'cliente',
            'rol' => 'cliente',
            'user' => [
                'id' => $cliente->id,
                'nombre' => $cliente->nombre,
                'correo' => $cliente->correo,
                'telefono' => $cliente->telefono,
                'rol' => 'cliente',
                'activo' => (bool) $cliente->activo,
                'ultimo_acceso' => $cliente->ultimo_acceso?->toIso8601String(),
            ],
        ]);
    }

    /**
     * POST /api/auth/registro
     * Registra un nuevo cliente y devuelve inmediatamente su token Bearer.
     */
    public function registro(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombres' => ['required_without:nombre', 'nullable', 'string', 'max:100'],
            'apellidos' => ['nullable', 'string', 'max:100'],
            'nombre' => ['required_without:nombres', 'nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:6'],
            'confirmar_password' => ['nullable', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Verifica los datos enviados.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = trim((string) $request->input('email'));
        $password = (string) $request->input('password');
        $confirmar = $request->input('confirmar_password');

        if ($confirmar !== null && $password !== $confirmar) {
            return response()->json([
                'success' => false,
                'message' => 'Las contraseñas no coinciden.',
            ], 422);
        }

        if (Cliente::where('correo', $email)->exists() || Usuario::where('correo', $email)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Este correo ya está registrado.',
            ], 409);
        }

        $nombreCompleto = $request->filled('nombre')
            ? trim((string) $request->input('nombre'))
            : trim($request->input('nombres').' '.$request->input('apellidos'));

        $cliente = Cliente::create([
            'nombre' => $nombreCompleto,
            'correo' => $email,
            'telefono' => $request->input('telefono'),
            'password_hash' => Hash::make($password),
            'activo' => true,
            'ultimo_acceso' => now(),
        ]);

        $deviceName = trim((string) $request->input('device_name', 'flutter-app')) ?: 'flutter-app';
        $token = ApiToken::emitirParaCliente($cliente, $deviceName);

        return response()->json([
            'success' => true,
            'message' => 'Cuenta creada exitosamente',
            'token_type' => 'Bearer',
            'token' => $token,
            'tipo_cuenta' => 'cliente',
            'rol' => 'cliente',
            'user' => [
                'id' => $cliente->id,
                'nombre' => $cliente->nombre,
                'correo' => $cliente->correo,
                'telefono' => $cliente->telefono,
                'rol' => 'cliente',
                'activo' => (bool) $cliente->activo,
            ],
        ], 201);
    }

    /**
     * GET /api/auth/me
     * Devuelve el perfil del usuario o cliente autenticado con el token actual.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var ApiToken|null $apiToken */
        $apiToken = $request->attributes->get('api_token');

        if ($apiToken?->usuario_id) {
            $usuario = $apiToken->usuario()->with('rol')->first();

            return response()->json([
                'success' => true,
                'tipo_cuenta' => 'staff',
                'rol' => $usuario->rolNombre(),
                'user' => [
                    'id' => $usuario->id,
                    'nombre' => $usuario->nombre,
                    'correo' => $usuario->correo,
                    'telefono' => $usuario->telefono,
                    'rol_id' => $usuario->rol_id,
                    'rol' => $usuario->rolNombre(),
                    'activo' => (bool) $usuario->activo,
                    'ultimo_acceso' => $usuario->ultimo_acceso?->toIso8601String(),
                ],
            ]);
        }

        $cliente = $apiToken?->cliente;

        return response()->json([
            'success' => true,
            'tipo_cuenta' => 'cliente',
            'rol' => 'cliente',
            'user' => [
                'id' => $cliente->id,
                'nombre' => $cliente->nombre,
                'correo' => $cliente->correo,
                'telefono' => $cliente->telefono,
                'rol' => 'cliente',
                'activo' => (bool) $cliente->activo,
                'ultimo_acceso' => $cliente->ultimo_acceso?->toIso8601String(),
            ],
        ]);
    }

    /**
     * POST /api/auth/logout
     * Revoca el token actual (o todos si se envía all=true).
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var ApiToken|null $apiToken */
        $apiToken = $request->attributes->get('api_token');

        if ($apiToken) {
            if ($request->boolean('all')) {
                if ($apiToken->usuario_id) {
                    ApiToken::where('usuario_id', $apiToken->usuario_id)->delete();
                } elseif ($apiToken->cliente_id) {
                    ApiToken::where('cliente_id', $apiToken->cliente_id)->delete();
                }
            } else {
                $apiToken->delete();
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Sesión cerrada correctamente',
        ]);
    }

    /**
     * POST /api/auth/recuperar-password
     * Solicita un token de recuperación de contraseña.
     */
    public function solicitarRecuperacion(Request $request): JsonResponse
    {
        $correo = trim((string) $request->input('correo', $request->input('email', '')));

        if (! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'success' => false,
                'message' => 'Ingresa un correo electrónico válido.',
            ], 422);
        }

        $tokenModel = $this->recovery->generarToken($correo);

        if (! $tokenModel) {
            return response()->json([
                'success' => false,
                'message' => 'Este correo no está registrado o la cuenta está inactiva.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Token de recuperación generado (válido por 1 hora).',
            'recovery_token' => $tokenModel->token,
            'expira_en' => $tokenModel->expira_en->toIso8601String(),
        ]);
    }

    /**
     * POST /api/auth/restablecer-password
     * Restablece la contraseña usando el token de recuperación.
     */
    public function restablecerPassword(Request $request): JsonResponse
    {
        $token = (string) $request->input('token');
        $nueva = (string) $request->input('password');
        $confirma = $request->input('confirmar', $request->input('confirmar_password'));

        $tokenModel = $token !== '' ? $this->recovery->tokenValido($token) : null;

        if (! $tokenModel) {
            return response()->json([
                'success' => false,
                'message' => 'El token de recuperación no es válido o ha expirado.',
            ], 400);
        }

        if (strlen($nueva) < 6) {
            return response()->json([
                'success' => false,
                'message' => 'La contraseña debe tener al menos 6 caracteres.',
            ], 422);
        }

        if ($confirma !== null && $nueva !== $confirma) {
            return response()->json([
                'success' => false,
                'message' => 'Las contraseñas no coinciden.',
            ], 422);
        }

        $this->recovery->restablecer($tokenModel, $nueva);

        return response()->json([
            'success' => true,
            'message' => 'Contraseña actualizada exitosamente. Ya puedes iniciar sesión.',
        ]);
    }
}

