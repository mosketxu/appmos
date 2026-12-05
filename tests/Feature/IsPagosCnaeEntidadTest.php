<?php

namespace Tests\Feature;

use App\Http\Livewire\Contabilidad\IsPagos;
use App\Models\Entidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** M202 (5-dic-2026): el CNAE se rellena con el de Entidades si no hay otro escrito o guardado para el 202. */
class IsPagosCnaeEntidadTest extends TestCase
{
    use RefreshDatabase;

    public function test_rellena_el_cnae_de_entidades(): void
    {
        $dir = sys_get_temp_dir().'/ispagos-cnae-'.uniqid();
        mkdir($dir, 0775, true);
        config(['contabilidad.is_dir' => $dir, 'contabilidad.is_ejecucion' => true]);
        Livewire::component('menu', new class extends \Livewire\Component {
            public $entidad;
            public $ruta;

            public function render()
            {
                return '<div></div>';
            }
        });
        $this->actingAs($this->adminUser());
        $m = DB::table('impuesto_modelos')->where('codigo', '202')->value('id');
        $ids = [];
        foreach (['Con Cnae SL' => '6920 (asesoría)', 'Sin Cnae SL' => null] as $nombre => $cnae) {
            $e = Entidad::create(['entidad' => $nombre, 'nif' => 'B'.random_int(10000000, 99999999), 'cnae' => $cnae]);
            DB::table('entidad_impuestos')->insert(['entidad_id' => $e->id, 'modelo_id' => $m, 'periodicidad' => 'P', 'created_at' => now(), 'updated_at' => now()]);
            $ids[] = $e->id;
        }
        $c = Livewire::test(IsPagos::class)->set('ejercicio', 2026)->set('filtroEstado', 'todos')->set('todasEmpresas', true);
        $this->assertSame('6920', $c->get('cnae')[$ids[0]] ?? null);
        $this->assertArrayNotHasKey($ids[1], $c->get('cnae'));
        $c->assertSee('sin CNAE en Entidades');
        // lo escrito a mano no se pisa
        $c->set('cnae.'.$ids[0], '7022')->call('$refresh');
        $this->assertSame('7022', (string) $c->get('cnae')[$ids[0]]);
        @array_map('unlink', glob($dir.'/*') ?: []);
        @rmdir($dir);
    }

    public function test_el_cnae_del_1p_manda_y_corrige_entidades(): void
    {
        if (! trim((string) shell_exec('command -v gs'))) {
            $this->markTestSkipped('Sin ghostscript.');
        }
        $dir = sys_get_temp_dir().'/ispagos-cnae-'.uniqid();
        mkdir($dir, 0775, true);
        config(['contabilidad.is_dir' => $dir, 'contabilidad.is_ejecucion' => true]);
        Livewire::component('menu', new class extends \Livewire\Component {
            public $entidad;
            public $ruta;

            public function render()
            {
                return '<div></div>';
            }
        });
        $this->actingAs($this->adminUser());
        $m = DB::table('impuesto_modelos')->where('codigo', '202')->value('id');
        $e = Entidad::create(['entidad' => 'Constructora SL', 'nif' => 'B12345674', 'cnae' => '6812 promoción']);
        DB::table('entidad_impuestos')->insert(['entidad_id' => $e->id, 'modelo_id' => $m, 'periodicidad' => 'P', 'created_at' => now(), 'updated_at' => now()]);
        $pdf = $this->pdf("NIF B12345674   CNAE actividad principal . . . 4101");
        $alm = 'pruebas-cnae/'.uniqid().'.pdf';
        \Illuminate\Support\Facades\Storage::disk('local')->put($alm, $pdf);
        DB::table('impuesto_documentos')->insert(['entidad_id' => $e->id, 'modelo' => '202', 'etiqueta' => '', 'ejercicio' => 2026, 'periodo' => 'P1', 'tipo' => 'presentado',
            'nombre' => '1P.pdf', 'almacen' => $alm, 'sha256' => hash('sha256', $pdf), 'created_at' => now(), 'updated_at' => now()]);

        $c = Livewire::test(IsPagos::class)->set('ejercicio', 2026)->set('filtroEstado', 'todos')->set('todasEmpresas', true);
        $this->assertSame('4101', $c->get('cnae')[$e->id] ?? null);
        $this->assertSame('4101 promoción', DB::table('entidades')->where('id', $e->id)->value('cnae'));
        $c->assertSee('Entidades corregido (6812 → 4101)');
        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('pruebas-cnae');
        @rmdir($dir);
    }

    /** PDF mínimo de una página con una línea de texto. */
    protected function pdf(string $texto): string
    {
        $st = 'BT /F1 10 Tf 40 700 Td ('.$texto.') Tj ET';
        $objs = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($st).' >>'."\nstream\n".$st."\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $out = "%PDF-1.4\n";
        $pos = [];
        foreach ($objs as $i => $o) {
            $pos[] = strlen($out);
            $out .= ($i + 1)." 0 obj\n".$o."\nendobj\n";
        }
        $x = strlen($out);
        $out .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($pos as $p) {
            $out .= sprintf("%010d 00000 n \n", $p);
        }

        return $out.'trailer << /Size '.(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n".$x."\n%%EOF\n";
    }
}
