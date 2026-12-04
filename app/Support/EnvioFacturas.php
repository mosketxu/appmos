<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Destinatarios de las facturas de Suma: salen de Entidades (4-dic-2026; antes del Excel «ToDO Alex»).
 * Cada factura se casa por CIF y, si no, por nombre o alias exacto (igual que envio_mail.py en el PC).
 * Se lee la tabla directamente: son todas las entidades, sin el filtro por usuario del modelo.
 */
class EnvioFacturas
{
    public const ESTADOS = [1 => 'activo', 0 => 'baja', 2 => 'inactivo', 3 => 'liquidada'];

    public static function nif(?string $v): string
    {
        return preg_replace('/^ES/', '', preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $v)));
    }

    public static function nombre(?string $v): string
    {
        return preg_replace('/(SLU|SLP|SL|SAU|SA)$/', '', preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(Str::ascii((string) $v))));
    }

    /** Lo que se manda al PC con la tarea: todas las entidades (para casar) con sus datos de envío. */
    public static function paraTarea(): array
    {
        return DB::table('entidades')->whereNull('deleted_at')->orderBy('id')->get()->map(fn ($e) => [
            'id' => (int) $e->id, 'entidad' => (string) $e->entidad, 'alias' => (string) $e->alias, 'nif' => (string) $e->nif,
            'idioma' => mb_strtoupper((string) $e->idioma), 'enviar' => (bool) $e->enviar_factura,
            'mail' => $e->enviar_factura ? (string) $e->factura_mail : '', 'cc' => $e->enviar_factura ? (string) $e->factura_cc : '',
            'bcc' => $e->enviar_factura ? (string) $e->factura_bcc : '', 'contacto' => (string) $e->factura_contacto, 'sexo' => (string) $e->factura_sexo,
        ])->all();
    }

    /**
     * Lista de la pantalla + contraste del lote. Devuelve ['filas' => [...], 'lote' => ...]; en el lote 'sin_entidad' (la factura no
     * es ninguna entidad) y 'sin_envio' (es entidad pero no se le manda: sin «enviar factura» o sin correo).
     */
    public static function pantalla(?array $lote): array
    {
        $entidades = DB::table('entidades')->whereNull('deleted_at')->orderBy('entidad')->get();
        $nifs = $nombres = [];
        foreach ($entidades as $e) {
            if (($n = self::nif($e->nif)) !== '') {
                $nifs[$n] ??= $e;
            }
            foreach ([$e->entidad, $e->alias] as $x) {
                if (($k = self::nombre($x)) !== '') {
                    $nombres[$k] ??= $e;
                }
            }
        }
        $enLote = $sinEntidad = $sinEnvio = $sinCorreo = [];
        foreach ($lote['facturas'] ?? [] as $f) {
            $e = $nifs[self::nif($f['cif'] ?? '')] ?? $nombres[self::nombre($f['empresa'] ?? '')] ?? null;
            if (! $e) {
                $sinEntidad[] = $f['empresa'] ?: ($f['factura'] ?? '?');
                continue;
            }
            $enLote[$e->id] = true;
            if (! $e->enviar_factura || ! str_contains((string) $e->factura_mail, '@')) {
                $sinEnvio[] = $f['empresa'];
                if ($e->enviar_factura) {
                    $sinCorreo[] = $f['empresa'];
                }
            }
        }
        $filas = [];
        foreach ($entidades as $e) {
            if (! isset($enLote[$e->id]) && ! $e->enviar_factura && ! $e->factura_mail && ! $e->facturar) {
                continue;
            }
            $filas[] = [
                'fila' => (int) $e->id, 'cliente' => (string) $e->entidad, 'mail' => (string) $e->factura_mail,
                'idioma' => mb_strtoupper((string) $e->idioma), 'estado' => self::ESTADOS[(int) $e->estado] ?? 'activo',
                'enviar' => (bool) $e->enviar_factura, 'en_lote' => isset($enLote[$e->id]),
            ];
        }
        if ($lote) {
            unset($lote['sin_cliente']);
            $lote['sin_entidad'] = array_values(array_unique($sinEntidad));
            $lote['sin_envio'] = array_values(array_unique($sinEnvio));
            $lote['sin_correo'] = array_values(array_unique($sinCorreo));
        }

        return ['filas' => $filas, 'lote' => $lote];
    }

    /** Guarda los cambios hechos en la lista (por id de entidad). Devuelve cuántas se han guardado. */
    public static function guardar(array $cambios): int
    {
        $n = 0;
        foreach ($cambios as $id => $c) {
            $datos = [];
            if (array_key_exists('mail', $c)) {
                $datos['factura_mail'] = mb_substr(trim((string) $c['mail']), 0, 500) ?: null;
            }
            if (array_key_exists('enviar', $c)) {
                $datos['enviar_factura'] = (string) $c['enviar'] === '1';
            }
            if (array_key_exists('idioma', $c)) {
                $datos['idioma'] = $c['idioma'] === 'EN' ? 'EN' : 'ES';
            }
            if ($datos) {
                $n += DB::table('entidades')->where('id', (int) $id)->whereNull('deleted_at')->update($datos + ['updated_at' => now()]);
            }
        }

        return $n;
    }
}
