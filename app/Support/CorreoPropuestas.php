<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Qué botón propio le toca a un correo de ✉ Correo. Sin IA (no sale nada hacia fuera): se mira qué remitentes y asuntos hay ya en las carpetas a las que mueven los botones.
 * Solo propone; nunca mueve ni envía solo. Son datos personales: solo se guardan en el almacén cifrado de Confidencialidad (cerrado = no hay propuestas).
 */
class CorreoPropuestas
{
    private const GENERICOS = ['gmail.com', 'hotmail.com', 'hotmail.es', 'outlook.com', 'outlook.es', 'yahoo.com', 'yahoo.es', 'icloud.com', 'live.com'];

    private const POR_CARPETA = 150;

    private array $remitente = [];

    private array $dominio = [];

    private array $asunto = [];

    private array $vetos = [];

    protected static function ruta(string $buzon): ?string
    {
        if (! Confidencialidad::almacenAbierto()) {
            return null;
        }
        $dir = storage_path('app/confidencialidad/_correo_propuestas');
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return $dir.'/'.md5(mb_strtolower($buzon)).'.json';
    }

    protected static function leer(string $buzon): array
    {
        $r = self::ruta($buzon);

        return ($r && is_file($r) ? json_decode((string) file_get_contents($r), true) : null) ?: ['cosechado' => 0, 'm' => [], 'vetos' => []];
    }

    protected static function cambiar(string $buzon, callable $f): void
    {
        if (! ($r = self::ruta($buzon)) || ! ($h = @fopen($r, 'c+'))) {
            return;
        }
        flock($h, LOCK_EX);
        $d = json_decode((string) stream_get_contents($h), true) ?: ['cosechado' => 0, 'm' => [], 'vetos' => []];
        $d = $f($d);
        ftruncate($h, 0);
        rewind($h);
        fwrite($h, json_encode($d, JSON_UNESCAPED_UNICODE));
        flock($h, LOCK_UN);
        fclose($h);
        @chmod($r, 0600);
    }

    /** El asunto sin «RE:», números ni meses: «Rentas octubre 2026» y «RE: Rentas noviembre 2026» son el mismo. */
    public static function normalizar(string $asunto): string
    {
        $a = mb_strtolower(Str::ascii($asunto));
        $a = preg_replace('/^(\s*(re|rv|fw|fwd|resp)\s*:)+/', '', $a);
        $a = preg_replace('/\b(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre|january|february|march|april|may|june|july|august|september|october|november|december)\b/', 'mes', $a);
        $a = trim(preg_replace(['/\d+/', '/[^a-z#]+/'], ['#', ' '], $a));

        return mb_strlen(str_replace(['#', ' ', 'mes'], '', $a)) >= 6 ? $a : '';
    }

    /** Relee las carpetas de los botones: como mucho cada 12 horas, o si han cambiado las carpetas. */
    public static function cosechar(string $buzon, array $carpetas): void
    {
        $carpetas = array_values(array_unique(array_filter($carpetas)));
        sort($carpetas);
        $d = self::leer($buzon);
        if (! self::ruta($buzon) || ! $carpetas || ($d['cosechado'] > time() - 43200 && array_keys($d['m']) === $carpetas)) {
            return;
        }
        $m = [];
        foreach ($carpetas as $c) {
            try {
                $m[$c] = array_map(fn ($x) => [mb_strtolower($x['de']), self::normalizar($x['asunto'])], GraphMail::muestraCarpeta($buzon, $c, self::POR_CARPETA));
            } catch (\Throwable $e) {
                $m[$c] = $d['m'][$c] ?? [];
            }
        }
        self::cambiar($buzon, fn (array $v) => ['cosechado' => time(), 'm' => $m] + $v);
    }

    /** Se acaba de mover un correo a la carpeta de un botón: se aprende al momento. */
    public static function aprender(string $buzon, string $carpeta, string $de, string $asunto): void
    {
        self::cambiar($buzon, function (array $d) use ($carpeta, $de, $asunto) {
            if (isset($d['m'][$carpeta])) {
                array_unshift($d['m'][$carpeta], [mb_strtolower($de), self::normalizar($asunto)]);
                $d['m'][$carpeta] = array_slice($d['m'][$carpeta], 0, self::POR_CARPETA);
                $d['vetos'] = array_values(array_diff($d['vetos'] ?? [], [md5(mb_strtolower($de).'|'.$carpeta)]));
            }

            return $d;
        });
    }

