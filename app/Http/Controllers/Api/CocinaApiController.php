<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoAgotamiento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CocinaApiController extends Controller
{
    /**
     * GET /api/cocina/comandas
     * Lista las comandas activas ordenadas por prioridad de estado y antigüedad.
     */
    public function comandas(Request $request): JsonResponse
    {
        $orden = ['Recibido' => 1, 'En preparacion' => 2, 'Listo' => 3, 'Entregado' => 4];

        $pedidos = Pedido::with(['mesa', 'cliente:id,nombre,correo,telefono', 'items'])
            ->whereNotIn('estado', ['Pagado', 'Cancelado'])
            ->get()
            ->sortBy('creado_en')
            ->sortBy(fn (Pedido $pedido) => $orden[$pedido->estado] ?? 99)
            ->values();

        $filtro = $request->query('estado', 'todos');
        $conteo = $pedidos->countBy('estado');
        $lista = $filtro === 'todos' ? $pedidos : $pedidos->where('estado', $filtro)->values();

        return response()->json([
            'success' => true,
            'filtro' => $filtro,
            'conteo' => $conteo,
            'data' => $lista,
        ]);
    }

    /**
     * GET /api/cocina/productos
     * Lista los productos para control de disponibilidad en cocina.
     */
    public function productos(): JsonResponse
    {
        $productos = Producto::with('categoria')
            ->orderByDesc('disponible')
            ->join('categorias', 'categorias.id', '=', 'productos.categoria_id')
            ->orderBy('categorias.nombre')
            ->orderBy('productos.nombre')
            ->select('productos.*')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $productos,
        ]);
    }

    /**
     * POST /api/cocina/productos/{producto}/agotar
     * Marca un producto como agotado y registra la incidencia.
     */
    public function agotar(Request $request, Producto $producto): JsonResponse
    {
        $producto->update(['disponible' => false]);

        ProductoAgotamiento::create([
            'producto_id' => $producto->id,
            'reportado_por' => Auth::guard('web')->id(),
            'motivo' => $request->input('motivo', 'Reportado por cocina'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Producto marcado como agotado.',
            'data' => $producto->fresh('categoria'),
        ]);
    }

    /**
     * POST /api/cocina/productos/{producto}/activar
     * Reactiva un producto en el catálogo.
     */
    public function activar(Producto $producto): JsonResponse
    {
        $producto->update(['disponible' => true]);

        return response()->json([
            'success' => true,
            'message' => 'Producto reactivado en el catálogo.',
            'data' => $producto->fresh('categoria'),
        ]);
    }

    /**
     * PATCH / POST /api/staff/pedidos/{pedido}/estado
     * Cambia el estado de un pedido (accesible tanto para Administrador como Cocina).
     */
    public function cambiarEstadoPedido(Request $request, Pedido $pedido): JsonResponse
    {
        $estado = $request->input('estado');

        if (! in_array($estado, Pedido::ESTADOS, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Estado no válido.',
                'estados_permitidos' => Pedido::ESTADOS,
            ], 422);
        }

        $pedido->update(['estado' => $estado]);

        $pedido->historialEstados()->create([
            'estado' => $estado,
            'cambiado_por' => Auth::guard('web')->id(),
        ]);

        if (in_array($estado, ['Pagado', 'Cancelado'], true)) {
            $pedido->mesa?->liberar();
        }

        return response()->json([
            'success' => true,
            'message' => "Estado actualizado a: {$estado}",
            'data' => $pedido->fresh(['mesa', 'cliente:id,nombre,correo,telefono', 'items', 'pago']),
        ]);
    }
}

