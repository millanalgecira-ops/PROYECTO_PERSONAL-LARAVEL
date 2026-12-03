<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiToken extends Model
{
    protected $table = 'api_tokens';

    public $timestamps = false;

    protected $fillable = [
        'cliente_id',
        'usuario_id',
        'nombre',
        'token',
        'ultimo_uso_en',
        'expira_en',
        'creado_en',
    ];

    protected function casts(): array
    {
        return [
            'ultimo_uso_en' => 'datetime',
            'expira_en' => 'datetime',
            'creado_en' => 'datetime',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    /**
     * Crea un nuevo token y devuelve el token en texto plano (id|plainTextToken)
     * para enviarlo a la app Flutter, almacenando su hash SHA-256 en la BD.
     */
    public static function emitirParaCliente(Cliente $cliente, string $nombre = 'flutter-app'): string
    {
        $plainText = Str::random(48);

        $registro = self::create([
            'cliente_id' => $cliente->id,
            'nombre' => $nombre,
            'token' => hash('sha256', $plainText),
        ]);

        return $registro->id.'|'.$plainText;
    }

    public static function emitirParaUsuario(Usuario $usuario, string $nombre = 'flutter-app'): string
    {
        $plainText = Str::random(48);

        $registro = self::create([
            'usuario_id' => $usuario->id,
            'nombre' => $nombre,
            'token' => hash('sha256', $plainText),
        ]);

        return $registro->id.'|'.$plainText;
    }

    public static function buscarPorBearer(?string $bearer): ?self
    {
        if (! $bearer || trim($bearer) === '') {
            return null;
        }

        if (str_contains($bearer, '|')) {
            [$id, $plainText] = explode('|', $bearer, 2);
            $registro = self::find($id);

            if (! $registro || ! hash_equals($registro->token, hash('sha256', $plainText))) {
                return null;
            }
        } else {
            $registro = self::where('token', hash('sha256', $bearer))->first();
        }

        if (! $registro) {
            return null;
        }

        if ($registro->expira_en && $registro->expira_en->isPast()) {
            return null;
        }

        return $registro;
    }
}

