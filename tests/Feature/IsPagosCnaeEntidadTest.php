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
}
