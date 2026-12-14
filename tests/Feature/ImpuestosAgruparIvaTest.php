<?php

namespace Tests\Feature;

use App\Http\Livewire\Impuestos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Impuestos → botón «Agrupar IVA y retenciones del Grupo»: deja la tarea para el PC con el mes elegido. */
class ImpuestosAgruparIvaTest extends TestCase
{
    use RefreshDatabase;

    public function test_con_un_mes_elegido_pide_el_agrupado_una_sola_vez(): void
    {
        $this->actingAs($this->adminUser(['activo' => 1]));
        $c = Livewire::test(Impuestos::class)->set('ejercicio', '2026')->set('vista', '11')->assertSee('Agrupar IVA y retenciones del Grupo');
        $c->call('agruparIva')->call('agruparIva');
        $t = DB::table('tareas')->where('proceso', 'pc.iva_grupo')->get();
        $this->assertCount(1, $t);
        $this->assertSame('2026-11', json_decode($t[0]->parametros, true)['mes']);
    }
}
