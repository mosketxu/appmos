<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Una ficha de una entidad (un tema: un inmueble, un contrato…). datos = ['sec' => [clave subapartado => [filas [clave campo => valor]]],
 * 'extra' => [[etiqueta, valor]], 'notas' => '', 'enlaces' => [ids de otras fichas]]. Va cifrado (lleva IBAN y NIF).
 */
class Ficha extends Model
{
    use SoftDeletes;
    use Concerns\SoloEntidadesPermitidas;
    use Concerns\RegistraCambios;

    protected $fillable = ['entidad_id', 'plantilla_id', 'titulo', 'datos'];
    protected $casts = ['datos' => 'encrypted:array'];

    public function entidad() { return $this->belongsTo(Entidad::class); }
    public function plantilla() { return $this->belongsTo(FichaPlantilla::class, 'plantilla_id')->withTrashed(); }
    public function adjuntos() { return $this->hasMany(FichaAdjunto::class)->orderBy('id'); }

    /** [«Subapartado › Campo» => valor] solo con lo relleno. */
    public static function aplanar(array $datos, ?FichaPlantilla $plantilla): array
    {
        $out = [];
        $secciones = collect($plantilla->secciones ?? [])->keyBy('clave');
        foreach ($datos['sec'] ?? [] as $claveSec => $filas) {
            $s = $secciones[$claveSec] ?? null;
            $campos = collect($s['campos'] ?? [])->keyBy('clave');
            foreach (array_values($filas) as $i => $fila) {
                $prefijo = ($s['nombre'] ?? $claveSec).(count($filas) > 1 ? ' '.($i + 1) : '');
                foreach ($fila as $k => $v) {
                    if ((string) $v !== '') {
                        $out[$prefijo.' › '.($campos[$k]['etiqueta'] ?? $k)] = $v;
                    }
                }
            }
        }
        foreach ($datos['extra'] ?? [] as $e) {
            $out['Otros › '.($e['etiqueta'] ?? '')] = $e['valor'] ?? '';
        }
        if (($datos['notas'] ?? '') !== '') {
            $out['Notas'] = $datos['notas'];
        }
        if (! empty($datos['enlaces'])) {
            $out['Enlazada con'] = static::withoutGlobalScopes()->whereIn('id', $datos['enlaces'])->orderBy('titulo')->pluck('titulo')->implode(', ');
        }

        return $out;
    }
}
