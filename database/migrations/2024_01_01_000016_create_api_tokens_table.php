<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla de tokens Bearer para la API móvil (Flutter / Dart).
     * Soporta tanto "clientes" como "usuarios" (administrador / cocina).
     */
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->cascadeOnDelete();
            $table->string('nombre', 100)->default('flutter-app');
            $table->string('token', 64)->unique();
            $table->dateTime('ultimo_uso_en')->nullable();
            $table->dateTime('expira_en')->nullable();
            $table->dateTime('creado_en')->useCurrent();

            $table->index('token', 'idx_api_token');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};

