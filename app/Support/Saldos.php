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

    /**
     * Excel con la idea de las «Fichas de mayor» de SAGE: una hoja por grupo con cada cuenta en su bloque (cabecera, líneas sin puntear, subtotal) y el
     * total del grupo, más un resumen. Debe, Haber y Saldo (Debe − Haber) como en SAGE.
     *
     * @param array<int, string> $info líneas de cabecera (empresa, NIF, ejercicio…)
     */
    public static function excel(array $cuentas, array $info = []): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $texto = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
        $importe = '#,##0.00;[Red]-#,##0.00';
        $negrita = fn ($h, string $rango) => $h->getStyle($rango)->getFont()->setBold(true);
        $fondo = fn ($h, string $rango, string $rgb) => $h->getStyle($rango)->getFill()->setFillType('solid')->getStartColor()->setRGB($rgb);
        $cabecera = fn ($h, string $titulo, array $columnas, array $anchos) => self::cabecera($h, $titulo, $info, $columnas, $anchos);

        $r = $libro->getActiveSheet()->setTitle('Resumen');
        $cab = $cabecera($r, 'SALDOS PENDIENTES · RESUMEN', ['Cuenta', 'Nombre', 'Debe sin puntear', 'Haber sin puntear', 'Saldo sin puntear', 'Saldo contable', 'Descuadre punteo'],
            ['A' => 12, 'B' => 44, 'C' => 18, 'D' => 18, 'E' => 18, 'F' => 18, 'G' => 18]);
        $n = $cab;
        $detalle = [];
        foreach (self::GRUPOS as $g => $def) {
            $del = array_filter($cuentas, fn ($c) => $c['grupo'] === (string) $g);
            if (! $del) {
                continue;
            }
            $ini = ++$n;
            foreach ($del as $c) {
                $debe = array_sum(array_column($c['lineas'], $def['lado'] === 'haber' ? 'sin' : 'pendiente'));
                $haber = array_sum(array_column($c['lineas'], $def['lado'] === 'haber' ? 'pendiente' : 'sin'));
                $contable = $def['lado'] === 'haber' ? -$c['saldo'] : $c['saldo'];
                $r->fromArray([null, null, round($debe, 2), round($haber, 2), "=C{$n}-D{$n}", round($contable, 2) + 0.0,
                    $c['descuadre'] ? "=F{$n}-E{$n}" : null], null, "A{$n}", true);
                $r->setCellValueExplicit("A{$n}", $c['cuenta'], $texto);
                $r->setCellValueExplicit("B{$n}", $c['nombre'], $texto);
                $n++;
            }
            $r->setCellValue("B{$n}", 'Total '.$def['titulo']);
            foreach (['C', 'D', 'E', 'F', 'G'] as $col) {
                $r->setCellValue($col.$n, "=SUBTOTAL(9,{$col}{$ini}:{$col}".($n - 1).')');
            }
            $negrita($r, "A{$n}:G{$n}");
            $fondo($r, "A{$n}:G{$n}", 'E5E7EB');
            $n++;
            $detalle[$g] = $del;
        }
        $r->getStyle('C'.($cab + 1).":G{$n}")->getNumberFormat()->setFormatCode($importe);

        foreach ($detalle as $g => $del) {
            $def = self::GRUPOS[$g];
            $h = $libro->createSheet()->setTitle($def['titulo']);
            $cab = $cabecera($h, 'SALDOS PENDIENTES · '.mb_strtoupper($def['titulo']), ['Cuenta', 'Fecha', 'Asiento', 'Contrapartida', 'Nº factura', 'Comentario', 'Vencimiento', 'Debe', 'Haber', 'Saldo'],
                ['A' => 12, 'B' => 11, 'C' => 9, 'D' => 13, 'E' => 18, 'F' => 48, 'G' => 12, 'H' => 16, 'I' => 16, 'J' => 16]);
            $n = $cab + 1;
            $primera = $n + 1;
            foreach ($del as $c) {
                $n++;
                $h->setCellValueExplicit("A{$n}", $c['cuenta'], $texto);
                $h->setCellValueExplicit("C{$n}", $c['nombre'], $texto);
                $negrita($h, "A{$n}:J{$n}");
                $fondo($h, "A{$n}:J{$n}", 'F3F4F6');
                $ini = ++$n;
                $acum = 0.0;
                foreach ($c['lineas'] as $l) {
                    $debe = $def['lado'] === 'haber' ? $l['sin'] : $l['pendiente'];
                    $haber = $def['lado'] === 'haber' ? $l['pendiente'] : $l['sin'];
                    $acum = round($acum + $debe - $haber, 2) + 0.0;
                    $h->fromArray([null, null, null, null, null, null, null, $debe ?: null, $haber ?: null, $acum], null, "A{$n}", true);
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
                $h->setCellValue("B{$n}", 'Suma pendiente '.$c['cuenta']);
                $h->setCellValue("H{$n}", "=SUBTOTAL(9,H{$ini}:H".($n - 1).')');
                $h->setCellValue("I{$n}", "=SUBTOTAL(9,I{$ini}:I".($n - 1).')');
                $h->setCellValue("J{$n}", "=H{$n}-I{$n}");
                if ($c['descuadre']) {
                    $contable = $def['lado'] === 'haber' ? -$c['saldo'] : $c['saldo'];
                    $h->setCellValue("E{$n}", 'OJO: punteo descuadrado, saldo contable '.number_format($contable, 2, ',', '.'));
                    $h->getStyle("E{$n}")->getFont()->getColor()->setRGB('B45309');
                }
                $negrita($h, "A{$n}:J{$n}");
                $h->getStyle("H{$n}:J{$n}")->getBorders()->getTop()->setBorderStyle('thin');
                $n++;   // línea en blanco entre cuentas
            }
            $n++;
            $h->setCellValue("B{$n}", 'TOTAL '.mb_strtoupper($def['titulo']));
            $h->setCellValue("H{$n}", "=SUBTOTAL(9,H{$primera}:H".($n - 2).')');
            $h->setCellValue("I{$n}", "=SUBTOTAL(9,I{$primera}:I".($n - 2).')');
            $h->setCellValue("J{$n}", "=H{$n}-I{$n}");
            $negrita($h, "A{$n}:J{$n}");
            $fondo($h, "A{$n}:J{$n}", 'D1D5DB');
            $h->getStyle('H'.($cab + 1).":J{$n}")->getNumberFormat()->setFormatCode($importe);
        }
        $libro->getProperties()->setTitle('Saldos pendientes');
        $libro->setActiveSheetIndex(0);

        return $libro;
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

    /**
     * Excel de uno de los listados de pendientes (las cuentas ya pasadas por soloLista): resumen y una hoja por grupo, cada proveedor en su bloque
     * con subtotal y total del grupo. Importes en positivo (los abonos salen en negativo).
     */
    public static function excelLista(array $cuentas, string $lista, array $info = []): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $k = $lista === 'pago' ? 'pendiente' : 'sin';
        $titulo = mb_strtoupper(self::LISTAS[$lista]);
        $texto = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
        $importe = '#,##0.00;[Red]-#,##0.00';
        $resalta = function ($h, string $rango, ?string $rgb = null) {
            $h->getStyle($rango)->getFont()->setBold(true);
            if ($rgb) {
                $h->getStyle($rango)->getFill()->setFillType('solid')->getStartColor()->setRGB($rgb);
            }
        };
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $r = $libro->getActiveSheet()->setTitle('Resumen');
        $cabR = self::cabecera($r, $titulo.' · RESUMEN', $info, ['Cuenta', 'Nombre', 'Líneas', 'Importe'], ['A' => 12, 'B' => 48, 'C' => 9, 'D' => 18]);
        $m = $cabR;
        foreach (self::GRUPOS as $g => $def) {
            $del = array_filter($cuentas, fn ($c) => $c['grupo'] === (string) $g);
            if (! $del) {
                continue;
            }
            $ini = ++$m;
            foreach ($del as $c) {
                $r->fromArray([null, null, count($c['lineas']), $c['importe']], null, "A{$m}", true);
                $r->setCellValueExplicit("A{$m}", $c['cuenta'], $texto);
                $r->setCellValueExplicit("B{$m}", $c['nombre'], $texto);
                $m++;
            }
            $r->setCellValue("B{$m}", 'Total '.$def['titulo']);
            $r->setCellValue("C{$m}", "=SUBTOTAL(9,C{$ini}:C".($m - 1).')');
            $r->setCellValue("D{$m}", "=SUBTOTAL(9,D{$ini}:D".($m - 1).')');
            $resalta($r, "A{$m}:D{$m}", 'E5E7EB');
            $m++;

            $h = $libro->createSheet()->setTitle($def['titulo']);
            $cab = self::cabecera($h, $titulo.' · '.mb_strtoupper($def['titulo']), $info, ['Cuenta', 'Fecha', 'Asiento', 'Contrapartida', 'Nº factura', 'Comentario', 'Vencimiento', 'Importe'],
                ['A' => 12, 'B' => 11, 'C' => 9, 'D' => 13, 'E' => 18, 'F' => 52, 'G' => 12, 'H' => 18]);
            $n = $cab + 1;
            $primera = $n + 1;
            foreach ($del as $c) {
                $n++;
                $h->setCellValueExplicit("A{$n}", $c['cuenta'], $texto);
                $h->setCellValueExplicit("C{$n}", $c['nombre'], $texto);
                $resalta($h, "A{$n}:H{$n}", 'F3F4F6');
                $ini = ++$n;
                foreach ($c['lineas'] as $l) {
                    $h->setCellValue("H{$n}", $l[$k]);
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
                $h->setCellValue("F{$n}", 'Suma '.$c['cuenta']);
                $h->setCellValue("H{$n}", "=SUBTOTAL(9,H{$ini}:H".($n - 1).')');
                $resalta($h, "A{$n}:H{$n}");
                $h->getStyle("H{$n}")->getBorders()->getTop()->setBorderStyle('thin');
                $n++;
            }
            $n++;
            $h->setCellValue("F{$n}", 'TOTAL '.mb_strtoupper($def['titulo']));
            $h->setCellValue("H{$n}", "=SUBTOTAL(9,H{$primera}:H".($n - 2).')');
            $resalta($h, "A{$n}:H{$n}", 'D1D5DB');
            $h->getStyle('H'.($cab + 1).":H{$n}")->getNumberFormat()->setFormatCode($importe);
        }
        $r->getStyle('D'.($cabR + 1).":D{$m}")->getNumberFormat()->setFormatCode($importe);
        $libro->getProperties()->setTitle(self::LISTAS[$lista]);
        $libro->setActiveSheetIndex(0);

        return $libro;
    }
}
