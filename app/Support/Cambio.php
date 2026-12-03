<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Tipo de cambio a una fecha (Contabilidad → Cambio, 3-dic-2026).
 * Fuente buena: tipos de referencia del Banco Central Europeo (data-api.ecb.europa.eu), los mismos que publica el Banco de España.
 * El BCE solo cotiza unas 30 monedas: para las demás se usa Frankfurter v2 (media de varios bancos centrales) y se avisa.
 * Si ese día no hubo publicación (fin de semana, festivo, hoy antes de las 16 h) vale la última anterior, y se dice cuál.
 * Fuera solo viajan la fecha y los códigos de moneda, nunca el importe.
 */
class Cambio
{
    public const BCE = 'https://data-api.ecb.europa.eu/service/data/EXR/';

    public const OTRAS = 'https://api.frankfurter.dev/v2/rates';

    public const DESDE = '1999-01-04';

    /** Monedas que cotiza (o ha cotizado) el BCE contra el euro. */
    public const MONEDAS_BCE = [
        'USD' => 'Dólar estadounidense', 'EUR' => 'Euro', 'GBP' => 'Libra esterlina', 'CHF' => 'Franco suizo', 'JPY' => 'Yen japonés',
        'CNY' => 'Yuan chino', 'HKD' => 'Dólar de Hong Kong', 'CAD' => 'Dólar canadiense', 'AUD' => 'Dólar australiano', 'NZD' => 'Dólar neozelandés',
        'SEK' => 'Corona sueca', 'NOK' => 'Corona noruega', 'DKK' => 'Corona danesa', 'ISK' => 'Corona islandesa', 'PLN' => 'Esloti polaco',
        'CZK' => 'Corona checa', 'HUF' => 'Forinto húngaro', 'RON' => 'Leu rumano', 'BGN' => 'Lev búlgaro', 'TRY' => 'Lira turca',
        'BRL' => 'Real brasileño', 'MXN' => 'Peso mexicano', 'INR' => 'Rupia india', 'IDR' => 'Rupia indonesia', 'ILS' => 'Séquel israelí',
        'KRW' => 'Won surcoreano', 'MYR' => 'Ringgit malasio', 'PHP' => 'Peso filipino', 'SGD' => 'Dólar de Singapur', 'THB' => 'Baht tailandés',
        'ZAR' => 'Rand sudafricano',
    ];

    /** Monedas que el BCE no cotiza. */
    public const MONEDAS_OTRAS = [
        'AED' => 'Dírham de Emiratos', 'ARS' => 'Peso argentino', 'BDT' => 'Taka bangladesí', 'BHD' => 'Dinar bareiní', 'BOB' => 'Boliviano',
        'CLP' => 'Peso chileno', 'COP' => 'Peso colombiano', 'CRC' => 'Colón costarricense', 'DOP' => 'Peso dominicano', 'DZD' => 'Dinar argelino',
        'EGP' => 'Libra egipcia', 'GEL' => 'Lari georgiano', 'GHS' => 'Cedi ghanés', 'GTQ' => 'Quetzal guatemalteco', 'HNL' => 'Lempira hondureño',
        'JOD' => 'Dinar jordano', 'KES' => 'Chelín keniano', 'KWD' => 'Dinar kuwaití', 'KZT' => 'Tenge kazajo', 'LBP' => 'Libra libanesa',
        'LKR' => 'Rupia de Sri Lanka', 'MAD' => 'Dírham marroquí', 'NGN' => 'Naira nigeriana', 'OMR' => 'Rial omaní', 'PAB' => 'Balboa panameño',
        'PEN' => 'Sol peruano', 'PKR' => 'Rupia pakistaní', 'PYG' => 'Guaraní paraguayo', 'QAR' => 'Rial catarí', 'RSD' => 'Dinar serbio',
        'RUB' => 'Rublo ruso', 'SAR' => 'Rial saudí', 'TND' => 'Dinar tunecino', 'TWD' => 'Dólar taiwanés', 'UAH' => 'Grivna ucraniana',
        'UYU' => 'Peso uruguayo', 'VND' => 'Dong vietnamita', 'XAF' => 'Franco CFA central', 'XOF' => 'Franco CFA occidental',
    ];

    /** @return array<string, string> código => «CÓDIGO · nombre», primero USD y EUR */
    public static function monedas(): array
    {
        $todas = self::MONEDAS_BCE + self::MONEDAS_OTRAS;
        $primeras = array_flip(['USD', 'EUR', 'GBP', 'CHF']);
        $resto = array_diff_key($todas, $primeras);
        ksort($resto);

        return collect(array_merge(array_intersect_key($todas, $primeras), $resto))->map(fn ($n, $c) => "$c · $n")->all();
    }

