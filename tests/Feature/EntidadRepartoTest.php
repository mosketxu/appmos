<?php

namespace Tests\Feature;

use App\Http\Livewire\RepartoEntidad;
use App\Models\{Entidad, RepartoPersona, User};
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

    public function test_modal_anade_modifica_y_crea_personas(): void
    {
        $this->actingAs($this->adminUser());
        $e = Entidad::create(['entidad' => 'CLIENTE MODAL', 'tipoiva' => 0.21]);
        $marta = RepartoPersona::where('clave', 'marta')->value('id');
        $susana = RepartoPersona::where('clave', 'susana')->value('id');
        $c = Livewire::test(RepartoEntidad::class, ['entidadId' => $e->id])->call('abrir')->assertSet('filas', []);
        $c->call('anadirFila')->set('filas.0.persona_id', $marta)->set('filas.0.porcentaje', 60)
            ->call('anadirFila')->set('filas.1.persona_id', $susana)->set('filas.1.porcentaje', 40)->call('guardar')->assertSet('showModal', false);
        $this->assertSame(['marta' => 60.0, 'susana' => 40.0], $e->fresh()->repartoMapa());
        // persona nueva desde el modal y quitar otra
        $c = Livewire::test(RepartoEntidad::class, ['entidadId' => $e->id])->call('abrir')
            ->set('nuevoNombre', 'Ana Ruiz')->call('crearPersona')->set('filas.2.porcentaje', 20)->set('filas.0.porcentaje', 40)->call('quitarFila', 1)->call('guardar');
        $this->assertSame(['marta' => 40.0, 'ana_ruiz' => 20.0], $e->fresh()->repartoMapa());
        // persona repetida: no guarda
        Livewire::test(RepartoEntidad::class, ['entidadId' => $e->id])->call('abrir')->call('anadirFila')->set('filas.2.persona_id', $marta)->set('filas.2.porcentaje', 5)
            ->call('guardar')->assertHasErrors('filas.*.persona_id');
    }
}
