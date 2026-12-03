<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CarritoItem;
use App\Models\Cliente;
use App\Models\Pedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class ClienteApiController extends Controller
{
    private function cliente(): Cliente
    {
        /** @var Cliente $cliente */
        $cliente = Auth::guard('cliente')->user();

        return $cliente;
    }

    /**
     * GET /api/cliente/perfil
     * Perfil y resumen del cliente autenticado.
     */
    public function perfil(): JsonResponse
    {
        $cliente = $this->cliente();

        $totalPedidos = Pedido::where('cliente_id', $cliente->id)->count();
        $pedidosActivos = Pedido::where('cliente_id', $cliente->id)
            ->whereNotIn('estado', ['Pagado', 'Cancelado'])
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $cliente->id,
                'nombre' => $cliente->nombre,
                'correo' => $cliente->correo,
                'telefono' => $cliente->telefono,
                'activo' => (bool) $cliente->activo,
                'ultimo_acceso' => $cliente->ultimo_acceso?->toIso8601String(),
                'creado_en' => $cliente->creado_en?->toIso8601String(),
                'estadisticas' => [
                    'total_pedidos' => $totalPedidos,
                    'pedidos_activos' => $pedidosActivos,
                ],
            ],
        ]);
    }

    /**
     * PUT /api/cliente/perfil
     * Actualiza nombre, teléfono o contraseña del cliente.
     */
    public function actualizarPerfil(Request $request): JsonResponse
    {
        $cliente = $this->cliente();

        $validator = Validator::make($request->all(), [
            'nombre' => ['sometimes', 'required', 'string', 'max:100'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de perfil no válidos.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->filled('nombre')) {
            $cliente->nombre = trim((string) $request->input('nombre'));
        }

        if ($request->has('telefono')) {
            $cliente->telefono = $request->input('telefono');
        }

        if ($request->filled('password')) {
            $cliente->password_hash = Hash::make((string) $request->input('password'));
        }

        $cliente->save();

        return response()->json([
            'success' => true,
            'message' => 'Perfil actualizado correctamente.',
            'data' => $cliente,
        ]);
    }

    /**
     * GET /api/cliente/pedidos
     * Historial de pedidos del cliente autenticado.
     */
    public function pedidos(): JsonResponse
    {
        $pedidos = Pedido::with(['mesa', 'pago', 'items'])
            ->where('cliente_id', $this->cliente()->id)
            ->orderByDesc('creado_en')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $pedidos,
        ]);
    }

    /**
     * GET /api/cliente/pedidos/{pedido}
     * Detalle de un pedido propio del cliente.
     */
    public function detallePedido(Pedido $pedido): JsonResponse
    {
        if ($pedido->cliente_id !== $this->cliente()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Pedido no encontrado.',
            ], 404);
        }

        $pedido->load(['mesa', 'pago', 'items', 'historialEstados']);

        return response()->json([
            'success' => true,
            'data' => $pedido,
        ]);
    }

    /**
     * GET /api/cliente/carrito
     * Obtiene los items sincronizados del carrito del cliente en BD.
     */
    public function obtenerCarrito(): JsonResponse
    {
        $items = CarritoItem::with('producto.categoria:id,nombre')
            ->where('cliente_id', $this->cliente()->id)
            ->get();

        $total = $items->sum(fn (CarritoItem $i) => ((float) ($i->producto?->precio ?? 0)) * $i->cantidad);

        return response()->json([
            'success' => true,
            'total' => $total,
            'data' => $items,
        ]);
    }

    /**
     * POST /api/cliente/carrito
     * Agrega o actualiza un producto en el carrito del cliente.
     */
    public function guardarItemCarrito(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'producto_id' => ['required', 'exists:productos,id'],
            'cantidad' => ['required', 'integer', 'min:1'],
            'nota_especial' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de carrito inválidos.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $datos = $validator->validated();

        $item = CarritoItem::updateOrCreate(
            [
                'cliente_id' => $this->cliente()->id,
                'producto_id' => $datos['producto_id'],
            ],
            [
                'cantidad' => $datos['cantidad'],
                'nota_especial' => $datos['nota_especial'] ?? null,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Carrito actualizado',
            'data' => $item->load('producto'),
        ]);
    }

    /**
     * DELETE /api/cliente/carrito/{productoId}
     * Elimina un producto del carrito del cliente.
     */
    public function eliminarItemCarrito(int $productoId): JsonResponse
    {
        CarritoItem::where('cliente_id', $this->cliente()->id)
            ->where('producto_id', $productoId)
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Producto eliminado del carrito',
        ]);
    }

    /**
     * DELETE /api/cliente/carrito
     * Vacía todo el carrito del cliente.
     */
    public function vaciarCarrito(): JsonResponse
    {
        CarritoItem::where('cliente_id', $this->cliente()->id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Carrito vaciado correctamente',
        ]);
    }
}