    /** Importe escrito a la española («1.234,56») o a la inglesa («1,234.56»). null si no es un número. */
    public static function importe(string $texto): ?float
    {
        $t = preg_replace('/[\s€$£]/u', '', $texto);
        $coma = strrpos($t, ',');
        $punto = strrpos($t, '.');
        if ($coma !== false && $punto !== false) {
            $t = $coma > $punto ? str_replace(['.', ','], ['', '.'], $t) : str_replace(',', '', $t);
        } elseif ($coma !== false) {
            $t = substr_count($t, ',') > 1 ? str_replace(',', '', $t) : str_replace(',', '.', $t);
        } elseif (preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+$/', $t)) {
            $t = str_replace('.', '', $t);
        }

        return is_numeric($t) ? (float) $t : null;
    }

    /**
     * Cuántas unidades de $destino vale 1 de $origen en $fecha.
     *
     * @return array{tipo: float, fecha: string, fuente: string, oficial: bool}
     *
     * @throws \RuntimeException con un mensaje para el usuario
     */
    public static function tipo(string $origen, string $destino, string $fecha): array
    {
        $monedas = self::MONEDAS_BCE + self::MONEDAS_OTRAS;
        if (! isset($monedas[$origen], $monedas[$destino])) {
            throw new \RuntimeException('Moneda desconocida.');
        }
        if ($fecha < self::DESDE) {
            throw new \RuntimeException('No hay tipos anteriores al 04/01/1999.');
        }
        if ($origen === $destino) {
            return ['tipo' => 1.0, 'fecha' => $fecha, 'fuente' => 'misma moneda', 'oficial' => true];
        }
        $clave = "cambio:$origen:$destino:$fecha";
        if ($r = Cache::get($clave)) {
            return $r;
        }
        $r = (isset(self::MONEDAS_BCE[$origen], self::MONEDAS_BCE[$destino]) ? self::bce($origen, $destino, $fecha) : null)
            ?? self::otras($origen, $destino, $fecha);
        // Un día ya cerrado no cambia; los de los últimos días aún pueden completarse
        Cache::put($clave, $r, $fecha < Carbon::today()->subDays(3)->toDateString() ? now()->addDays(30) : now()->addMinutes(15));

        return $r;
    }

    /** BCE: unidades de cada moneda por 1 euro, del último día (hasta $fecha) en que estén las dos. null si no las cotiza en esas fechas. */
    protected static function bce(string $origen, string $destino, string $fecha): ?array
    {
        $codigos = array_values(array_diff([$origen, $destino], ['EUR']));
        $res = self::pedir(self::BCE.'D.'.implode('+', $codigos).'.EUR.SP00.A', [
            'startPeriod' => Carbon::parse($fecha)->subDays(10)->toDateString(), 'endPeriod' => $fecha, 'format' => 'csvdata', 'detail' => 'dataonly',
        ]);
        $dias = [];
        $lineas = preg_split('/\r?\n/', trim($res));
        $cab = array_flip(str_getcsv(array_shift($lineas), ',', '"', ''));
        foreach ($lineas as $l) {
            $c = str_getcsv($l, ',', '"', '');
            $valor = (float) ($c[$cab['OBS_VALUE'] ?? -1] ?? 0);
            if ($valor > 0) {
                $dias[$c[$cab['TIME_PERIOD']]][$c[$cab['CURRENCY']]] = $valor;
            }
        }
        krsort($dias);
        foreach ($dias as $dia => $v) {
            $v['EUR'] = 1.0;
            if (isset($v[$origen], $v[$destino])) {
                return ['tipo' => $v[$destino] / $v[$origen], 'fecha' => $dia, 'fuente' => 'Banco Central Europeo', 'oficial' => true];
            }
        }

        return null;
    }

    protected static function otras(string $origen, string $destino, string $fecha): array
    {
        $filas = json_decode(self::pedir(self::OTRAS, ['date' => $fecha, 'base' => $origen, 'quotes' => $destino]), true);
        $f = $filas[0] ?? null;
        if (! is_array($f) || empty($f['rate']) || ($f['date'] ?? '') > $fecha
            || $f['date'] < Carbon::parse($fecha)->subDays(10)->toDateString()) {
            throw new \RuntimeException('No hay tipo de cambio publicado para esas monedas en esa fecha.');
        }

        return ['tipo' => (float) $f['rate'], 'fecha' => $f['date'], 'fuente' => 'Frankfurter (media de bancos centrales)', 'oficial' => false];
    }

    protected static function pedir(string $url, array $parametros): string
    {
        try {
            $r = Http::timeout(15)->get($url, $parametros);
        } catch (\Throwable $e) {
            throw new \RuntimeException('No se ha podido consultar el tipo de cambio (sin respuesta). Prueba en un momento.');
        }
        // El BCE responde 404 cuando no hay datos en el periodo
        if ($r->status() === 404) {
            return str_contains($url, 'ecb.europa.eu') ? 'KEY' : '[]';
        }
        if (! $r->successful()) {
            throw new \RuntimeException('No se ha podido consultar el tipo de cambio (error '.$r->status().'). Prueba en un momento.');
        }

        return $r->body();
    }
}
