<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Ingreso;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AdminApiController extends Controller
{
    private const ROLES = ['administrador' => 1, 'cocina' => 2];

    /**
     * GET /api/admin/dashboard
     * Estadísticas generales del administrador y listado de personal interno.
     */
    public function dashboard(): JsonResponse
    {
        $usuarios = Usuario::with('rol')->orderByDesc('creado_en')->get();
        $hoy = Carbon::today();

        $pedidosHoy = Pedido::whereDate('creado_en', $hoy)->count();
        $mesasDisponibles = Mesa::where('estado', 'Disponible')->count();
        $mesasOcupadas = Mesa::where('estado', 'Ocupada')->count();

        return response()->json([
            'success' => true,
            'estadisticas' => [
                'usuarios_total' => $usuarios->count(),
                'usuarios_activos' => $usuarios->where('activo', true)->count(),
                'usuarios_inactivos' => $usuarios->where('activo', false)->count(),
                'pedidos_hoy' => $pedidosHoy,
                'mesas_disponibles' => $mesasDisponibles,
                'mesas_ocupadas' => $mesasOcupadas,
            ],
            'usuarios' => $usuarios,
        ]);
    }

    // =========================================================================
    // USUARIOS (Personal interno: Administrador y Cocina)
    // =========================================================================

    public function indexUsuarios(): JsonResponse
    {
        $usuarios = Usuario::with('rol')->orderByDesc('creado_en')->get();

        return response()->json([
            'success' => true,
            'data' => $usuarios,
        ]);
    }

    public function storeUsuario(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombres' => ['required_without:nombre', 'nullable', 'string', 'max:100'],
            'apellidos' => ['nullable', 'string', 'max:100'],
            'nombre' => ['required_without:nombres', 'nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'string', 'min:6'],
            'rol' => ['required', 'in:administrador,cocina'],
            'telefono' => ['nullable', 'string', 'max:20'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Debe completar todos los campos obligatorios.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $datos = $validator->validated();

        if (Usuario::where('correo', $datos['email'])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Este correo ya está registrado en el sistema.',
            ], 409);
        }

        $nombreCompleto = ! empty($datos['nombre'])
            ? trim($datos['nombre'])
            : trim(($datos['nombres'] ?? '').' '.($datos['apellidos'] ?? ''));

        $usuario = Usuario::create([
            'nombre' => $nombreCompleto,
            'correo' => $datos['email'],
            'telefono' => $datos['telefono'] ?? null,
            'password_hash' => Hash::make($datos['password']),
            'rol_id' => self::ROLES[$datos['rol']],
            'activo' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Usuario creado correctamente.',
            'data' => $usuario->load('rol'),
        ], 201);
    }

    public function updateUsuario(Request $request, Usuario $usuario): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombres' => ['required_without:nombre', 'nullable', 'string', 'max:100'],
            'apellidos' => ['nullable', 'string', 'max:100'],
            'nombre' => ['required_without:nombres', 'nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'rol' => ['required', 'in:administrador,cocina'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Revisa los datos enviados.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $datos = $validator->validated();

        $nombreCompleto = ! empty($datos['nombre'])
            ? trim($datos['nombre'])
            : trim(($datos['nombres'] ?? '').' '.($datos['apellidos'] ?? ''));

        $usuario->nombre = $nombreCompleto;
        $usuario->correo = $datos['email'];
        $usuario->rol_id = self::ROLES[$datos['rol']];

        if ($request->has('telefono')) {
            $usuario->telefono = $datos['telefono'] ?? null;
        }

        if (! empty($datos['password'])) {
            $usuario->password_hash = Hash::make($datos['password']);
        }

        $usuario->save();

        return response()->json([
            'success' => true,
            'message' => 'Usuario actualizado correctamente.',
            'data' => $usuario->load('rol'),
        ]);
    }

    public function toggleEstadoUsuario(Usuario $usuario): JsonResponse
    {
        $usuario->update(['activo' => ! $usuario->activo]);
        $texto = $usuario->activo ? 'activado' : 'desactivado';

        return response()->json([
            'success' => true,
            'message' => "Usuario {$texto} correctamente.",
            'data' => $usuario->load('rol'),
        ]);
    }

    // =========================================================================
    // PRODUCTOS Y CATEGORÍAS
    // =========================================================================

    public function indexProductos(): JsonResponse
    {
        $productos = Producto::with('categoria')
            ->join('categorias', 'categorias.id', '=', 'productos.categoria_id')
            ->orderBy('categorias.nombre')
            ->orderBy('productos.nombre')
            ->select('productos.*')
            ->get();

        $categorias = Categoria::where('activa', true)->orderBy('orden')->orderBy('nombre')->get();

        return response()->json([
            'success' => true,
            'productos' => $productos,
            'categorias' => $categorias,
        ]);
    }

    public function storeProducto(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string'],
            'imagen_url' => ['nullable', 'url', 'max:255'],
            'precio' => ['required', 'numeric', 'min:0'],
            'categoria_id' => ['required', 'exists:categorias,id'],
            'popular' => ['nullable', 'boolean'],
            'disponible' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Nombre, precio y categoría son obligatorios.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $datos = $validator->validated();

        $producto = Producto::create([
            'categoria_id' => $datos['categoria_id'],
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'imagen_url' => $datos['imagen_url'] ?? null,
            'precio' => $datos['precio'],
            'popular' => $request->boolean('popular', false),
            'disponible' => $request->has('disponible') ? $request->boolean('disponible') : true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Producto creado correctamente.',
            'data' => $producto->load('categoria'),
        ], 201);
    }

    public function updateProducto(Request $request, Producto $producto): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string'],
            'imagen_url' => ['nullable', 'url', 'max:255'],
            'precio' => ['required', 'numeric', 'min:0'],
            'categoria_id' => ['required', 'exists:categorias,id'],
            'popular' => ['nullable', 'boolean'],
            'disponible' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Nombre, precio y categoría son obligatorios.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $datos = $validator->validated();

        $producto->update([
            'categoria_id' => $datos['categoria_id'],
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'imagen_url' => $datos['imagen_url'] ?? null,
            'precio' => $datos['precio'],
            'popular' => $request->has('popular') ? $request->boolean('popular') : $producto->popular,
            'disponible' => $request->has('disponible') ? $request->boolean('disponible') : $producto->disponible,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Producto actualizado correctamente.',
            'data' => $producto->load('categoria'),
        ]);
    }

    public function destroyProducto(Producto $producto): JsonResponse
    {
        $producto->delete();

        return response()->json([
            'success' => true,
            'message' => 'Producto eliminado correctamente.',
        ]);
    }

    public function toggleDisponibleProducto(Producto $producto): JsonResponse
    {
        $producto->update(['disponible' => ! $producto->disponible]);

        return response()->json([
            'success' => true,
            'message' => 'Disponibilidad del producto actualizada.',
            'data' => $producto->load('categoria'),
        ]);
    }

    // =========================================================================
    // PEDIDOS
    // =========================================================================

    public function indexPedidos(Request $request): JsonResponse
    {
        $filtro = $request->query('estado', 'todos');

        $pedidos = Pedido::with(['cliente:id,nombre,correo,telefono', 'mesa', 'items', 'pago'])
            ->when($filtro !== 'todos', fn ($q) => $q->where('estado', $filtro))
            ->orderByDesc('creado_en')
            ->get();

        return response()->json([
            'success' => true,
            'filtro' => $filtro,
            'estados_disponibles' => Pedido::ESTADOS,
            'data' => $pedidos,
        ]);
    }

    public function cancelarPedido(Pedido $pedido): JsonResponse
    {
        if (in_array($pedido->estado, ['Pagado', 'Cancelado'], true)) {
            return response()->json([
                'success' => false,
                'message' => "El pedido ya se encuentra en estado {$pedido->estado} y no puede cancelarse.",
            ], 422);
        }

        $pedido->update([
            'estado' => 'Cancelado',
            'cancelado_por' => Auth::guard('web')->id(),
        ]);

        $pedido->historialEstados()->create([
            'estado' => 'Cancelado',
            'cambiado_por' => Auth::guard('web')->id(),
        ]);

        $pedido->mesa?->liberar();

        return response()->json([
            'success' => true,
            'message' => 'Pedido cancelado correctamente.',
            'data' => $pedido->fresh(['cliente:id,nombre,correo,telefono', 'mesa', 'items', 'pago']),
        ]);
    }

    // =========================================================================
    // MESAS
    // =========================================================================

    public function indexMesas(): JsonResponse
    {
        $mesas = Mesa::withCount([
            'pedidos as pedidos_activos' => fn ($q) => $q->whereNotIn('estado', ['Pagado', 'Cancelado']),
        ])->orderBy('numero')->get();

        $pedidosPorMesa = [];
        foreach ($mesas as $mesa) {
            if ($mesa->estado === 'Ocupada' && $mesa->pedidos_activos > 0) {
                $pedido = $mesa->pedidos()
                    ->whereNotIn('estado', ['Pagado', 'Cancelado'])
                    ->with('items')
                    ->latest('creado_en')
                    ->first();

                if ($pedido) {
                    $pedidosPorMesa[$mesa->id] = [
                        'id' => $pedido->id,
                        'numero_orden' => $pedido->numero_orden,
                        'estado' => $pedido->estado,
                        'total' => (float) $pedido->total,
                        'tipo' => $pedido->tipo,
                        'hora' => $pedido->creado_en?->format('H:i'),
                        'items' => $pedido->items,
                        'items_resumen' => $pedido->items->map(fn ($item) => "{$item->nombre_producto} x{$item->cantidad}")->implode(', '),
                    ];
                }
            }
        }

        return response()->json([
            'success' => true,
            'disponibles' => $mesas->where('estado', 'Disponible')->count(),
            'ocupadas' => $mesas->where('estado', 'Ocupada')->count(),
            'mesas' => $mesas,
            'pedidos_por_mesa' => $pedidosPorMesa,
        ]);
    }

    public function liberarMesa(Mesa $mesa): JsonResponse
    {
        $mesa->liberar();

        return response()->json([
            'success' => true,
            'message' => 'Mesa liberada correctamente.',
            'data' => $mesa->fresh(),
        ]);
    }

    public function liberarTodasMesas(): JsonResponse
    {
        DB::table('mesas')->update(['estado' => 'Disponible', 'liberada_en' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Todas las mesas han sido liberadas.',
        ]);
    }

    // =========================================================================
    // VENTAS E INGRESOS
    // =========================================================================

    public function indexVentas(Request $request): JsonResponse
    {
        $fechaInicio = $request->query('fecha_inicio', now()->startOfMonth()->toDateString());
        $fechaFin = $request->query('fecha_fin', now()->toDateString());
        $hoy = Carbon::today();

        $resumenHoy = Pedido::query()
            ->leftJoin('pagos', 'pagos.pedido_id', '=', 'pedidos.id')
            ->whereDate('pedidos.creado_en', $hoy)
            ->whereIn('pedidos.estado', ['Pagado', 'Entregado'])
            ->selectRaw('COUNT(DISTINCT pedidos.id) as total_pedidos, COALESCE(SUM(pagos.total_pagado), 0) as total_vendido, COALESCE(AVG(pagos.total_pagado), 0) as ticket_promedio')
            ->first();

        $ingresos = Ingreso::with('registradoPor:id,nombre,correo')
            ->whereBetween('fecha', [$fechaInicio, $fechaFin])
            ->orderByDesc('fecha')
            ->orderByDesc('creado_en')
            ->get();

        return response()->json([
            'success' => true,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'resumen_hoy' => [
                'total_pedidos' => (int) ($resumenHoy->total_pedidos ?? 0),
                'total_vendido' => (float) ($resumenHoy->total_vendido ?? 0),
                'ticket_promedio' => (float) ($resumenHoy->ticket_promedio ?? 0),
            ],
            'total_rango' => (float) $ingresos->sum('monto'),
            'ingresos' => $ingresos,
        ]);
    }
}

