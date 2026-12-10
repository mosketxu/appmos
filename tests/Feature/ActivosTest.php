<?php

namespace Tests\Feature;

use App\Http\Livewire\Contabilidad\Activos;
use App\Models\Activo;
use App\Models\ActivoEmpleado;
use App\Models\Entidad;
use App\Support\Amortizacion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/** Activos y amortizaciones (4-dic-2026). */
class ActivosTest extends TestCase
{
    use RefreshDatabase;

    public function test_cuadro_desde_dia_1_deja_el_redondeo_en_un_mes_mas_como_durcal(): void
    {
        $c = Amortizacion::calcular(1000, 0, 36, Carbon::parse('2026-09-01'));
        $this->assertCount(37, $c);
        $this->assertSame(27.78, $c['2026-09']);
        $this->assertEqualsWithDelta(-0.08, $c['2029-09'], 0.001);
        $this->assertEqualsWithDelta(1000, array_sum($c), 0.001);
    }

    public function test_primer_mes_prorrateado_y_baja(): void
    {
        $c = Amortizacion::calcular(580.14, 0, 48, Carbon::parse('2022-05-25'));
        $this->assertSame(2.73, $c['2022-05']);
        $this->assertSame(12.09, $c['2022-06']);
        $this->assertEqualsWithDelta(580.14, array_sum($c), 0.001);
        $a = new Activo(['importe' => 1200, 'valor_residual' => 0, 'meses' => 12, 'fecha_inicio' => '2026-01-01', 'fecha_baja' => '2026-03-31']);
        $this->assertSame(['2026-01' => 100.0, '2026-02' => 100.0, '2026-03' => 100.0], Amortizacion::cuadro($a));
        $this->assertSame(0.0, Amortizacion::situacion($a, '2026-04')['pendiente']);
    }

    public function test_amortizacion_inicial_y_factura_que_llega_tarde(): void
    {
        $a = new Activo(['importe' => 1200, 'valor_residual' => 0, 'meses' => 12, 'fecha_inicio' => '2026-01-01', 'amort_inicial' => 905]);
        $this->assertSame(['2026-01' => 100.0, '2026-02' => 100.0, '2026-03' => 95.0], Amortizacion::cuadro($a));
        $this->assertSame(1005.0, Amortizacion::situacion($a, '2026-01')['acumulado']);
        $this->assertSame(0.0, Amortizacion::situacion($a, '2026-03')['pendiente']);
        $b = new Activo(['importe' => 1200, 'valor_residual' => 0, 'meses' => 12, 'fecha_inicio' => '2026-01-01', 'primer_mes' => '2026-04']);
        $c = Amortizacion::cuadro($b);
        $this->assertSame('2026-04', array_key_first($c));
        $this->assertSame(400.0, $c['2026-04']);
        $this->assertSame('2026-12', array_key_last($c));
        $this->assertEqualsWithDelta(1200, array_sum($c), 0.001);
    }

    protected function cliente(): Entidad
    {
        $this->actingAs($this->adminUser(['activo' => 1]));
        \Spatie\Permission\Models\Permission::findOrCreate('contabilidad.activos', 'web');
        auth()->user()->givePermissionTo('contabilidad.activos');
        $this->get(route('contabilidad.activos'))->assertOk()->assertSee('Activos y amortizaciones');
        \Spatie\Permission\Models\Permission::findOrCreate('entidades.todas', 'web');
        auth()->user()->givePermissionTo('entidades.todas');

        return Entidad::create(['entidad' => 'Cliente SL', 'nif' => 'B12345674', 'estado' => 1, 'cliente' => 1]);
    }

    public function test_alta_de_una_factura_avisa_del_duplicado_pero_deja_guardar(): void
    {
        $e = $this->cliente();
        $t = Livewire::test(Activos::class)->set('entidadId', $e->id)->call('nuevo')->assertSeeHtml('bs-f.empleado-')
            ->set('f.proveedor', 'Proveedor SA')->set('f.num_factura', 'F-1')->set('f.cuenta', '217001')->set('f.anios', '4')
            ->set('f.fecha_adquisicion', '2026-10-01')->set('f.importe', '1.200,00')->set('f.primer_mes', '2026-12')->assertSee('Primer mes 12/2026: 75,00 €')->call('guardar')->assertSet('error', '');
        $a = Activo::first();
        $this->assertSame(48, (int) $a->meses);
        $this->assertSame(1200.0, $a->importe);
        $t->call('nuevo')->set('f.proveedor', 'Proveedor SA')->set('f.num_factura', 'F-1')->set('f.cuenta', '217001')
            ->set('f.fecha_adquisicion', '2026-10-01')->set('f.importe', '5')->set('f.meses', '48')->call('guardar')->assertSee('¿Estás seguro?');
        $this->assertSame(1, Activo::count());
        $t->call('guardar', true);
        $this->assertSame(2, Activo::count());
        $t->call('ir', 'activos')->set('periodo', '2026-12')->assertSee('dic-26')->assertSee('T4-26')->assertSee('2030')
            ->call('plegarTrim', 2026, 4)->assertDontSee('dic-26')->assertSee('T4-26')
            ->call('plegarAnio', 2026)->assertDontSee('T4-26')->call('nivel', 'meses')->assertSee('ene-28')
            ->set('comprimida', true)->assertSee('Contrapartida')->assertDontSee('Cuota del mes');
        $t->call('ir', 'mes')->assertSee('Asiento de amortización')->assertSee('falta')->call('ir', 'ajustes')->assertSet('cuentas.0.cuenta', '217001')->call('ir', 'nomina')->call('ir', 'mayor')->call('exportar')->assertFileDownloaded();
    }

