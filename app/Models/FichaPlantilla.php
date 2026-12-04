<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** Tipo de ficha: subapartados (repetibles o no) con sus campos. Se crea y cambia desde la web. */
class FichaPlantilla extends Model
{
    use SoftDeletes;
    use Concerns\RegistraCambios;

    protected $fillable = ['nombre', 'descripcion', 'secciones'];
    protected $casts = ['secciones' => 'array'];

    public const TIPOS = [
        'texto' => 'Texto', 'texto_largo' => 'Texto largo', 'numero' => 'Número', 'importe' => 'Importe', 'porcentaje' => 'Porcentaje',
        'fecha' => 'Fecha', 'iban' => 'IBAN', 'email' => 'Correo', 'telefono' => 'Teléfono', 'lista' => 'Lista de opciones', 'sino' => 'Sí / No',
    ];

    public function fichas() { return $this->hasMany(Ficha::class, 'plantilla_id'); }

    /** Pone clave (estable: no cambia al renombrar) a lo que no la tenga y limpia lo vacío. */
    public static function normalizar(array $secciones): array
    {
        $clave = function (string $texto, array &$usadas) {
            $base = Str::slug($texto, '_') ?: 'campo';
            for ($k = $base, $n = 2; in_array($k, $usadas, true); $n++) {
                $k = $base.'_'.$n;
            }
            $usadas[] = $k;

            return $k;
        };
        $clavesSec = array_values(array_filter(array_column($secciones, 'clave')));
        $out = [];
        foreach ($secciones as $s) {
            if (trim((string) ($s['nombre'] ?? '')) === '') {
                continue;
            }
            $usadas = array_values(array_filter(array_column($s['campos'] ?? [], 'clave')));
            $campos = [];
            foreach ($s['campos'] ?? [] as $c) {
                if (trim((string) ($c['etiqueta'] ?? '')) === '') {
                    continue;
                }
                $tipo = isset(self::TIPOS[$c['tipo'] ?? '']) ? $c['tipo'] : 'texto';
                $campos[] = ['clave' => ($c['clave'] ?? '') ?: $clave($c['etiqueta'], $usadas), 'etiqueta' => trim($c['etiqueta']), 'tipo' => $tipo, 'opciones' => $tipo === 'lista' ? trim((string) ($c['opciones'] ?? '')) : ''];
            }
            $out[] = ['clave' => ($s['clave'] ?? '') ?: $clave($s['nombre'], $clavesSec), 'nombre' => trim($s['nombre']), 'repetible' => ! empty($s['repetible']), 'campos' => $campos];
        }

        return $out;
    }
}
