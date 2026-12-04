<?php

namespace App\Support;

use App\Models\Activo;
use Carbon\Carbon;

/**
 * Cuadro de amortización lineal mensual, con el criterio del «Amortizacion» de Durcal (4-dic-2026):
 * cuota = (importe − valor residual) / meses, redondeada a 2 decimales. Si la fecha de comienzo no es día 1, el primer mes va prorrateado
 * por días; después cuotas completas y un último mes con lo que falte (puede ser el redondeo). Los activos importados del Excel conservan
 * sus cuotas tal cual (campo `cuotas`). Una baja corta el cuadro: el mes de la baja se prorratea hasta ese día.
 */
class Amortizacion
{
    public static function mensual(float $importe, float $residual, int $meses): float
    {
        return $meses > 0 ? round(($importe - $residual) / $meses, 2) : 0.0;
    }

    /** @return array<string, float> [AAAA-MM => cuota] */
    public static function cuadro(Activo $a): array
    {
        $cuotas = $a->cuotas ?: self::calcular((float) $a->importe, (float) $a->valor_residual, (int) $a->meses, Carbon::parse($a->fecha_inicio));
        ksort($cuotas);
        if ($a->fecha_baja) {
            $baja = Carbon::parse($a->fecha_baja);
            $mes = $baja->format('Y-m');
            $cuotas = array_filter($cuotas, fn ($k) => $k <= $mes, ARRAY_FILTER_USE_KEY);
            if (isset($cuotas[$mes])) {
                $cuotas[$mes] = round($cuotas[$mes] * $baja->day / $baja->daysInMonth, 2);
            }
        }

        return $cuotas;
    }

    /** @return array<string, float> */
    public static function calcular(float $importe, float $residual, int $meses, Carbon $inicio): array
    {
        $total = (int) round(($importe - $residual) * 100);
        if ($meses < 1 || $total === 0) {
            return [];
        }
        $cuota = (int) round($total / $meses);
        $mes = $inicio->copy()->startOfMonth();
        $primera = $inicio->day === 1 ? $cuota : (int) round($cuota * ($inicio->daysInMonth - $inicio->day + 1) / $inicio->daysInMonth);
        $resto = $total;
        $out = [];
        for ($i = 0; $resto !== 0 && $i <= $meses; $i++) {
            $c = $i === 0 ? $primera : $cuota;
            if ($i === $meses || abs($c) > abs($resto) + $meses) {   // el exceso de redondeo queda como cuota negativa en el mes de más, como en el Excel
                $c = $resto;
            }
            if ($c !== 0) {
                $out[$mes->format('Y-m')] = (float) ($c / 100);
            }
            $resto -= $c;
            $mes->addMonthNoOverflow();
        }

        return $out;
    }

    /** Situación a un mes (AAAA-MM): cuota del mes, acumulado hasta él incluido, pendiente y último mes del cuadro. */
    public static function situacion(Activo $a, string $periodo): array
    {
        $c = self::cuadro($a);
        $acum = 0.0;
        foreach ($c as $k => $v) {
            if ($k <= $periodo) {
                $acum += $v;
            }
        }
        $acum = round($acum, 2);
        $pend = $a->fecha_baja && Carbon::parse($a->fecha_baja)->format('Y-m') <= $periodo ? 0.0 : round((float) $a->importe - $acum, 2);

        return ['cuota' => round($c[$periodo] ?? 0, 2), 'acumulado' => $acum, 'pendiente' => $pend + 0.0, 'fin' => $c ? array_key_last($c) : null, 'cuadro' => $c];
    }
}
