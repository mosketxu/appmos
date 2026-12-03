<?php

namespace App\Support;

/**
 * Saldos pendientes de proveedores (400), acreedores (410) y clientes (430) a partir del mayor de SAGE (3-dic-2026). Solo se enseñan las líneas
 * SIN puntear: lo que queda por pagar / cobrar y los pagos o cobros que esperan factura. El saldo contable se calcula con todas las líneas;
 * si no coincide con lo que suman las no punteadas, el punteo de esa cuenta está descuadrado y se avisa.
 */
class Saldos
{
    public const GRUPOS = [
        '400' => ['titulo' => 'Proveedores (400)', 'pendiente' => 'Pendiente de pagar', 'sin' => 'Pagado sin factura', 'lado' => 'haber'],
        '410' => ['titulo' => 'Acreedores (410)', 'pendiente' => 'Pendiente de pagar', 'sin' => 'Pagado sin factura', 'lado' => 'haber'],
        '430' => ['titulo' => 'Clientes (430)', 'pendiente' => 'Pendiente de cobrar', 'sin' => 'Cobrado sin factura', 'lado' => 'debe'],
    ];

    /** Los tres listados. En los dos de pendientes solo entran proveedores y acreedores (400 y 410). */
    public const LISTAS = [
        'todo' => 'Todos los saldos',
        'pago' => 'Facturas pendientes de pago',
        'factura' => 'Facturas pendientes de recibir',
    ];

    /** Deja solo las líneas del listado: 'pago' = facturas sin puntear; 'factura' = pagos sin puntear (falta la factura). */
    public static function soloLista(array $cuentas, string $lista): array
    {
        if ($lista === 'todo') {
            return $cuentas;
        }
        $k = $lista === 'pago' ? 'pendiente' : 'sin';
        $out = [];
        foreach ($cuentas as $c) {
            $lineas = array_values(array_filter($c['lineas'], fn ($l) => abs($l[$k]) >= 0.005));
            if ($c['grupo'] === '430' || ! $lineas) {
                continue;
            }
            $c['lineas'] = $lineas;
            $c['importe'] = round(array_sum(array_column($lineas, $k)), 2) + 0.0;
            $c['pendiente'] = $k === 'pendiente' ? $c['importe'] : 0.0;
            $c['sin'] = $k === 'sin' ? $c['importe'] : 0.0;
            $out[] = $c;
        }

        return $out;
    }

    /** @return array{cuentas: array<int, array>, hasta: ?string, ejercicio: int} */
    public static function calcular(string $rutaMayor): array
    {
        $m = MayorLector::porPrefijo($rutaMayor, array_map('strval', array_keys(self::GRUPOS)));
        abort_unless($m['con_punteo'], 422, 'El mayor no trae la columna «Punteo 1»: expórtalo de SAGE en columnas, con el punteo.');
        // Con varios ejercicios en el mismo mayor vale el último: su asiento de apertura ya arrastra lo anterior
        $ejercicio = (int) max([0, ...array_column($m['filas'], 'ejercicio')]);
        $cuentas = [];
        foreach ($m['filas'] as $f) {
            if (($ejercicio && $f['ejercicio'] && $f['ejercicio'] !== $ejercicio) || preg_match('/^(asiento de )?cierre( del? ejercicio)?( \d{4})?$/iu', $f['comentario'])) {
                continue;
            }
            $c = $f['cuenta'];
            $cuentas[$c] ??= ['cuenta' => $c, 'nombre' => $f['nombre'], 'grupo' => substr($c, 0, 3), 'saldo' => 0.0, 'abierto' => 0.0, 'pendiente' => 0.0, 'sin' => 0.0, 'lineas' => []];
            $lado = self::GRUPOS[$cuentas[$c]['grupo']]['lado'];
            $otro = $lado === 'haber' ? 'debe' : 'haber';
            $neto = $f[$lado] - $f[$otro];   // positivo = por pagar (400/410) o por cobrar (430)
            $cuentas[$c]['saldo'] += $neto;
            if (! $f['punteada']) {
                $cuentas[$c]['abierto'] += $neto;
                $cuentas[$c]['pendiente'] += $f[$lado];
                $cuentas[$c]['sin'] += $f[$otro];
                $cuentas[$c]['lineas'][] = ['fecha' => $f['fecha'], 'asiento' => $f['asiento'], 'contra' => $f['contra'], 'factura' => $f['factura'], 'comentario' => $f['comentario'],
                    'vcto' => $f['vcto'], 'pendiente' => $f[$lado], 'sin' => $f[$otro]];
            }
        }
        $out = [];
        foreach ($cuentas as $c) {
            foreach (['saldo', 'abierto', 'pendiente', 'sin'] as $k) {
                $c[$k] = round($c[$k], 2) + 0.0;
            }
            $c['descuadre'] = round($c['saldo'] - $c['abierto'], 2) + 0.0;
            if (! $c['lineas'] && abs($c['saldo']) < 0.005) {
                continue;   // todo punteado y a cero: nada pendiente
            }
            usort($c['lineas'], fn ($a, $b) => [$a['fecha'], (int) $a['asiento']] <=> [$b['fecha'], (int) $b['asiento']]);
            $out[] = $c;
        }
        usort($out, fn ($a, $b) => strcmp($a['cuenta'], $b['cuenta']));

        return ['cuentas' => $out, 'hasta' => $m['max_fecha'], 'ejercicio' => $ejercicio];
    }

