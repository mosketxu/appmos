<?php

namespace Tests\Feature;

use App\Http\Livewire\RepartoEntidad;
use App\Models\{Entidad, RepartoPersona, Suma};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EntidadRepartoTest extends TestCase
{
    use RefreshDatabase;

    public function test_guarda_el_reparto_por_clave_de_persona(): void
    {
        $e = Entidad::create(['entidad' => 'CLIENTE REPARTO', 'tipoiva' => 0.21]);
        $e->guardarReparto(['marta' => 0, 'susana' => 50, 'julia' => '50', 'otra' => 10]);
        $this->assertEqualsCanonicalizing(['susana' => 50.0, 'julia' => 50.0], $e->repartoMapa());
        $e->guardarReparto(['susana' => 100]);
        $this->assertEqualsCanonicalizing(['susana' => 100.0, 'julia' => 50.0], $e->repartoMapa());
        $e->guardarReparto(['julia' => 0]);
        $this->assertSame(['susana' => 100.0], $e->repartoMapa());
    }

    public function test_persona_nueva_sin_tocar_codigo(): void
    {
        $p = RepartoPersona::nueva('Pedro Gómez', null, 7);
        $this->assertSame('PG', $p->iniciales);
        $this->assertSame('pedro_gomez', $p->clave);
        $this->assertSame('pedro_gomez_2', RepartoPersona::nueva('Pedro Gómez')->clave);
    }

    public function test_modal_reparte_entre_el_equipo_de_suma(): void
    {
        $this->actingAs($this->adminUser());
        $e = Entidad::create(['entidad' => 'CLIENTE MODAL', 'tipoiva' => 0.21]);
        $ana = Suma::create(['nombre' => 'Ana Ruiz', 'tfno' => '', 'email' => 'ana@sumaempresa.com']);
        $pedro = Suma::create(['nombre' => 'Pedro Gómez', 'tfno' => '', 'email' => 'pedro@sumaempresa.com']);
        $c = Livewire::test(RepartoEntidad::class, ['entidadId' => $e->id])->call('abrir')->assertSet('filas', []);
        $c->call('anadirFila')->set('filas.0.suma_id', $ana->id)->set('filas.0.porcentaje', 60)
            ->call('anadirFila')->set('filas.1.suma_id', $pedro->id)->set('filas.1.porcentaje', 40)->call('guardar')->assertSet('showModal', false);
        $this->assertEqualsCanonicalizing(['ana_ruiz' => 60.0, 'pedro_gomez' => 40.0], $e->fresh()->repartoMapa());
        $this->assertSame('PG', RepartoPersona::where('suma_id', $pedro->id)->value('iniciales'));
        // cambiar un % y quitar otra persona
        Livewire::test(RepartoEntidad::class, ['entidadId' => $e->id])->call('abrir')->set('filas.0.porcentaje', 30)->call('quitarFila', 1)->call('guardar');
        $this->assertSame(['ana_ruiz' => 30.0], $e->fresh()->repartoMapa());
        // persona repetida: no guarda
        Livewire::test(RepartoEntidad::class, ['entidadId' => $e->id])->call('abrir')->call('anadirFila')->set('filas.1.suma_id', $ana->id)->set('filas.1.porcentaje', 5)
            ->call('guardar')->assertHasErrors('filas.*.suma_id');
        $this->assertSame(1, RepartoPersona::where('suma_id', $ana->id)->count());
    }

    public function test_anadir_persona_a_las_lineas_fuera_del_reparto(): void
    {
        $this->actingAs($this->adminUser());
        $x = Suma::create(['nombre' => 'Carme Tarres', 'tfno' => '', 'email' => 'c@sumaempresa.com']);
        Livewire::test(\App\Http\Livewire\Contabilidad\FacturacionPdf::class)->set('personaAjuste', (string) $x->id)->assertSet('personaAjuste', '');
        $this->assertSame('carme_tarres', RepartoPersona::where('suma_id', $x->id)->value('clave'));
        Livewire::test(\App\Http\Livewire\Contabilidad\FacturacionPdf::class)->set('personaAjuste', (string) $x->id)->assertSet('columnasAjuste', ['marta', 'susana', 'julia', 'carme_tarres'])
            ->call('quitarColumnaAjuste', 'carme_tarres')->assertSet('columnasAjuste', ['marta', 'susana', 'julia']);
    }
}
