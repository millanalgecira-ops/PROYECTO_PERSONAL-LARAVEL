<?php

use App\Http\Controllers\Api\AdminApiController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\CatalogoApiController;
use App\Http\Controllers\Api\ClienteApiController;
use App\Http\Controllers\Api\CocinaApiController;
use App\Http\Controllers\Api\PedidoPublicoApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas API para App Móvil (Flutter / Dart) - Prefijo: /api
|--------------------------------------------------------------------------
|
| Autenticación:
| - Las rutas protegidas usan Bearer Token en el header:
|   Authorization: Bearer <token>
| - El login (/api/auth/login) autentica tanto Staff (Administrador/Cocina)
|   como Clientes y retorna su rol y su token Bearer.
|
*/

// Health check API
Route::get('/ping', fn () => response()->json([
    'success' => true,
    'app' => 'La Parrilla API',
    'timestamp' => now()->toIso8601String(),
]))->name('api.ping');

/*
|--------------------------------------------------------------------------
| 1. Catálogo Público y Mesas
|--------------------------------------------------------------------------
*/
Route::get('/catalogo', [CatalogoApiController::class, 'index'])->name('api.catalogo');
Route::get('/categorias', [CatalogoApiController::class, 'categorias'])->name('api.categorias');
Route::get('/productos', [CatalogoApiController::class, 'productos'])->name('api.productos.index');
Route::get('/productos/{producto}', [CatalogoApiController::class, 'showProducto'])->name('api.productos.show');
Route::get('/mesas-disponibles', [CatalogoApiController::class, 'mesas'])->name('api.mesas.publico');

/*
|--------------------------------------------------------------------------
| 2. Autenticación y Recuperación de Contraseña
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->name('api.auth.')->group(function () {
    Route::post('/login', [AuthApiController::class, 'login'])->name('login');
    Route::post('/registro', [AuthApiController::class, 'registro'])->name('registro');
    Route::post('/recuperar-password', [AuthApiController::class, 'solicitarRecuperacion'])->name('password.enviar');
    Route::post('/restablecer-password', [AuthApiController::class, 'restablecerPassword'])->name('password.restablecer');

    Route::middleware('api.auth')->group(function () {
        Route::get('/me', [AuthApiController::class, 'me'])->name('me');
        Route::post('/logout', [AuthApiController::class, 'logout'])->name('logout');
    });
});

/*
|--------------------------------------------------------------------------
| 3. Checkout / Creación de Pedidos y Consulta por Número de Orden
|--------------------------------------------------------------------------
| Nota: POST /api/pedidos detecta automáticamente si se envía un Bearer
| token de cliente para asociar el pedido a su cuenta, o lo crea como invitado.
*/
Route::post('/pedidos', [PedidoPublicoApiController::class, 'store'])->name('api.pedidos.store');
Route::post('/carrito/procesar', [PedidoPublicoApiController::class, 'store'])->name('api.carrito.procesar');
Route::get('/pedidos/orden/{numeroOrden}', [PedidoPublicoApiController::class, 'showPorNumeroOrden'])->name('api.pedidos.porOrden');

/*
|--------------------------------------------------------------------------
| 4. Panel Cliente ("Mi Cuenta" y Carrito Sincronizado)
|--------------------------------------------------------------------------
*/
Route::middleware('api.auth:cliente')->prefix('cliente')->name('api.cliente.')->group(function () {
    Route::get('/perfil', [ClienteApiController::class, 'perfil'])->name('perfil');
    Route::put('/perfil', [ClienteApiController::class, 'actualizarPerfil'])->name('perfil.update');

    Route::get('/pedidos', [ClienteApiController::class, 'pedidos'])->name('pedidos.index');
    Route::get('/pedidos/{pedido}', [ClienteApiController::class, 'detallePedido'])->name('pedidos.show');

    Route::get('/carrito', [ClienteApiController::class, 'obtenerCarrito'])->name('carrito.index');
    Route::post('/carrito', [ClienteApiController::class, 'guardarItemCarrito'])->name('carrito.store');
    Route::delete('/carrito/{productoId}', [ClienteApiController::class, 'eliminarItemCarrito'])->name('carrito.destroyItem');
    Route::delete('/carrito', [ClienteApiController::class, 'vaciarCarrito'])->name('carrito.clear');
});

