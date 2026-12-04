<?php

namespace App\Support;

use App\Models\Cambio;
use App\Models\Entidad;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Registro de cambios de las entidades y sus datos, con «Deshacer» (4-dic-2026, Alex). */
class Cambios
{
    /** tipo => [modelo, nombre que se enseña] */
    public const TIPOS = [
        'entidad' => [\App\Models\Entidad::class, 'Entidad'],
        'contacto' => [\App\Models\ContactoEntidad::class, 'Contacto'],
        'pu' => [\App\Models\Pu::class, 'PU'],
        'pu_adjunto' => [\App\Models\PuAdjunto::class, 'Adjunto de PU'],
        'impuesto' => [\App\Models\EntidadImpuesto::class, 'Impuesto'],
        'reparto' => [\App\Models\EntidadReparto::class, 'Reparto'],
        'historial' => [\App\Models\EntidadHistorico::class, 'Historial'],
        'ficha' => [\App\Models\Ficha::class, 'Ficha'],
        'ficha_adjunto' => [\App\Models\FichaAdjunto::class, 'Adjunto de ficha'],
        'plantilla' => [\App\Models\FichaPlantilla::class, 'Plantilla de ficha'],
    ];

    protected static ?string $lote = null;

    /** Lo hecho en una misma petición comparte lote (una PU y sus adjuntos, por ejemplo). */
    public static function lote(): string
    {
        return static::$lote ??= (string) Str::uuid();
    }

    public static function nuevoLote(): void
    {
        static::$lote = null;
    }

    protected static function hayTabla(): bool
    {
        return Schema::hasTable('cambios');
    }

    public static function tipoDe(Model $m): ?string
    {
        foreach (static::TIPOS as $tipo => [$clase]) {
            if ($m instanceof $clase) {
                return $tipo;
            }
        }

        return null;
    }

    public static function anotar(Model $m, string $accion, ?array $antes, ?array $despues): ?Cambio
    {
        $tipo = static::tipoDe($m);
        if (! $tipo || ! static::hayTabla()) {
            return null;
        }
        $entidadId = match ($tipo) {
            'entidad' => $m->getKey(),
            'pu_adjunto' => DB::table('pus')->where('id', $m->pu_id)->value('entidad_id'),
            'ficha_adjunto' => DB::table('fichas')->where('id', $m->ficha_id)->value('entidad_id'),
            'plantilla' => null,
            default => $m->entidad_id,
        };
        $nombre = match ($tipo) {
            'entidad' => $m->entidad,
            'pu' => $m->destino,
            'ficha' => $m->titulo,
            'pu_adjunto', 'ficha_adjunto', 'plantilla' => $m->nombre,
            default => null,
        };

        return Cambio::create([
            'entidad_id' => $entidadId, 'tipo' => $tipo, 'registro_id' => $m->getKey(), 'accion' => $accion,
            'antes' => $antes, 'despues' => $despues, 'nombre' => $nombre === null ? null : mb_substr((string) $nombre, 0, 255),
            'user_id' => auth()->id(), 'lote' => static::lote(),
        ]);
    }

    /** Para las pantallas que escriben en entidades sin pasar por el modelo: guarda y deja constancia. */
    public static function actualizarEntidad(int $id, array $datos): int
    {
        $antes = (array) DB::table('entidades')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $antes) {
            return 0;
        }
        $n = DB::table('entidades')->where('id', $id)->update($datos + ['updated_at' => now()]);
        $despues = (array) DB::table('entidades')->where('id', $id)->first();
        $campos = array_filter(array_keys($datos), fn ($c) => (string) ($antes[$c] ?? '') !== (string) ($despues[$c] ?? ''));
        if ($campos) {
            $m = (new Entidad())->setRawAttributes($despues);
            $solo = array_flip($campos);
            static::anotar($m, 'modificado', array_intersect_key($antes, $solo), array_intersect_key($despues, $solo));
        }

