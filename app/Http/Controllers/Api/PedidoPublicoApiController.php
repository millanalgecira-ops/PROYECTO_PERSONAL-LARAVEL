<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\CarritoItem;
use App\Models\Ingreso;
use App\Models\Mesa;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoEstadoHistorial;
use App\Models\PedidoItem;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class PedidoPublicoApiController extends Controller
{
    /**
     * POST /api/pedidos
     * Procesa un pedido desde la app móvil (como invitado o como cliente autenticado si envía Bearer token).
     * Acepta items tanto con formato web (`cart`: [{nombre, precio, qty}]) como móvil (`items`: [{producto_id, cantidad, nota_especial}]).
     */
    public function store(Request $request): JsonResponse
    {
        $itemsRaw = (array) $request->input('items', $request->input('cart', []));
        $tipo = $request->input('tipo', 'En mesa');
        $mesaNumero = $request->input('mesa_numero');
        $mesaIdInput = $request->input('mesa_id');
        $direccionEntrega = $request->input('direccion_entrega');
        $notaEspecial = (string) $request->input('nota_especial', $request->input('observaciones', ''));
        $metodoPago = $request->input('metodo_pago', 'Efectivo');

        if (empty($itemsRaw)) {
            return response()->json([
                'success' => false,
                'message' => 'El carrito está vacío.',
            ], 422);
        }

        if (! in_array($tipo, ['En mesa', 'Para llevar'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Tipo de pedido no válido. Use "En mesa" o "Para llevar".',
            ], 422);
        }

        if (! in_array($metodoPago, Pedido::METODOS_PAGO, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Método de pago no válido.',
                'metodos_permitidos' => Pedido::METODOS_PAGO,
            ], 422);
        }

        // Detectar si el cliente envió su Bearer token aunque la ruta sea pública
        $apiToken = ApiToken::buscarPorBearer($request->bearerToken());
        $clienteAutenticado = $apiToken?->cliente;
        $clienteId = $clienteAutenticado?->id ?? $request->input('cliente_id');
        $nombreCliente = $request->input('nombre_cliente')
            ?: ($clienteAutenticado?->nombre ?? 'Invitado');

        try {
            $pedido = DB::transaction(function () use (
                $itemsRaw,
                $tipo,
                $mesaNumero,
                $mesaIdInput,
                $direccionEntrega,
                $nombreCliente,
                $notaEspecial,
                $metodoPago,
                $clienteId
            ) {
                $mesaId = null;
                if ($mesaIdInput) {
                    $mesa = Mesa::find($mesaIdInput);
                } elseif ($mesaNumero) {
                    $mesa = Mesa::where('numero', $mesaNumero)->first();
                } else {
                    $mesa = null;
                }

                if ($mesa) {
                    $mesaId = $mesa->id;
                    $mesa->update(['estado' => 'Ocupada']);
                }

                $productoFallbackId = Producto::query()->orderBy('id')->value('id');
                $lineasPreparadas = [];
                $total = 0;

                foreach ($itemsRaw as $item) {
                    $cantidad = max(1, (int) ($item['cantidad'] ?? $item['qty'] ?? 1));
                    $producto = null;

                    if (! empty($item['producto_id'])) {
                        $producto = Producto::find($item['producto_id']);
                    } elseif (! empty($item['id'])) {
                        $producto = Producto::find($item['id']);
                    } elseif (! empty($item['nombre'])) {
                        $producto = Producto::where('nombre', $item['nombre'])->first();
                    }

                    $precioUnitario = isset($item['precio']) || isset($item['precio_unitario'])
                        ? $this->limpiarPrecio($item['precio'] ?? $item['precio_unitario'])
                        : (float) ($producto?->precio ?? 0);

                    $subtotal = $precioUnitario * $cantidad;
                    $total += $subtotal;

                    $lineasPreparadas[] = [
                        'producto_id' => $producto?->id ?? $productoFallbackId,
                        'nombre_producto' => $item['nombre'] ?? $item['nombre_producto'] ?? $producto?->nombre ?? 'Producto',
                        'cantidad' => $cantidad,
                        'precio_unitario' => $precioUnitario,
                        'subtotal' => $subtotal,
                        'nota_especial' => $item['nota_especial'] ?? null,
                    ];
                }

                $numeroOrden = strtoupper(substr(md5(uniqid((string) random_int(0, PHP_INT_MAX), true)), 0, 8));

                $pedido = Pedido::create([
                    'numero_orden' => $numeroOrden,
                    'cliente_id' => $clienteId,
                    'mesa_id' => $mesaId,
                    'direccion_entrega' => $direccionEntrega,
                    'tipo' => $tipo,
                    'estado' => 'Recibido',
                    'subtotal' => $total,
                    'total' => $total,
                    'observaciones' => $notaEspecial,
                ]);

                foreach ($lineasPreparadas as $linea) {
                    PedidoItem::create(array_merge($linea, ['pedido_id' => $pedido->id]));
                }

                PedidoEstadoHistorial::create([
                    'pedido_id' => $pedido->id,
                    'estado' => 'Recibido',
                ]);

                Pago::create([
                    'pedido_id' => $pedido->id,
                    'metodo' => $metodoPago,
                    'total_pagado' => $total,
                ]);

                Ingreso::create([
                    'pedido_id' => $pedido->id,
                    'descripcion' => "Pedido #{$numeroOrden} - {$nombreCliente}",
                    'metodo' => $metodoPago,
                    'monto' => $total,
                    'fecha' => now()->toDateString(),
                ]);

                // Si el cliente tenía carrito persistido en BD, limpiarlo
                if ($clienteId) {
                    CarritoItem::where('cliente_id', $clienteId)->delete();
                }

                return $pedido->load(['mesa', 'cliente:id,nombre,correo,telefono', 'pago', 'items']);
            });

            return response()->json([
                'success' => true,
                'message' => 'Pedido registrado exitosamente',
                'numero_orden' => $pedido->numero_orden,
                'pedido_id' => $pedido->id,
                'total' => (float) $pedido->total,
                'data' => $pedido,
            ], 201);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al procesar el pedido: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/pedidos/orden/{numeroOrden}
     * Consulta el estado y detalle de un pedido por su código de orden (8 caracteres).
     */
    public function showPorNumeroOrden(string $numeroOrden): JsonResponse
    {
        $pedido = Pedido::with(['mesa', 'cliente:id,nombre,correo,telefono', 'pago', 'items', 'historialEstados'])
            ->where('numero_orden', strtoupper(trim($numeroOrden)))
            ->first();

        if (! $pedido) {
            return response()->json([
                'success' => false,
                'message' => 'No se encontró ningún pedido con ese número de orden.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $pedido,
        ]);
    }

    private function limpiarPrecio(mixed $precio): float
    {
        return is_numeric($precio)
            ? (float) $precio
            : (float) preg_replace('/[^0-9.]/', '', (string) $precio);
    }
}

