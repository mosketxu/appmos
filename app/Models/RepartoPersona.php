<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Persona entre la que se reparte la facturación de los clientes (tabla reparto_personas; se añaden desde la ficha de Entidades). */
class RepartoPersona extends Model
{
    protected $table = 'reparto_personas';
    protected $fillable = ['clave', 'nombre', 'iniciales', 'retencion'];
    protected $casts = ['retencion' => 'float'];

    public function repartos() { return $this->hasMany(EntidadReparto::class, 'persona_id'); }

    /** Iniciales por defecto de un nombre: «Marta (RUR)» → MR… se queda con la primera letra de las dos primeras palabras. */
    public static function inicialesDe(string $nombre): string
    {
        $palabras = preg_split('/[\s()]+/u', trim($nombre), -1, PREG_SPLIT_NO_EMPTY);

        return mb_strtoupper(collect($palabras)->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    }

    /** Crea una persona con clave única derivada del nombre. */
    public static function nueva(string $nombre, ?string $iniciales = null, float $retencion = 0): self
    {
        $base = Str::slug($nombre, '_') ?: 'persona';
        $clave = $base;
        for ($i = 2; static::where('clave', $clave)->exists(); $i++) {
            $clave = $base.'_'.$i;
        }

        return static::create(['clave' => $clave, 'nombre' => trim($nombre), 'iniciales' => trim((string) $iniciales) !== '' ? mb_strtoupper(trim($iniciales)) : static::inicialesDe($nombre),
            'retencion' => $retencion]);
    }
}
