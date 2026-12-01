<?php

namespace Tests\Feature;

use App\Http\Livewire\Contabilidad\Bancos;
use App\Support\FicherosBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Los plugins de una pasada anterior se archivan en Output/anteriores/<fecha> sin borrarse y se pueden volver a ver. */
class BancosArchivarTest extends TestCase
{
    use RefreshDatabase;

    protected string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/bc-'.uniqid();
        mkdir($this->dir.'/Acme/Base', 0775, true);
        file_put_contents($this->dir.'/Acme/cliente.json', json_encode(['entidad_id' => 55]));
        file_put_contents($this->dir.'/Acme/Base/Base Acme.xlsx', 'base');
        file_put_contents($this->dir.'/bancos_base.py', <<<'PY'
import sys
if '--estado' in sys.argv:
    print('{}')
else:
    open('/tmp/bancos_base_llamadas.log', 'a').write(' '.join(sys.argv[1:]) + '\n')
    print('ok')
PY);
        @unlink('/tmp/bancos_base_llamadas.log');
        config(['contabilidad.bancos_dir' => $this->dir, 'contabilidad.bancos_ejecucion' => true, 'contabilidad.ficheros_base_dir' => $this->dir.'/fb']);
        Livewire::component('menu', new class extends \Livewire\Component {
            public $entidad;
            public $ruta;

            public function render()
            {
                return '<div></div>';
            }
        });
    }

    protected function tearDown(): void
    {
        $b = function (string $d) use (&$b) {
            foreach (glob($d.'/{,.}[!.]*', GLOB_BRACE) ?: [] as $f) {
                is_dir($f) ? $b($f) : unlink($f);
            }
            @rmdir($d);
        };
        $b($this->dir);
        @unlink('/tmp/bancos_base_llamadas.log');
        parent::tearDown();
    }

    public function test_archivar_aparta_los_plugins_sin_borrarlos_y_los_muestra_en_pasadas_anteriores(): void
    {
        $this->actingAs($this->adminUser());
        mkdir($this->dir.'/Acme/Output', 0775, true);
        file_put_contents($this->dir.'/Acme/Output/bancos572000.xlsx', 'x');
        file_put_contents($this->dir.'/Acme/Output/bancos572003.xlsx', 'y');

        Livewire::test(Bancos::class)
            ->set('cliente', 'Acme')
            ->assertDontSee('Ver pasadas anteriores')
            ->call('archivarSalida', ['bancos572000.xlsx', 'bancos572003.xlsx', '../Base/Base Acme.xlsx'])
            ->assertSee('Ver pasadas anteriores');

        $this->assertFileDoesNotExist($this->dir.'/Acme/Output/bancos572000.xlsx');
        $this->assertCount(2, glob($this->dir.'/Acme/Output/anteriores/*/bancos*.xlsx'));
        $this->assertFileExists($this->dir.'/Acme/Base/Base Acme.xlsx');
    }

    public function test_el_cuadro_generar_ofrece_un_boton_por_banco_y_unir(): void
    {
        $this->actingAs($this->adminUser());
        mkdir($this->dir.'/Acme/Output', 0775, true);
        file_put_contents($this->dir.'/Acme/Output/bancos572000.xlsx', 'x');
        file_put_contents($this->dir.'/Acme/Output/bancos572003.xlsx', 'y');

        Livewire::test(Bancos::class)
            ->set('cliente', 'Acme')
            ->assertSee('Generar el plugin para SAGE')
            ->assertSee('Generar bancos 572000')
            ->assertSee('Generar bancos 572003')
            ->assertSee('Unir bancos en un solo plugin')
            ->assertSee('Generar bancos 572000 + 572003')
            ->call('generarSeleccion', ['bancos572000.xlsx'], true, [])   // unir con uno solo: no hace nada
            ->call('generarSeleccion', ['../x.xlsx'], false, []);         // fichero que no es de Output: se ignora
        $this->assertFileExists($this->dir.'/Acme/Output/bancos572000.xlsx');
    }
}
