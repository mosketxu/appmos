<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Lectura de los ficheros de Activos (4-dic-2026): el «Amortizacion» de Durcal (histórico), personal.xlsx (quién se activa y en qué %)
 * y el fichero mensual de nóminas (.XLS del programa de nóminas). El Amortizacion se lee en streaming (la hoja declara un millón de filas).
 */
class ActivosFicheros extends MayorLector
{
    protected const MESES = ['ene' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'ago' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12];

    /**
     * Hoja «Amortizacion» (columnas Empleado, Contra, sID, fecha_act, nombre, cta, cuenta, bruto, ssocial, brutoP, sSocP, Activar, anualP, …, ene-21…).
     *
     * @return array<int, array> una ficha de activo por fila
     */
    public static function amortizacion(string $ruta): array
    {
        $zip = new \ZipArchive;
        abort_unless($zip->open($ruta) === true, 422, 'No puedo abrir el Excel');
        $hoja = self::rutaHoja($zip, 'Amortizacion');
        abort_unless($hoja, 422, 'El Excel no tiene la hoja «Amortizacion»');
        $comp = self::textosCompartidos($zip);
        $zip->close();

        $r = new \XMLReader;
        $r->open('zip://'.$ruta.'#'.$hoja);
        $col = null;
        $meses = [];
        $out = [];
        while ($r->read()) {
            if ($r->nodeType !== \XMLReader::ELEMENT || $r->localName !== 'row') {
                continue;
            }
            $f = self::fila($r, $comp);
            if ($col === null) {
                $col = array_flip(array_map('trim', $f));
                foreach (['Contra', 'sID', 'fecha_act', 'nombre', 'cta', 'cuenta', 'Activar', 'anualP'] as $c) {
                    abort_unless(isset($col[$c]), 422, 'Falta la columna «'.$c.'» en la hoja Amortizacion');
                }
                foreach ($f as $i => $t) {
                    if (preg_match('/^([a-z]{3})-(\d\d)$/', mb_strtolower(trim($t)), $m) && isset(self::MESES[$m[1]])) {
                        $meses[$i] = sprintf('20%s-%02d', $m[2], self::MESES[$m[1]]);
                    }
                }
                abort_unless($meses, 422, 'No encuentro las columnas de mes (ene-21…)');
                continue;
            }
            $v = fn (string $c) => trim((string) ($f[$col[$c] ?? -1] ?? ''));
            $fecha = self::fecha($v('fecha_act'));
            $activar = round((float) $v('Activar'), 2);
            if (! $fecha || $v('cta') === '' || $v('nombre') === '' || abs($activar) < 0.005) {
                continue;
            }
            $cuotas = [];
            // «Prev 2021»: lo amortizado antes de la primera columna de mes; se apunta en diciembre del año anterior
            $prev = isset($col['Prev 2021']) ? round((float) $v('Prev 2021'), 2) : 0.0;
            if (abs($prev) >= 0.005) {
                $cuotas['2020-12'] = $prev;
            }
            foreach ($meses as $i => $k) {
                $x = $f[$i] ?? '';
                if (is_numeric($x) && abs(round((float) $x, 2)) >= 0.005) {
                    $cuotas[$k] = round((float) $x, 2);
                }
            }
            $anual = (float) $v('anualP');
            $anios = abs($anual) > 0.005 ? round($activar / $anual, 1) : 3;
            $nomina = str_starts_with($v('Contra'), '680') && strtoupper($v('Empleado')) !== 'NO';
            $nombre = preg_replace('/\s+/', ' ', $v('nombre'));
            $prov = $factura = null;
            if (! $nomina && preg_match('/^(.*?)\s+(?:fra|factura)\.?\s+(\S+)\s*(.*)$/iu', $nombre, $m)) {
                $prov = $m[1];
                $factura = preg_match('/\d/', $m[2]) ? mb_substr($m[2], 0, 60) : null;
            }
            // Comienzo: el de la primera cuota; si cae en el mismo mes de la compra, la propia fecha (primer mes prorrateado)
            $primero = array_key_first(array_diff_key($cuotas, ['2020-12' => 1]));
            $inicio = ! $primero ? Carbon::parse($fecha)->addMonthNoOverflow()->startOfMonth()->toDateString()
                : ($primero === substr($fecha, 0, 7) ? $fecha : $primero.'-01');
            $out[] = ['origen' => 'importado', 'codigo' => (int) $v('sID') ?: null, 'cuenta' => $v('cta'), 'cuenta_nombre' => $v('cuenta') ?: null,
                'cuenta_gasto' => $v('Contra') ?: null, 'proveedor' => $prov, 'num_factura' => $factura, 'descripcion' => $nomina ? null : mb_substr($nombre, 0, 250),
                'empleado' => $nomina ? mb_substr($nombre, 0, 250) : null, 'fecha_adquisicion' => $fecha, 'fecha_inicio' => $inicio,
                'importe' => $activar, 'meses' => max(1, (int) round($anios * 12)), 'nomina_periodo' => $nomina ? substr($fecha, 0, 7) : null,
                'bruto' => $nomina ? round((float) $v('bruto'), 2) : null, 'ssocial' => $nomina ? round((float) $v('ssocial'), 2) : null,
                'porcentaje' => $nomina && (float) $v('bruto') + (float) $v('ssocial') > 0
                    ? round(100 * $activar / ((float) $v('bruto') + (float) $v('ssocial')), 2) : null,
                'cuotas' => $cuotas ?: null];
        }
        $r->close();

        return $out;
    }

