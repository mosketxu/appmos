<?php

namespace Tests\Feature;

use App\Http\Livewire\Impuestos;
use App\Models\Entidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Pagos del 202 (5-dic-2026): en su mes (abril, octubre, diciembre) y réplica fantasma el mes anterior; la misma casilla, cuenta una vez. */
class ImpuestosReplica202Test extends TestCase
{
    use RefreshDatabase;

    public function test_el_202_sale_en_su_mes_y_replicado_en_el_anterior(): void
    {
        $this->actingAs($this->adminUser(['activo' => 1]));
        $m = DB::table('impuesto_modelos')->where('codigo', '202')->value('id');
        $e = Entidad::create(['entidad' => 'Pagadora SL', 'nif' => 'B'.random_int(10000000, 99999999), 'estado' => 1, 'cliente' => 1]);
        $ob = DB::table('entidad_impuestos')->insertGetId(['entidad_id' => $e->id, 'modelo_id' => $m, 'periodicidad' => 'P', 'created_at' => now(), 'updated_at' => now()]);
        $c = Livewire::test(Impuestos::class)->set('verTodos', true);
        DB::table('impuesto_estados')->updateOrInsert(['entidad_impuesto_id' => $ob, 'ejercicio' => $c->get('ejercicio'), 'periodo' => 'P3'], ['estado' => 'pendiente']);

        foreach (['12' => false, '11' => true, 'T4' => true] as $vista => $replica) {
            $c->set('vista', $vista)->call('refrescar')->assertSee('Pagadora SL');
            $replica ? $c->assertSee('Réplica para que no se escape') : $c->assertDontSee('Réplica para que no se escape');
        }

        // Clic en la réplica (noviembre) cambia la misma casilla
        $c->set('vista', '11')->call('clic', $ob, 'P3');
        $this->assertNotSame('pendiente', DB::table('impuesto_estados')->where(['entidad_impuesto_id' => $ob, 'periodo' => 'P3'])->value('estado'));

        // Con noviembre + diciembre cuenta una sola vez
        DB::table('impuesto_estados')->where(['entidad_impuesto_id' => $ob, 'periodo' => 'P3'])->update(['estado' => 'pendiente']);
        $c->set('vista', '11,12')->call('refrescar');
        $this->assertSame(1, $c->viewData('cuenta')['pendiente']);
    }
}
