<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Publico\HomeController;
use App\Models\Categoria;
use App\Models\Mesa;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogoApiController extends Controller
{
    /**
     * GET /api/catalogo
     * Devuelve el catálogo completo (categorías activas + productos) listo para Flutter.
     */
    public function index(): JsonResponse
    {
        $categorias = Categoria::where('activa', true)
            ->orderBy('orden')
            ->orderBy('nombre')
            ->withCount([
                'productos as total_productos',
                'productos as disponibles' => fn ($q) => $q->where('disponible', true),
            ])
            ->get();

        $productos = Producto::with('categoria:id,nombre')
            ->whereHas('categoria', fn ($q) => $q->where('activa', true))
            ->orderByDesc('popular')
            ->orderBy('nombre')
            ->get()
            ->values()
            ->map(function (Producto $producto, int $index) {
                $imgs = HomeController::IMAGENES_DEFECTO;

                return [
                    'id' => $producto->id,
                    'categoria_id' => $producto->categoria_id,
                    'categoria_nombre' => $producto->categoria?->nombre,
                    'nombre' => $producto->nombre,
                    'descripcion' => $producto->descripcion,
                    'imagen_url' => $producto->imagen_url ?: $imgs[$index % count($imgs)],
                    'precio' => (float) $producto->precio,
                    'popular' => (bool) $producto->popular,
                    'disponible' => (bool) $producto->disponible,
                ];
            });

        return response()->json([
            'success' => true,
            'categorias' => $categorias,
            'productos' => $productos,
        ]);
    }

    /**
     * GET /api/categorias
     * Lista las categorías activas (opcionalmente con sus productos si ?include_productos=1).
     */
    public function categorias(Request $request): JsonResponse
    {
        $query = Categoria::where('activa', true)
            ->orderBy('orden')
            ->orderBy('nombre')
            ->withCount([
                'productos as total_productos',
                'productos as disponibles' => fn ($q) => $q->where('disponible', true),
            ]);

        if ($request->boolean('include_productos')) {
            $query->with(['productos' => fn ($q) => $q->orderByDesc('popular')->orderBy('nombre')]);
        }

        return response()->json([
            'success' => true,
            'data' => $query->get(),
        ]);
    }

    /**
     * GET /api/productos
     * Lista productos del catálogo con filtros opcionales: ?categoria_id=, ?disponible=, ?popular=, ?search=
     */
    public function productos(Request $request): JsonResponse
    {
        $productos = Producto::with('categoria:id,nombre')
            ->whereHas('categoria', fn ($q) => $q->where('activa', true))
            ->when($request->filled('categoria_id'), fn ($q) => $q->where('categoria_id', $request->query('categoria_id')))
            ->when($request->filled('disponible'), fn ($q) => $q->where('disponible', $request->boolean('disponible')))
            ->when($request->filled('popular'), fn ($q) => $q->where('popular', $request->boolean('popular')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.trim((string) $request->query('search')).'%';
                $q->where(fn ($sub) => $sub->where('nombre', 'like', $term)->orWhere('descripcion', 'like', $term));
            })
            ->orderByDesc('popular')
            ->orderBy('nombre')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $productos,
        ]);
    }

    /**
     * GET /api/productos/{producto}
     * Detalle de un producto individual.
     */
    public function showProducto(Producto $producto): JsonResponse
    {
        $producto->load('categoria:id,nombre');

        return response()->json([
            'success' => true,
            'data' => $producto,
        ]);
    }

    /**
     * GET /api/mesas-disponibles
     * Lista las mesas (para elegir mesa en el checkout de la app móvil).
     */
    public function mesas(Request $request): JsonResponse
    {
        $soloDisponibles = $request->boolean('solo_disponibles', false);

        $mesas = Mesa::query()
            ->when($soloDisponibles, fn ($q) => $q->where('estado', 'Disponible'))
            ->orderBy('numero')
            ->get(['id', 'numero', 'estado']);

        return response()->json([
            'success' => true,
            'data' => $mesas,
        ]);
    }
}

