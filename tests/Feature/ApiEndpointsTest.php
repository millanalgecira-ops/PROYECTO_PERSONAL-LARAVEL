<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Mesa;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Rol::create(['id' => 1, 'nombre' => 'Administrador', 'descripcion' => 'Admin']);
        Rol::create(['id' => 2, 'nombre' => 'Cocina', 'descripcion' => 'Cocina']);
    }

    public function test_api_ping_and_catalogo_work(): void
    {
        $cat = Categoria::create(['nombre' => 'Asados', 'orden' => 1, 'activa' => true]);
        Producto::create([
            'categoria_id' => $cat->id,
            'nombre' => 'Churrasco',
            'precio' => 38000,
            'popular' => true,
            'disponible' => true,
        ]);
        Mesa::create(['numero' => 1, 'estado' => 'Disponible']);

        $this->getJson('/api/ping')
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->getJson('/api/catalogo')
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonCount(1, 'categorias')
            ->assertJsonCount(1, 'productos');

        $this->getJson('/api/mesas-disponibles?solo_disponibles=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_cliente_can_register_login_and_create_order_via_api(): void
    {
        $cat = Categoria::create(['nombre' => 'Carnes', 'orden' => 1, 'activa' => true]);
        $producto = Producto::create([
            'categoria_id' => $cat->id,
            'nombre' => 'Bandeja Parrillera',
            'precio' => 42000,
            'disponible' => true,
        ]);
        Mesa::create(['numero' => 3, 'estado' => 'Disponible']);

        // 1. Registro de cliente
        $regResponse = $this->postJson('/api/auth/registro', [
            'nombres' => 'Carlos',
            'apellidos' => 'Gomez',
            'email' => 'carlos@flutter.com',
            'password' => '123456',
            'confirmar_password' => '123456',
        ]);

        $regResponse->assertStatus(201)
            ->assertJson([
                'success' => true,
                'rol' => 'cliente',
            ]);

        $token = $regResponse->json('token');
        $this->assertNotEmpty($token);

        // 2. Perfil con Bearer token
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/cliente/perfil')
            ->assertStatus(200)
            ->assertJsonPath('data.correo', 'carlos@flutter.com');

        // 3. Crear pedido desde Flutter autenticado
        $orderResponse = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/pedidos', [
                'tipo' => 'En mesa',
                'mesa_numero' => 3,
                'metodo_pago' => 'Efectivo',
                'nota_especial' => 'Sin ensalada',
                'items' => [
                    [
                        'producto_id' => $producto->id,
                        'cantidad' => 2,
                    ],
                ],
            ]);

        $orderResponse->assertStatus(201)
            ->assertJson([
                'success' => true,
                'total' => 84000,
            ]);

        $numeroOrden = $orderResponse->json('numero_orden');

        // 4. Consultar pedido por número de orden y en historial del cliente
        $this->getJson("/api/pedidos/orden/{$numeroOrden}")
            ->assertStatus(200)
            ->assertJsonPath('data.numero_orden', $numeroOrden);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/cliente/pedidos')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_admin_and_cocina_api_endpoints_work_with_token_auth(): void
    {
        Usuario::create([
            'nombre' => 'Admin General',
            'correo' => 'admin@parrilla.com',
            'password_hash' => Hash::make('admin123'),
            'rol_id' => 1,
            'activo' => true,
        ]);

        Usuario::create([
            'nombre' => 'Jefe Cocina',
            'correo' => 'cocina@parrilla.com',
            'password_hash' => Hash::make('cocina123'),
            'rol_id' => 2,
            'activo' => true,
        ]);

        $cat = Categoria::create(['nombre' => 'Bebidas', 'orden' => 2, 'activa' => true]);

        // Login como Admin
        $loginAdmin = $this->postJson('/api/auth/login', [
            'email' => 'admin@parrilla.com',
            'password' => 'admin123',
        ])->assertStatus(200);

        $adminToken = $loginAdmin->json('token');

        // Crear producto como Admin
        $prodResp = $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/productos', [
                'categoria_id' => $cat->id,
                'nombre' => 'Limonada Natural',
                'precio' => 8000,
                'disponible' => true,
            ])->assertStatus(201);

        $productoId = $prodResp->json('data.id');

        // Login como Cocina
        $loginCocina = $this->postJson('/api/auth/login', [
            'email' => 'cocina@parrilla.com',
            'password' => 'cocina123',
        ])->assertStatus(200);

        $cocinaToken = $loginCocina->json('token');

        // Cocina no puede entrar a rutas de Admin (403)
        $this->withHeader('Authorization', 'Bearer '.$cocinaToken)
            ->getJson('/api/admin/dashboard')
            ->assertStatus(403);

        // Cocina sí puede agotar producto y ver comandas
        $this->withHeader('Authorization', 'Bearer '.$cocinaToken)
            ->postJson("/api/cocina/productos/{$productoId}/agotar")
            ->assertStatus(200)
            ->assertJsonPath('data.disponible', false);

        $this->withHeader('Authorization', 'Bearer '.$cocinaToken)
            ->getJson('/api/cocina/comandas')
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }
}

