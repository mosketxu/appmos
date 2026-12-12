<?php

namespace Tests\Feature;

use App\Http\Livewire\Impuestos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Ver varios periodos a la vez con Ctrl+clic (5-dic-2026). */
class ImpuestosVariosPeriodosTest extends TestCase
{
    use RefreshDatabase;

    public function test_ctrl_clic_suma_y_quita_periodos(): void
    {
        $u = $this->adminUser(['activo' => 1]);
        $this->actingAs($u);

        $c = Livewire::test(Impuestos::class)
            ->call('elegirVista', 'T3')->assertSet('vista', 'T3')
            ->call('elegirVista', 'T1', true)->assertSet('vista', 'T1,T3')
            ->call('elegirVista', '06', true)->assertSet('vista', 'T1,T3,06')
            ->call('elegirVista', 'T3', true)->assertSet('vista', 'T1,06')
            ->call('elegirVista', '02')->assertSet('vista', '02')
            ->call('elegirVista', 'anio', true)->assertSet('vista', 'anio')
            ->set('vista', 'T9,T2,xx')->assertSet('vista', 'T2');
        $this->assertSame('T2', $u->fresh()->impuestos_filtros['vista']);
        $c->assertOk();

        Livewire::test(Impuestos::class)
            ->call('elegirVista', '02')->call('elegirVista', '05', false, true)->assertSet('vista', '02,03,04,05')
            ->call('elegirVista', '01', false, true)->assertSet('vista', '01,02')
            ->call('elegirVista', 'T1')->call('elegirVista', 'T3', false, true)->assertSet('vista', 'T1,T2,T3')
            ->call('elegirVista', '08', false, true)->assertSet('vista', '01,02,03,04,05,06,07,08')
            ->call('elegirVista', 'T4', true)->call('elegirVista', 'T2', false, true)->assertSet('vista', 'T2,T3,T4');

        // Botón «Anuales» (12-dic-2026): clic = solo anuales; Ctrl+clic lo suma o lo quita; Mayús+clic con él no hace rangos raros
        Livewire::test(Impuestos::class)
            ->call('elegirVista', 'A')->assertSet('vista', 'A')->assertOk()
            ->call('elegirVista', '03', true)->assertSet('vista', '03,A')
            ->call('elegirVista', 'A', true)->assertSet('vista', '03')
            ->call('elegirVista', 'A', false, true)->assertSet('vista', 'A')->assertOk();
    }
}
