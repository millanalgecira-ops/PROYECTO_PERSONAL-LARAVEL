<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla de tokens Bearer para la API móvil (Flutter / Dart).
     * Soporta tanto "clientes" como "usuarios" (administrador / cocina).
     */
    public function up(): void
    {
        $usesIntIds = false;
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $col = DB::selectOne("SHOW COLUMNS FROM clientes LIKE 'id'");
            $usesIntIds = $col && str_starts_with(strtolower($col->Type), 'int');
        }

        Schema::create('api_tokens', function (Blueprint $table) use ($usesIntIds) {
            $table->id();
            if ($usesIntIds) {
                $table->unsignedInteger('cliente_id')->nullable();
                $table->unsignedInteger('usuario_id')->nullable();
                $table->foreign('cliente_id')->references('id')->on('clientes')->cascadeOnDelete();
                $table->foreign('usuario_id')->references('id')->on('usuarios')->cascadeOnDelete();
            } else {
                $table->foreignId('cliente_id')->nullable()->constrained('clientes')->cascadeOnDelete();
                $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->cascadeOnDelete();
            }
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