    public function test_activar_la_nomina_reparte_y_no_duplica_sin_confirmar(): void
    {
        $e = $this->cliente();
        ActivoEmpleado::create(['entidad_id' => $e->id, 'nombre' => 'PRUEBA UNO', 'activar' => true, 'reparto' => ['206001' => 50, '206002' => 50]]);
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $libro->getActiveSheet()->fromArray([['x', 'TRABAJADOR', 'T DEVENGAD', 'SS.EMPRESA'], [1, 'PRUEBA UNO', 2000, 600], [1, 'Prueba  Uno', 100, 0], [2, 'OTRO', 900, 300], ['TOTAL EMPRESA']], null, 'A1');
        $ruta = tempnam(sys_get_temp_dir(), 'nom').'.xls';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xls($libro))->save($ruta);
        $t = Livewire::test(Activos::class)->set('entidadId', $e->id)->call('ir', 'nomina')->set('nomMes', 9)
            ->set('ficheroNomina', UploadedFile::fake()->createWithContent('09 nomina.XLS', file_get_contents($ruta)))
            ->assertSet('error', '')->call('altaNomina')->assertSet('error', '');
        $this->assertSame(2, Activo::count());
        $this->assertEqualsWithDelta(2700, Activo::sum('importe'), 0.001);
        foreach (['206001', '206002'] as $c) {
            \App\Models\ActivoCuenta::updateOrCreate(['entidad_id' => $e->id, 'cuenta' => $c], ['anios' => 3, 'cuenta_activacion' => '730000']);
        }
        $t->set('periodo', '2026-09')->call('ir', 'ajustes')->assertSet('cuentas.0.cuenta_activacion', '730000')->call('guardarAjustes')->call('ir', 'mes');
        $l = collect($t->viewData('activacion')['lineas']);
        $this->assertEqualsWithDelta(2700, $l->sum('debe'), 0.001);
        $this->assertEqualsWithDelta(2700, $l->where('cuenta', '730000')->sum('haber'), 0.001);
        $t->call('ir', 'nomina')->set('nomMes', 9);
        $this->assertSame('-10-01', substr(Activo::first()->fecha_inicio->toDateString(), 4));
        $t->set('ficheroNomina', UploadedFile::fake()->createWithContent('09 nomina.XLS', file_get_contents($ruta)))->call('altaNomina')->assertSet('nomConfirmar', true);
        $this->assertSame(2, Activo::count());
        $t->call('altaNomina', 'sustituir');
        $this->assertSame(2, Activo::count());
    }

    public function test_asiento_de_la_nomina_cuadra_con_anticipo_y_embargo(): void
    {
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $libro->getActiveSheet()->fromArray([
            ['ID', 'TRABAJADOR', 'T DEVENGAD', 'SS OBRERA', 'RET IRPF', 'LIQUIDO', 'SS.EMPRESA'],
            ['010001', 'UNO', 2000, -130, -300, 1570, 600],
            ['010123', 'DOS', 1000, -65, 0, 880, 300],      // embargo 55
            ['010127', 'TRES', 1000, -65, 0, 785, 300],     // anticipo 150
            ['TOTAL EMPRESA']], null, 'A1');
        $ruta = tempnam(sys_get_temp_dir(), 'nom').'.xls';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xls($libro))->save($ruta);
        $a = \App\Support\ActivosFicheros::asientoNomina($ruta, 11, 2026);
        $this->assertTrue($a['cuadra']);
        $this->assertSame('2026-11-28', $a['fecha']);
        $por = fn ($cta, $com = null) => collect($a['lineas'])->where('cuenta', $cta)->when($com, fn ($c) => $c->filter(fn ($l) => str_contains($l['comentario'], $com)));
        $this->assertSame(4000.0, $por('640000')->sum('debe'));
        $this->assertSame(1200.0, $por('642000')->sum('debe'));
        $this->assertSame(55.0, $por('465010')->sum('haber'));
        $this->assertSame(150.0, $por('465000', 'anticipo')->sum('haber'));
        $this->assertSame(300.0, (float) $por('475100')->sum('haber'));
    }
}