        return $n;
    }

    /** Motivo por el que no se puede deshacer (null = se puede). */
    public static function impedimento(Cambio $c, ?User $u = null): ?string
    {
        $u ??= auth()->user();
        if (! $u || ! $u->can('entidades.editar')) {
            return 'No tienes permiso de edición.';
        }
        if ($c->entidad_id) {
            $ids = Accesos::entidadesPermitidas($u);
            if ($ids !== null && ! in_array((int) $c->entidad_id, $ids, true)) {
                return 'No es una de tus entidades.';
            }
        }
        if ($c->deshecho_en) {
            return 'Ya está deshecho.';
        }
        if ($c->tipo === 'entidad' && $c->accion !== 'modificado') {
            return 'El alta o el borrado de una entidad entera no se deshace desde aquí.';
        }
        $reservado = $c->tipo === 'reparto' || ($c->tipo === 'entidad' && array_key_exists('suma_id', $c->antes ?? []));
        if ($reservado && ! $u->can('entidades.altas')) {
            return 'Responsables y reparto solo los cambia Admin o Suma.';
        }

        return null;
    }

    protected static function tabla(Cambio $c): string
    {
        return (new (static::TIPOS[$c->tipo][0]))->getTable();
    }

    /** Campos que se han vuelto a tocar después de este cambio (deshacer los pisaría). */
    public static function tocadosDespues(Cambio $c): array
    {
        if ($c->accion !== 'modificado') {
            return [];
        }
        $ahora = (array) DB::table(static::tabla($c))->where('id', $c->registro_id)->first();
        $out = [];
        foreach ($c->despues ?? [] as $campo => $valor) {
            if (static::comparable($c->tipo, $campo, $ahora[$campo] ?? null) !== static::comparable($c->tipo, $campo, $valor)) {
                $out[] = static::etiqueta($campo);
            }
        }

        return $out;
    }

    protected static function comparable(string $tipo, string $campo, $v): string
    {
        return (string) ($tipo === 'ficha' && $campo === 'datos' ? static::descifrar($v) : $v);
    }

    protected static function descifrar($v): string
    {
        try {
            return $v === null || $v === '' ? '' : Crypt::decryptString($v);
        } catch (\Throwable $e) {
            return (string) $v;
        }
    }

    /** Deshace un cambio. Devuelve null si va bien o el texto del problema. */
    public static function deshacer(Cambio $c): ?string
    {
        if ($motivo = static::impedimento($c)) {
            return $motivo;
        }
        static::nuevoLote();
        try {
            DB::transaction(function () use ($c) {
                static::aplicarInverso($c);
                // al recuperar una PU o ficha borrada vuelven también sus adjuntos borrados a la vez
                if ($c->accion === 'borrado' && in_array($c->tipo, ['pu', 'ficha'], true)) {
                    $hijos = Cambio::where('lote', $c->lote)->where('tipo', $c->tipo.'_adjunto')->where('accion', 'borrado')->whereNull('deshecho_en')->get();
                    foreach ($hijos as $h) {
                        if ((int) ($h->antes[$c->tipo.'_id'] ?? 0) === (int) $c->registro_id) {
                            static::aplicarInverso($h);
                        }
                    }
                }
            });
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);

            return 'No se ha podido deshacer: choca con datos actuales (¿nombre o NIF repetido, o ya no existe lo relacionado?).';
        }
        Accesos::olvidar();

        return null;
    }

    protected static function aplicarInverso(Cambio $c): void
    {
        $clase = static::TIPOS[$c->tipo][0];
        $tabla = static::tabla($c);
        $conPapelera = in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($clase), true);
        $fila = fn () => (array) DB::table($tabla)->where('id', $c->registro_id)->first();
        if ($c->accion === 'modificado') {
            $antes = $fila();
            if (! $antes) {
                throw new \Illuminate\Database\QueryException('', '', [], new \Exception('ya no existe'));
            }
            DB::table($tabla)->where('id', $c->registro_id)->update($c->antes + ['updated_at' => now()]);
            $accion = 'modificado';
            [$a, $d] = [array_intersect_key($antes, $c->antes), $c->antes];
        } elseif ($c->accion === 'creado') {
            $antes = $fila();
            if ($conPapelera) {
                DB::table($tabla)->where('id', $c->registro_id)->update(['deleted_at' => now()]);
            } else {
                DB::table($tabla)->where('id', $c->registro_id)->delete();
            }
            [$accion, $a, $d] = ['borrado', $antes ?: $c->despues, null];
        } else {
            if ($conPapelera && $fila()) {
                DB::table($tabla)->where('id', $c->registro_id)->update(['deleted_at' => null]);
            } else {
                DB::table($tabla)->insert($c->antes);
            }
            [$accion, $a, $d] = ['creado', null, $fila()];
        }
        $m = (new $clase())->setRawAttributes($d ?: $a);
        $m->setAttribute('id', $c->registro_id);
        static::anotar($m, $accion, $a, $d)?->update(['deshace_id' => $c->id]);
        $c->update(['deshecho_en' => now(), 'deshecho_por' => auth()->id()]);
    }

    public static function etiqueta(string $campo): string
    {
        $nombres = [
            'entidad' => 'Nombre', 'nif' => 'NIF', 'suma_id' => 'Responsable Suma', 'emailgral' => 'Email general', 'emailadm' => 'Email administración',
            'tfno' => 'Teléfono', 'codpostal' => 'C.P.', 'direccion' => 'Dirección', 'iban1' => 'IBAN 1', 'iban2' => 'IBAN 2', 'iban3' => 'IBAN 3',
            'us' => 'Usuario', 'us2' => 'Usuario 2', 'ps' => 'Contraseña', 'titulo' => 'Título', 'datos' => 'Contenido', 'secciones' => 'Subapartados', 'tamano' => 'Tamaño', 'plantilla_id' => 'Tipo de ficha',
        ];

        return $nombres[$campo] ?? Str::ucfirst(str_replace(['_id', '_'], ['', ' '], $campo));
    }

    /** Líneas legibles [campo, antes, después] de un cambio. */
    public static function detalle(Cambio $c): array
    {
        $antes = static::legible($c, $c->antes);
        $despues = static::legible($c, $c->despues);
        $out = [];
        foreach (array_unique(array_merge(array_keys($antes), array_keys($despues))) as $k) {
            $a = (string) ($antes[$k] ?? '');
            $d = (string) ($despues[$k] ?? '');
            if ($a !== $d) {
                $out[] = [$k, $a, $d];
            }
        }

        return $out;
    }

    protected static function legible(Cambio $c, ?array $datos): array
    {
        $out = [];
        foreach ($datos ?? [] as $campo => $v) {
            if (in_array($campo, ['id', 'created_at', 'updated_at', 'deleted_at', 'entidad_id', 'ruta', 'user_id', 'pu_id', 'ficha_id'], true)) {
                continue;
            }
            if ($c->tipo === 'ficha' && $campo === 'datos') {
                $plantilla = \App\Models\FichaPlantilla::withTrashed()->find(\App\Models\Ficha::withoutGlobalScopes()->withTrashed()->whereKey($c->registro_id)->value('plantilla_id'));
                $out += \App\Models\Ficha::aplanar(json_decode(static::descifrar($v), true) ?: [], $plantilla);

                continue;
            }
            if ($c->tipo === 'plantilla' && $campo === 'secciones') {
                foreach (json_decode((string) $v, true) ?: [] as $s) {
                    $out['Subapartado '.$s['nombre']] = implode(', ', array_column($s['campos'] ?? [], 'etiqueta')).(empty($s['repetible']) ? '' : ' (repetible)');
                }

                continue;
            }
            if ($campo === 'plantilla_id' && $v) {
                $v = DB::table('ficha_plantillas')->where('id', $v)->value('nombre') ?: $v;
            }
            if ($campo === 'suma_id' && $v) {
                $v = DB::table('sumas')->where('id', $v)->value('nombre') ?: $v;
            }
            $out[static::etiqueta($campo)] = $v;
        }

        return $out;
    }
}