    /** ¿Se enseña? Las de saldo 0 (líneas sin puntear que se compensan) solo si se piden. */
    public static function conSaldo(array $c): bool
    {
        return abs($c['saldo']) >= 0.005 || abs($c['descuadre']) >= 0.005;
    }

    /** Nombre de la pestaña del Excel de cada listado (31 caracteres como máximo). */
    private const HOJAS = ['todo' => 'Todos los saldos', 'pago' => 'Pendientes de pago', 'factura' => 'Pendientes de recibir'];

    /**
     * Excel con una pestaña por listado, con la idea de las «Fichas de mayor» de SAGE: por grupo, cada cuenta en su bloque (cabecera, líneas sin
     * puntear, subtotal), total del grupo y total general. En «Todos los saldos» van Debe, Haber y Saldo (Debe − Haber) como en SAGE; en los otros
     * dos, el importe pendiente en positivo (los abonos salen en negativo).
     *
     * @param array<string, array> $listas clave de LISTAS => cuentas (las de 'pago' y 'factura' ya pasadas por soloLista)
     * @param array<int, string> $info líneas de cabecera (empresa, NIF, ejercicio…)
     */
    public static function excel(array $listas, array $info = []): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $libro->removeSheetByIndex(0);
        foreach (self::HOJAS as $lista => $nombre) {
            self::hoja($libro->createSheet()->setTitle($nombre), $lista, $listas[$lista] ?? [], $info);
        }
        $libro->getProperties()->setTitle('Saldos pendientes');
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    private static function hoja($h, string $lista, array $cuentas, array $info): void
    {
        $todo = $lista === 'todo';
        $texto = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
        $anchos = ['A' => 12, 'B' => 11, 'C' => 9, 'D' => 13, 'E' => 18, 'F' => 52, 'G' => 12, 'H' => 16] + ($todo ? ['I' => 16, 'J' => 16] : []);
        $u = array_key_last($anchos);
        $cab = self::cabecera($h, ($todo ? 'SALDOS PENDIENTES' : mb_strtoupper(self::LISTAS[$lista])), $info,
            array_merge(['Cuenta', 'Fecha', 'Asiento', 'Contrapartida', 'Nº factura', 'Comentario', 'Vencimiento'], $todo ? ['Debe', 'Haber', 'Saldo'] : ['Importe']), $anchos);
        $resalta = function (int $n, ?string $rgb = null) use ($h, $u) {
            $h->getStyle("A{$n}:{$u}{$n}")->getFont()->setBold(true);
            if ($rgb) {
                $h->getStyle("A{$n}:{$u}{$n}")->getFill()->setFillType('solid')->getStartColor()->setRGB($rgb);
            }
        };
        // SUBTOTAL no vuelve a sumar los subtotales que haya dentro del rango: sirve igual para la cuenta, el grupo y el total general
        $sumas = function (int $n, int $desde, int $hasta, string $rotulo) use ($h, $todo) {
            $h->setCellValue("F{$n}", $rotulo);
            foreach ($todo ? ['H', 'I'] : ['H'] as $col) {
                $h->setCellValue($col.$n, "=SUBTOTAL(9,{$col}{$desde}:{$col}{$hasta})");
            }
            if ($todo) {
                $h->setCellValue("J{$n}", "=H{$n}-I{$n}");
            }
        };
        $n = $cab;
        $primera = $cab + 1;
        foreach (self::GRUPOS as $g => $def) {
            $del = array_filter($cuentas, fn ($c) => $c['grupo'] === (string) $g);
            if (! $del) {
                continue;
            }
            $h->setCellValue('A'.++$n, mb_strtoupper($def['titulo']));
            $resalta($n, 'BFDBFE');
            $grupoDesde = $n + 1;
            foreach ($del as $c) {
                $n++;
                $h->setCellValueExplicit("A{$n}", $c['cuenta'], $texto);
                $h->setCellValueExplicit("C{$n}", $c['nombre'], $texto);
                $resalta($n, 'F3F4F6');
                $ini = ++$n;
                $acum = 0.0;
                foreach ($c['lineas'] as $l) {
                    if ($todo) {
                        $debe = $def['lado'] === 'haber' ? $l['sin'] : $l['pendiente'];
                        $haber = $def['lado'] === 'haber' ? $l['pendiente'] : $l['sin'];
                        $acum = round($acum + $debe - $haber, 2) + 0.0;
                        $h->fromArray([$debe ?: null, $haber ?: null, $acum], null, "H{$n}", true);
                    } else {
                        $h->setCellValue("H{$n}", $l[$lista === 'pago' ? 'pendiente' : 'sin']);
                    }
                    foreach (['C' => $l['asiento'], 'D' => $l['contra'] ?? '', 'E' => $l['factura'], 'F' => $l['comentario']] as $col => $v) {
                        $h->setCellValueExplicit($col.$n, (string) $v, $texto);
                    }
                    foreach (['B' => $l['fecha'], 'G' => $l['vcto']] as $col => $v) {
                        if ($v) {
                            $h->setCellValue($col.$n, \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new \DateTime($v)));
                            $h->getStyle($col.$n)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                        }
                    }
                    $n++;
                }
                if (! $c['lineas']) {
                    $h->setCellValue("F{$n}", 'Sin líneas sin puntear');
                    $n++;
                }
                $sumas($n, $ini, $n - 1, 'Suma '.$c['cuenta']);
                if ($todo && $c['descuadre']) {
                    $contable = $def['lado'] === 'haber' ? -$c['saldo'] : $c['saldo'];
                    $h->setCellValue("E{$n}", 'OJO: punteo descuadrado, saldo contable '.number_format($contable, 2, ',', '.'));
                    $h->getStyle("E{$n}")->getFont()->getColor()->setRGB('B45309');
                }
                $resalta($n);
                $h->getStyle("H{$n}:{$u}{$n}")->getBorders()->getTop()->setBorderStyle('thin');
                $n++;   // línea en blanco entre cuentas
            }
            $n++;
            $sumas($n, $grupoDesde, $n - 1, 'TOTAL '.mb_strtoupper($def['titulo']));
            $resalta($n, 'E5E7EB');
            $n++;
        }
        if ($n === $cab) {
            $h->setCellValue('A'.($n + 1), 'No hay nada en este listado.');

            return;
        }
        $n++;
        $sumas($n, $primera, $n - 1, 'TOTAL GENERAL');
        $resalta($n, 'D1D5DB');
        $h->getStyle('H'.($cab + 1).":{$u}{$n}")->getNumberFormat()->setFormatCode('#,##0.00;[Red]-#,##0.00');
    }

    /** Título, datos de la empresa y fila de columnas (se repite al imprimir); devuelve la fila de las columnas. */
    private static function cabecera($h, string $titulo, array $info, array $columnas, array $anchos): int
    {
        $h->setCellValue('A1', $titulo);
        $h->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $n = 1;
        foreach ($info as $t) {
            $h->setCellValueExplicit('A'.++$n, $t, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $n += 2;
        $h->fromArray($columnas, null, "A{$n}");
        $ultima = array_key_last($anchos);
        $h->getStyle("A{$n}:{$ultima}{$n}")->getFont()->setBold(true);
        $h->getStyle("A{$n}:{$ultima}{$n}")->getFill()->setFillType('solid')->getStartColor()->setRGB('D1D5DB');
        foreach ($anchos as $col => $w) {
            $h->getColumnDimension($col)->setWidth($w);
        }
        $h->freezePane('A'.($n + 1));
        $h->getPageSetup()->setOrientation('landscape')->setPaperSize(9)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd($n, $n);
        $h->getPageMargins()->setLeft(0.3)->setRight(0.3);

        return $n;
    }
}