    protected static function rutaHoja(\ZipArchive $zip, string $nombre): ?string
    {
        $wb = simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
        $rels = simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
        if (! $wb || ! $rels) {
            return null;
        }
        foreach ($wb->sheets->sheet as $s) {
            if ((string) $s['name'] !== $nombre) {
                continue;
            }
            $id = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($rels->Relationship as $rel) {
                if ((string) $rel['Id'] === $id) {
                    $t = ltrim((string) $rel['Target'], '/');

                    return str_starts_with($t, 'xl/') ? $t : 'xl/'.$t;
                }
            }
        }

        return null;
    }

    public static function norma(?string $s): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/', ' ', (string) $s)));
    }

    protected static function filasLibro(string $ruta): array
    {
        $lector = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($ruta);
        $lector->setReadDataOnly(true);

        return $lector->load($ruta)->getSheet(0)->toArray(null, true, false, false);
    }

    /** personal.xlsx: id, nombre, observaciones («ACTIVAR») y una columna «Proyecto NNNNNN» con el % de cada uno. */
    public static function personal(string $ruta): array
    {
        $filas = self::filasLibro($ruta);
        $cab = array_map(fn ($t) => trim((string) $t), array_shift($filas) ?: []);
        $col = array_flip(array_map('mb_strtolower', $cab));
        abort_unless(isset($col['nombre']), 422, 'No encuentro la columna «nombre»');
        $proy = [];
        foreach ($cab as $i => $t) {
            if (preg_match('/^(.*\S)\s+(\d{4,})$/u', $t, $m)) {
                $proy[$i] = [$m[2], $m[1]];
            }
        }
        abort_unless($proy, 422, 'No encuentro columnas de proyecto («Nombre 206001»)');
        $empleados = [];
        foreach ($filas as $f) {
            $nombre = trim((string) ($f[$col['nombre']] ?? ''));
            if ($nombre === '') {
                continue;
            }
            $reparto = [];
            foreach ($proy as $i => [$cta]) {
                $p = (float) ($f[$i] ?? 0);
                if ($p > 0) {
                    $reparto[$cta] = round($p <= 1 ? $p * 100 : $p, 2);   // Excel guarda 50 % como 0,5
                }
            }
            // Con columnas en tanto por ciento (100) un «1» sería un 1 %: solo se multiplica si NINGUNA pasa de 1
            $crudos = array_filter(array_map(fn ($i) => (float) ($f[$i] ?? 0), array_keys($proy)));
            if ($crudos && max($crudos) > 1) {
                $reparto = [];
                foreach ($proy as $i => [$cta]) {
                    if ((float) ($f[$i] ?? 0) > 0) {
                        $reparto[$cta] = round((float) $f[$i], 2);
                    }
                }
            }
            $empleados[] = ['codigo' => trim((string) ($f[$col['id'] ?? -1] ?? '')) ?: null, 'nombre' => $nombre,
                'activar' => ! isset($col['observaciones']) || self::norma($f[$col['observaciones']] ?? '') === 'ACTIVAR', 'reparto' => $reparto];
        }

        return ['empleados' => $empleados, 'cuentas' => array_column(array_values($proy), 1, 0)];
    }

    /**
     * Nómina del mes: la cabecera se busca por texto (TRABAJADOR / T DEVENGAD / SS.EMPRESA; las columnas cambian de un mes a otro) y se suman
     * las filas repetidas de un mismo trabajador hasta «TOTAL EMPRESA».
     *
     * @return array<string, array{nombre: string, devengado: float, ssocial: float}>
     */
    public static function nomina(string $ruta): array
    {
        $filas = self::filasLibro($ruta);
        $cab = null;
        foreach (array_slice($filas, 0, 40, true) as $n => $f) {
            $t = [];
            foreach ($f as $i => $v) {
                if (is_string($v)) {
                    $t[mb_strtoupper(trim($v))] = $i;
                }
            }
            if (isset($t['TRABAJADOR'], $t['T DEVENGAD'], $t['SS.EMPRESA'])) {
                $cab = [$n, $t['TRABAJADOR'], $t['T DEVENGAD'], $t['SS.EMPRESA']];
                break;
            }
        }
        abort_unless($cab, 422, 'No encuentro la cabecera TRABAJADOR / T DEVENGAD / SS.EMPRESA en la nómina');
        [$ini, $cn, $cd, $cs] = $cab;
        $out = [];
        $fin = false;
        foreach (array_slice($filas, $ini + 1) as $f) {
            if (str_starts_with(self::norma(is_string($f[0] ?? null) ? $f[0] : ''), 'TOTAL EMPRESA')) {
                $fin = true;
                break;
            }
            $nombre = trim((string) ($f[$cn] ?? ''));
            if ($nombre === '') {
                continue;
            }
            $k = self::norma($nombre);
            $out[$k] ??= ['nombre' => $nombre, 'devengado' => 0.0, 'ssocial' => 0.0];
            $out[$k]['devengado'] = round($out[$k]['devengado'] + (float) ($f[$cd] ?? 0), 2);
            $out[$k]['ssocial'] = round($out[$k]['ssocial'] + (float) ($f[$cs] ?? 0), 2);
        }
        abort_unless($fin, 422, 'No encuentro la fila «TOTAL EMPRESA» en la nómina');

        return $out;
    }
    /**
     * Asiento de la nómina del mes (10-dic-2026), con el criterio de los asientos del mayor de Durcal (ene–oct 2026, al céntimo):
     * D 640000 = Σ T DEVENGAD, D 642000 = Σ SS.EMPRESA; H 465000 = Σ LIQUIDO, H 465000 «anticipo» = lo retenido de más por trabajador
     * (devengado − SS obrera − IRPF − líquido), H 465010 si su código está en `contabilidad.asiento_nomina.embargo_ids`,
     * H 475100 = IRPF, H 476000 = SS obrera y 476000 = SS empresa. Solo totales: no guarda nombres.
     *
     * @return array{fecha: string, lineas: array, debe: float, haber: float, cuadra: bool, avisos: array}
     */
    public static function asientoNomina(string $ruta, int $mes, int $anio): array
    {
        $cfg = config('contabilidad.asiento_nomina');
        $filas = self::filasLibro($ruta);
        $cab = null;
        foreach (array_slice($filas, 0, 40, true) as $n => $f) {
            $t = [];
            foreach ($f as $i => $v) {
                if (is_string($v)) {
                    $t[mb_strtoupper(trim($v))] = $i;
                }
            }
            if (isset($t['TRABAJADOR'], $t['T DEVENGAD'], $t['SS.EMPRESA'], $t['SS OBRERA'], $t['RET IRPF'], $t['LIQUIDO'])) {
                $cab = [$n, $t];
                break;
            }
        }
        abort_unless($cab, 422, 'No encuentro en la nómina las columnas T DEVENGAD, SS OBRERA, RET IRPF, LIQUIDO y SS.EMPRESA');
        [$ini, $t] = $cab;
        $tot = ['dev' => 0.0, 'emp' => 0.0, 'obr' => 0.0, 'irpf' => 0.0, 'liq' => 0.0];
        $anticipos = $embargos = $fechas = $avisos = [];
        $fin = false;
        foreach (array_slice($filas, $ini + 1, null, true) as $f) {
            if (str_starts_with(self::norma(is_string($f[0] ?? null) ? $f[0] : ''), 'TOTAL EMPRESA')) {
                $fin = true;
                break;
            }
            if (trim((string) ($f[$t['TRABAJADOR']] ?? '')) === '') {
                continue;
            }
            $n = fn ($k) => is_numeric($f[$t[$k]] ?? null) ? (float) $f[$t[$k]] : 0.0;
            $v = ['dev' => $n('T DEVENGAD'), 'emp' => $n('SS.EMPRESA'), 'obr' => $n('SS OBRERA'), 'irpf' => $n('RET IRPF'), 'liq' => $n('LIQUIDO')];
            foreach ($v as $k => $x) {
                $tot[$k] += $x;
            }
            $ded = round($v['dev'] + $v['obr'] + $v['irpf'] - $v['liq'], 2);
            if ($v['liq'] != 0 && abs($ded) > 0.005) {
                $id = null;
                foreach ($f as $c => $x) {
                    if ($c < $t['T DEVENGAD'] && is_string($x) && preg_match('/^\d{6}$/', trim($x))) {
                        $id = trim($x);
                    }
                }
                if (in_array($id, $cfg['embargo_ids'], true)) {
                    $embargos[] = $ded;
                } else {
                    $anticipos[] = $ded;
                }
            }
            if (isset($t['FECHA COBRO']) && is_numeric($f[$t['FECHA COBRO']] ?? null)) {
                $d = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $f[$t['FECHA COBRO']])->format('Y-m-d');
                $fechas[$d] = ($fechas[$d] ?? 0) + 1;
            }
        }
        abort_unless($fin, 422, 'No encuentro la fila «TOTAL EMPRESA» en la nómina');
        abort_if(abs($tot['liq']) < 0.005, 422, 'La columna LIQUIDO suma 0: ¿es la nómina del mes?');
        if ($fechas) {
            arsort($fechas);
            $fecha = array_key_first($fechas);
        } else {
            $fecha = sprintf('%d-%02d-28', $anio, $mes);
            $avisos[] = 'La nómina no trae FECHA COBRO: fecha del asiento = día 28 (cámbiala si no es esa).';
        }
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $txt = 'Nóminas mes de '.$meses[$mes - 1];
        $l = [];
        $add = function (string $cta, float $debe, float $haber, string $com) use (&$l, $cfg) {
            $l[] = ['cuenta' => $cta, 'nombre' => $cfg['cuentas'][$cta] ?? '', 'debe' => round($debe, 2), 'haber' => round($haber, 2), 'comentario' => $com];
        };
        $add('640000', $tot['dev'], 0, $txt);
        $add('642000', $tot['emp'], 0, $txt);
        $add('465000', 0, $tot['liq'], $txt);
        foreach ($anticipos as $d) {
            $add('465000', 0, $d, $txt.' anticipo');
        }
        foreach ($embargos as $d) {
            $add('465010', 0, $d, $txt.' embargo');
        }
        $add('475100', 0, -$tot['irpf'], $txt);
        $add('476000', 0, -$tot['obr'], $txt);
        $add('476000', 0, $tot['emp'], $txt);
        $debe = round(array_sum(array_column($l, 'debe')), 2);
        $haber = round(array_sum(array_column($l, 'haber')), 2);
        $cuadra = abs($debe - $haber) < 0.005;
        if (! $cuadra) {
            $avisos[] = 'El asiento NO cuadra (diferencia '.number_format($debe - $haber, 2, ',', '.').'): revisa la nómina.';
        }

        return ['fecha' => $fecha, 'lineas' => $l, 'debe' => $debe, 'haber' => $haber, 'cuadra' => $cuadra, 'avisos' => $avisos];
    }
}
