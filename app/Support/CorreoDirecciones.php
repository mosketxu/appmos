<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Direcciones para autocompletar en ✉ Correo: salen de lo enviado y recibido en el propio buzón. Las que el usuario quita no vuelven a salir.
 * Son datos personales: solo se guardan dentro del almacén cifrado de Confidencialidad (cerrado = no hay sugerencias).
 */
class CorreoDirecciones
{
    protected static function ruta(string $buzon): ?string
    {
        if (! Confidencialidad::almacenAbierto()) {
            return null;
        }
        $dir = storage_path('app/confidencialidad/_correo_direcciones');
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return $dir.'/'.md5(mb_strtolower($buzon)).'.json';
    }

    /** Cambia el fichero con él bloqueado. */
    protected static function cambiar(string $buzon, callable $f): void
    {
        if (! ($ruta = self::ruta($buzon)) || ! ($h = @fopen($ruta, 'c+'))) {
            return;
        }
        flock($h, LOCK_EX);
        $d = json_decode((string) stream_get_contents($h), true) ?: ['cosechado' => 0, 'dir' => []];
        $d = $f($d);
        ftruncate($h, 0);
        rewind($h);
        fwrite($h, json_encode($d, JSON_UNESCAPED_UNICODE));
        flock($h, LOCK_UN);
        fclose($h);
        @chmod($ruta, 0600);
    }

    protected static function leer(string $buzon): array
    {
        $ruta = self::ruta($buzon);

        return ($ruta && is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null) ?: ['cosechado' => 0, 'dir' => []];
    }

    /** Relee el buzón como mucho cada 12 horas. */
    public static function cosechar(string $buzon): void
    {
        if (! self::ruta($buzon) || self::leer($buzon)['cosechado'] > time() - 43200) {
            return;
        }
        $usos = GraphMail::direccionesUsadas($buzon);
        self::cambiar($buzon, function (array $d) use ($usos, $buzon) {
            $nuevo = [];
            foreach ($usos as [$email, $nombre, $peso]) {
                $e = mb_strtolower(trim($email));
                if ($e === mb_strtolower($buzon) || ! filter_var($e, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $nuevo[$e] ??= ['n' => '', 'v' => 0, 'o' => $d['dir'][$e]['o'] ?? false];
                $nuevo[$e]['v'] += $peso;
                if ($nombre !== '' && mb_strtolower($nombre) !== $e) {
                    $nuevo[$e]['n'] = $nombre;
                }
            }

            return ['cosechado' => time(), 'dir' => $nuevo + $d['dir']];      // las que ya no salen en lo reciente se conservan
        });
    }

    /** @return array<int, array{email: string, nombre: string}> */
    public static function sugerir(string $buzon, string $q, array $excluir = []): array
    {
        $q = mb_strtolower(Str::ascii(trim($q)));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $excluir = array_map('mb_strtolower', $excluir);
        $hay = array_filter(self::leer($buzon)['dir'], fn ($x, $e) => ! $x['o'] && ! in_array($e, $excluir, true) && str_contains($e.' '.mb_strtolower(Str::ascii($x['n'])), $q), ARRAY_FILTER_USE_BOTH);
        uasort($hay, fn ($a, $b) => $b['v'] <=> $a['v']);

        return array_map(fn ($e) => ['email' => $e, 'nombre' => $hay[$e]['n']], array_slice(array_keys($hay), 0, 8));
    }

    public static function ocultar(string $buzon, string $email): void
    {
        $e = mb_strtolower($email);
        self::cambiar($buzon, function (array $d) use ($e) {
            if (isset($d['dir'][$e])) {
                $d['dir'][$e]['o'] = true;
            }

            return $d;
        });
    }

    /** Direcciones a las que se acaba de escribir: suben y, si estaban quitadas, vuelven (se han usado a propósito). */
    public static function usadas(string $buzon, array $emails): void
    {
        self::cambiar($buzon, function (array $d) use ($emails) {
            foreach ($emails as $e) {
                $e = mb_strtolower($e);
                $d['dir'][$e] = ['n' => $d['dir'][$e]['n'] ?? '', 'v' => ($d['dir'][$e]['v'] ?? 0) + 3, 'o' => false];
            }

            return $d;
        });
    }
}
