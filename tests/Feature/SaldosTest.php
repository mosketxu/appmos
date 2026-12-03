<?php

namespace Tests\Feature;

use App\Support\Saldos;
use Tests\TestCase;

/** Saldos: del mayor de SAGE salen las cuentas 400 / 410 / 430 con saldo y solo sus líneas sin puntear. */
class SaldosTest extends TestCase
{
    public function test_solo_salen_las_lineas_sin_puntear_y_se_avisa_del_punteo_descuadrado(): void
    {
        $filas = [['Código cuenta', 'Cuenta', 'Fecha asiento', 'Número de asiento', 'Comentario', 'Debe', 'Haber', 'Su factura nº.', 'Fecha vcto.', 'Punteo 1', 'Ejercicio']];
        $l = fn ($cta, $debe, $haber, $punteo, $coment = 'x') => [$cta, 'Nombre '.$cta, 46100, 1, $coment, $debe, $haber, 'F1', '', $punteo, 2026];
        array_push($filas,
            $l('410001', 0, 100, -1), $l('410001', 100, 0, -1), $l('410001', 0, 50, 0), $l('410001', 20, 0, 0),   // quedan 50 por pagar y 20 sin factura
            $l('410002', 0, 10, -1), $l('410002', 10, 0, -1),      // todo punteado y a cero: no sale
            $l('400001', 0, 80, -1),                               // punteado pero con saldo: descuadre
            $l('430001', 300, 0, 0), $l('430001', 0, 300, 0, 'Cierre 2026'),
            $l('572000', 5, 0, 0));
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $libro->getActiveSheet()->fromArray($filas, null, 'A1', true);
        $ruta = tempnam(sys_get_temp_dir(), 'may').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save($ruta);

        $c = collect(Saldos::calcular($ruta)['cuentas'])->keyBy('cuenta');
        $this->assertSame(['400001', '410001', '430001'], $c->keys()->map(fn ($k) => (string) $k)->all());
        $this->assertEquals([30, 50, 20, 0], [$c['410001']['saldo'], $c['410001']['pendiente'], $c['410001']['sin'], $c['410001']['descuadre']]);
        $this->assertCount(2, $c['410001']['lineas']);
        $this->assertEquals(80, $c['400001']['descuadre']);
        $this->assertEquals(300, $c['430001']['pendiente']);

        $pago = Saldos::soloLista($c->values()->all(), 'pago');
        $falta = Saldos::soloLista($c->values()->all(), 'factura');
        $this->assertSame([['410001', 50.0, 1]], array_map(fn ($x) => [$x['cuenta'], $x['importe'], count($x['lineas'])], $pago));
        $this->assertSame([['410001', 20.0, 1]], array_map(fn ($x) => [$x['cuenta'], $x['importe'], count($x['lineas'])], $falta));

        $out = $ruta.'.out.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx(Saldos::excel(['todo' => $c->values()->all(), 'pago' => $pago, 'factura' => $falta], ['Empresa de prueba', 'Ejercicio: 2026'])))->save($out);
        $r = \PhpOffice\PhpSpreadsheet\IOFactory::load($out);
        $this->assertSame(['Todos los saldos', 'Pendientes de pago', 'Pendientes de recibir'], $r->getSheetNames());
        $total = function (string $hoja, string $rotulo, string $col) use ($r) {
            $h = $r->getSheetByName($hoja);
            for ($n = 1; $n <= $h->getHighestRow(); $n++) {
                if ($h->getCell('F'.$n)->getValue() === $rotulo) {
                    return $h->getCell($col.$n)->getCalculatedValue();
                }
            }
            $this->fail("No está «{$rotulo}» en {$hoja}");
        };
        $this->assertEquals(-30, $total('Todos los saldos', 'Suma 410001', 'J'));
        $this->assertEquals(-30, $total('Todos los saldos', 'TOTAL ACREEDORES (410)', 'J'));
        $this->assertEquals(270, $total('Todos los saldos', 'TOTAL GENERAL', 'J'));   // -30 de acreedores + 300 de clientes
        $this->assertEquals(50, $total('Pendientes de pago', 'TOTAL GENERAL', 'H'));
        $this->assertEquals(20, $total('Pendientes de recibir', 'TOTAL GENERAL', 'H'));
        unlink($ruta);
        unlink($out);
    }
}
