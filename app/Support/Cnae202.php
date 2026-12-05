<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * CNAE del 202 1P presentado (5-dic-2026, Alex): el PDF del 1P del ejercicio (casilla del Seguimiento de Impuestos) trae el CNAE vigente
 * (CNAE-2025); es el que vale para el resto de pagos y manda sobre el de Entidades, que se corrige si no coincide.
 */
class Cnae202
{
    /** CNAE de 4 cifras del 202 1P presentado de la entidad en ese ejercicio, o null si no hay PDF, no se lee o no es de su NIF. */
    public static function delP1(int $entidadId, int $ejercicio): ?string
    {
        $doc = DB::table('impuesto_documentos')->where(['entidad_id' => $entidadId, 'modelo' => '202', 'ejercicio' => $ejercicio, 'periodo' => 'P1', 'tipo' => 'presentado'])
            ->whereNull('quitado_at')->orderByDesc('id')->first(['id', 'almacen', 'sha256']);
        if (! $doc || ! $doc->almacen) {
            return null;
        }
        $nif = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) DB::table('entidades')->where('id', $entidadId)->value('nif')));
        $nif = preg_replace('/^ES(?=[A-Z0-9]{9}$)/', '', $nif);

        $leido = Cache::rememberForever('cnae202p1:'.$doc->id.':'.$doc->sha256, function () use ($doc) {
            $ruta = Storage::disk('local')->path($doc->almacen);
            if (! is_file($ruta)) {
                return null;
            }
            $r = Process::timeout(60)->run(['gs', '-q', '-dNOPAUSE', '-dBATCH', '-sDEVICE=txtwrite', '-sOutputFile=-', $ruta]);
            $t = $r->successful() ? $r->output() : '';

            return preg_match('/CNAE actividad principal[ .]*(\d{4})/u', $t, $m) ? ['cnae' => $m[1], 'texto' => strtoupper(preg_replace('/\s+/', '', $t))] : null;
        });
        if (! $leido || ($nif !== '' && ! str_contains($leido['texto'], $nif))) {
            return null;   // sin CNAE, o el PDF no es de esta empresa: no se usa
        }

        return $leido['cnae'];
    }

    /** Primer código de 4 cifras del campo CNAE de Entidades ('' si no hay). */
    public static function deEntidad(?string $cnae): string
    {
        return preg_match('/\b(\d{4})\b/', (string) $cnae, $m) ? $m[1] : '';
    }

    /** Si el CNAE del 1P no coincide con el de Entidades, lo corrige allí (queda en el registro de cambios). Devuelve el CNAE anterior si cambió. */
    public static function sincronizarEntidad(int $entidadId, string $cnaeP1): ?string
    {
        $actual = (string) DB::table('entidades')->where('id', $entidadId)->value('cnae');
        $viejo = self::deEntidad($actual);
        if ($viejo === $cnaeP1) {
            return null;
        }
        $nuevo = $viejo === '' ? trim($cnaeP1.' '.$actual) : preg_replace('/\b'.$viejo.'\b/', $cnaeP1, $actual, 1);
        Cambios::actualizarEntidad($entidadId, ['cnae' => $nuevo]);

        return $viejo === '' ? '(vacío)' : $viejo;
    }
}