/*
|--------------------------------------------------------------------------
| 5. Panel Administrador
|--------------------------------------------------------------------------
*/
Route::middleware('api.auth:administrador')->prefix('admin')->name('api.admin.')->group(function () {
    Route::get('/dashboard', [AdminApiController::class, 'dashboard'])->name('dashboard');

    // Usuarios del staff (Administrador / Cocina)
    Route::get('/usuarios', [AdminApiController::class, 'indexUsuarios'])->name('usuarios.index');
    Route::post('/usuarios', [AdminApiController::class, 'storeUsuario'])->name('usuarios.store');
    Route::put('/usuarios/{usuario}', [AdminApiController::class, 'updateUsuario'])->name('usuarios.update');
    Route::patch('/usuarios/{usuario}/estado', [AdminApiController::class, 'toggleEstadoUsuario'])->name('usuarios.toggleEstado');

    // Productos
    Route::get('/productos', [AdminApiController::class, 'indexProductos'])->name('productos.index');
    Route::post('/productos', [AdminApiController::class, 'storeProducto'])->name('productos.store');
    Route::put('/productos/{producto}', [AdminApiController::class, 'updateProducto'])->name('productos.update');
    Route::delete('/productos/{producto}', [AdminApiController::class, 'destroyProducto'])->name('productos.destroy');
    Route::patch('/productos/{producto}/disponibilidad', [AdminApiController::class, 'toggleDisponibleProducto'])->name('productos.toggleDisponible');

    // Pedidos
    Route::get('/pedidos', [AdminApiController::class, 'indexPedidos'])->name('pedidos.index');
    Route::post('/pedidos/{pedido}/cancelar', [AdminApiController::class, 'cancelarPedido'])->name('pedidos.cancelar');
    Route::post('/pedidos/{pedido}/estado', [CocinaApiController::class, 'cambiarEstadoPedido'])->name('pedidos.cambiarEstado');
    Route::patch('/pedidos/{pedido}/estado', [CocinaApiController::class, 'cambiarEstadoPedido'])->name('pedidos.patchEstado');

    // Mesas
    Route::get('/mesas', [AdminApiController::class, 'indexMesas'])->name('mesas.index');
    Route::post('/mesas/liberar-todas', [AdminApiController::class, 'liberarTodasMesas'])->name('mesas.liberarTodas');
    Route::post('/mesas/{mesa}/liberar', [AdminApiController::class, 'liberarMesa'])->name('mesas.liberar');

    // Ventas e Ingresos
    Route::get('/ventas', [AdminApiController::class, 'indexVentas'])->name('ventas.index');
});

/*
|--------------------------------------------------------------------------
| 6. Panel Cocina (Accesible para Cocina y Administrador)
|--------------------------------------------------------------------------
*/
Route::middleware('api.auth:cocina,administrador')->prefix('cocina')->name('api.cocina.')->group(function () {
    Route::get('/comandas', [CocinaApiController::class, 'comandas'])->name('comandas');
    Route::get('/productos', [CocinaApiController::class, 'productos'])->name('productos');
    Route::post('/productos/{producto}/agotar', [CocinaApiController::class, 'agotar'])->name('productos.agotar');
    Route::post('/productos/{producto}/activar', [CocinaApiController::class, 'activar'])->name('productos.activar');
    Route::post('/pedidos/{pedido}/estado', [CocinaApiController::class, 'cambiarEstadoPedido'])->name('pedidos.cambiarEstado');
    Route::patch('/pedidos/{pedido}/estado', [CocinaApiController::class, 'cambiarEstadoPedido'])->name('pedidos.patchEstado');
});