    /** «No, esta no»: no se vuelve a proponer esa carpeta para ese remitente (hasta que se mueva allí a propósito). */
    public static function vetar(string $buzon, string $carpeta, string $de): void
    {
        self::cambiar($buzon, function (array $d) use ($carpeta, $de) {
            $d['vetos'] = array_values(array_unique(array_merge($d['vetos'] ?? [], [md5(mb_strtolower($de).'|'.$carpeta)])));

            return $d;
        });
    }

    public static function para(string $buzon): self
    {
        return self::desde(self::leer($buzon), $buzon);
    }

    public static function desde(array $d, string $buzon): self
    {
        $x = new self;
        $x->vetos = array_flip($d['vetos'] ?? []);
        $propio = substr((string) strrchr(mb_strtolower($buzon), '@'), 1);
        foreach ($d['m'] ?? [] as $carpeta => $muestras) {
            foreach ($muestras as [$de, $asunto]) {
                if ($de !== '' && $de !== mb_strtolower($buzon)) {
                    $x->remitente[$de][$carpeta] = ($x->remitente[$de][$carpeta] ?? 0) + 1;
                    $dom = substr((string) strrchr($de, '@'), 1);
                    if ($dom !== '' && $dom !== $propio && ! in_array($dom, self::GENERICOS, true)) {
                        $x->dominio[$dom][$carpeta] = ($x->dominio[$dom][$carpeta] ?? 0) + 1;
                    }
                }
                if ($asunto !== '') {
                    $x->asunto[$asunto][$carpeta] = ($x->asunto[$asunto][$carpeta] ?? 0) + 1;
                }
            }
        }

        return $x;
    }

    /** La carpeta que toca, solo si está claro. @return array{carpeta: string, motivo: string}|null */
    public function sugerir(string $de, string $asunto): ?array
    {
        $de = mb_strtolower($de);
        $dom = substr((string) strrchr($de, '@'), 1);
        $pruebas = [      // [reparto por carpeta, correos mínimos, parte mínima, motivo]
            [$this->asunto[self::normalizar($asunto)] ?? [], 1, 0.75, 'por el asunto'],
            [$this->remitente[$de] ?? [], 2, 0.6, 'por el remitente'],
            [$this->dominio[$dom] ?? [], 5, 0.8, 'por el dominio del remitente'],
        ];
        foreach ($pruebas as [$reparto, $minimo, $parte, $motivo]) {
            if (! $reparto) {
                continue;
            }
            arsort($reparto);
            $carpeta = (string) array_key_first($reparto);
            if (array_sum($reparto) >= $minimo && reset($reparto) / array_sum($reparto) >= $parte && ! isset($this->vetos[md5($de.'|'.$carpeta)])) {
                return ['carpeta' => $carpeta, 'motivo' => $motivo];
            }
        }

        return null;
    }

    /**
     * Respaldo cuando el historial no basta (carpeta nueva, remitente nuevo): si el asunto contiene como palabra el nombre de un botón
     * («Traspaso», «Laboral»…), se propone ese. Nombres de menos de 6 letras (Suma, Claude, Sage) se ignoran: salen en demasiados asuntos.
     * Si encajan dos botones distintos, no se propone ninguno. @param array<string,string> $nombres carpeta_id => nombre del botón
     */
    public function sugerirPorNombre(array $nombres, string $de, string $asunto): ?array
    {
        $a = ' '.preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii($asunto))).' ';
        $hallados = [];
        foreach ($nombres as $carpeta => $nombre) {
            $palabra = trim(preg_replace('/[^a-z]+/', ' ', mb_strtolower(Str::ascii($nombre))));
            if (mb_strlen($palabra) >= 6 && ! str_contains($palabra, ' ') && str_contains($a, ' '.$palabra.' ') && ! isset($this->vetos[md5(mb_strtolower($de).'|'.$carpeta)])) {
                $hallados[] = $carpeta;
            }
        }

        return count($hallados) === 1 ? ['carpeta' => $hallados[0], 'motivo' => 'por el nombre del botón en el asunto'] : null;
    }
}
