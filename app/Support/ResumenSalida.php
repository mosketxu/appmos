<?php

namespace App\Support;

/**
 * Salida de las facturas de Suma/Balerga resumida (4-dic-2026, Alex): si todo fue bien, solo «OK»; si no, solo lo que falla.
 * Lo que no es el final de un proceso de facturas (avisos de «pedido a los PCs», confirmaciones…) se deja tal cual.
 */
class ResumenSalida
{
    private const PROBLEMA = '/ERROR|Traceback|Exception|código de salida|EXCEPCI|⚠|⛔|❌|\bAVISO\b|fallaron|NO copiada|NO localizo|no localizo|SIN carpeta|SIN COINCIDENCIA|\(parecido, revisar\)|\(prefijo, revisar\)|NO se (han?|copian)|^\s+- "/u';

    /** Líneas que suenan a aviso pero son lo normal: clientes a los que no se les envía, y la entrada sin archivar de una separación o prueba. */
    private const NORMAL = '/PDF\(s\) sin destinatario|PDF\(s\) de entrada NO archivados/u';

    public static function de(string $salida): string
    {
        if (! preg_match('/Generadas \d+ facturas|\d+ correo\(s\) enviado/u', $salida)) {
            return $salida;
        }
        $problemas = array_values(array_filter(preg_split('/\R/u', $salida), fn ($l) => preg_match(self::PROBLEMA, $l) && ! preg_match(self::NORMAL, $l)));
        if ($problemas) {
            return "⚠️ Hay algo que revisar:\n".implode("\n", array_map('rtrim', $problemas));
        }
        if (preg_match('/PRUEBA: (\d+) correo/u', $salida, $m)) {
            return "✅ OK · prueba: {$m[1]} correo(s) mandados solo a ti";
        }
        if (preg_match('/(\d+) correo\(s\) enviado/u', $salida, $m)) {
            return "✅ OK · {$m[1]} correo(s) enviado(s)";
        }
        preg_match('/Generadas (\d+) facturas/u', $salida, $m);

        return "✅ OK · {$m[1]} facturas separadas";
    }
}
