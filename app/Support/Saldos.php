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
                $cuentas[$c]['lineas'][] = ['fecha' => $f['fecha'], 'asiento' => $f['asiento'], 'factura' => $f['factura'], 'comentario' => $f['comentario'],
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

    /** Excel: una hoja resumen y una de detalle por grupo, con las líneas sin puntear y el total de cada cuenta. */
    public static function excel(array $cuentas, string $titulo): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $texto = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
        $cabecera = function ($h, array $t) {
            $h->fromArray($t, null, 'A1');
            $h->getStyle('1:1')->getFont()->setBold(true);
            $h->freezePane('A2');
        };
        $acabar = function ($h, int $ultima, array $anchos, string $importes) {
            foreach ($anchos as $col => $w) {
                $h->getColumnDimension($col)->setWidth($w);
            }
            if ($ultima > 1) {
                $h->getStyle(str_replace(':', '2:', $importes).$ultima)->getNumberFormat()->setFormatCode('#,##0.00;-#,##0.00');
                $h->setAutoFilter('A1:'.array_key_last($anchos).$ultima);
            }
        };
        $r = $libro->getActiveSheet()->setTitle('Resumen');
        $cabecera($r, ['Cuenta', 'Nombre', 'Grupo', 'Saldo contable', 'Pendiente de pagar / cobrar', 'Pagado / cobrado sin factura', 'Líneas sin puntear', 'Descuadre del punteo']);
        $n = 1;
        foreach ($cuentas as $c) {
            $n++;
            $r->fromArray([null, null, self::GRUPOS[$c['grupo']]['titulo'], $c['saldo'], $c['pendiente'], $c['sin'], count($c['lineas']), $c['descuadre'] ?: null], null, "A{$n}", true);
            $r->setCellValueExplicit("A{$n}", $c['cuenta'], $texto);
            $r->setCellValueExplicit("B{$n}", $c['nombre'], $texto);
        }
        $acabar($r, $n, ['A' => 12, 'B' => 42, 'C' => 20, 'D' => 16, 'E' => 26, 'F' => 28, 'G' => 18, 'H' => 22], 'D:F');
        $r->getStyle("H2:H{$n}")->getNumberFormat()->setFormatCode('#,##0.00;-#,##0.00');
        foreach (self::GRUPOS as $g => $def) {
            $del = array_filter($cuentas, fn ($c) => $c['grupo'] === (string) $g);
            if (! $del) {
                continue;
            }
            $h = $libro->createSheet()->setTitle($def['titulo']);
            $cabecera($h, ['Cuenta', 'Nombre', 'Fecha', 'Asiento', 'Nº factura', 'Concepto', 'Vencimiento', $def['pendiente'], $def['sin'], 'Saldo acumulado']);
            $n = 1;
            foreach ($del as $c) {
                $acum = 0.0;
                foreach ($c['lineas'] as $l) {
                    $n++;
                    $acum += $l['pendiente'] - $l['sin'];
                    $h->fromArray([null, null, null, null, null, null, null, $l['pendiente'] ?: null, $l['sin'] ?: null, round($acum, 2)], null, "A{$n}", true);
                    foreach (['A' => $c['cuenta'], 'B' => $c['nombre'], 'D' => $l['asiento'], 'E' => $l['factura'], 'F' => $l['comentario']] as $col => $v) {
                        $h->setCellValueExplicit($col.$n, (string) $v, $texto);
                    }
                    foreach (['C' => $l['fecha'], 'G' => $l['vcto']] as $col => $v) {
                        if ($v) {
                            $h->setCellValue($col.$n, \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new \DateTime($v)));
                            $h->getStyle($col.$n)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                        }
                    }
                }
                $n++;
                $h->setCellValueExplicit("A{$n}", $c['cuenta'], $texto);
                $h->setCellValueExplicit("B{$n}", 'TOTAL '.$c['nombre'].($c['descuadre'] ? ' · OJO: saldo contable '.number_format($c['saldo'], 2, ',', '.').' (punteo descuadrado)' : ''), $texto);
                $h->fromArray([$c['pendiente'], $c['sin'], $c['abierto']], null, "H{$n}", true);
                $h->getStyle("A{$n}:J{$n}")->getFont()->setBold(true);
                $h->getStyle("A{$n}:J{$n}")->getFill()->setFillType('solid')->getStartColor()->setRGB('F3F4F6');
            }
            $acabar($h, $n, ['A' => 12, 'B' => 38, 'C' => 11, 'D' => 9, 'E' => 18, 'F' => 46, 'G' => 12, 'H' => 20, 'I' => 20, 'J' => 16], 'H:J');
        }
        $libro->getProperties()->setTitle($titulo);
        $libro->setActiveSheetIndex(0);

        return $libro;
    }
}
