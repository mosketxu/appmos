<?php

namespace Tests\Feature;

use App\Http\Livewire\Contabilidad\FacturasOcr;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FacturasOcrMonedaTest extends TestCase
{
    public function test_convierte_a_euros_y_vuelve_atras(): void
    {
        Http::fake(['data-api.ecb.europa.eu/*' => Http::response("KEY,CURRENCY,TIME_PERIOD,OBS_VALUE\nx,USD,2026-11-30,1.25\n")]);
        $c = new FacturasOcr;
        $c->form = ['moneda' => 'USD', 'fecha_expedicion' => '2026-11-30', 'total' => '121.00', 'cuenta' => '', 'tipo' => 'R',
            'base_retencion' => '', 'cuota_retencion' => '', 'lineas' => [['base' => '100.00', 'pct' => '21', 'cuota' => '21.00']]];
        $this->assertSame(96.8, $c->propuestaCambio()['euros']);
        $c->convertirMoneda();
        $this->assertSame('96.80', $c->form['total']);
        $this->assertSame(['base' => '80.00', 'pct' => '21', 'cuota' => '16.80'], $c->form['lineas'][0]);
        $this->assertNull($c->propuestaCambio());
        $c->deshacerConversion();
        $this->assertSame('121.00', $c->form['total']);
        $this->assertSame('100.00', $c->form['lineas'][0]['base']);
    }

    public function test_la_vista_compila_sin_errores_de_sintaxis(): void
    {
        $php = app('blade.compiler')->compileString(file_get_contents(resource_path('views/livewire/contabilidad/facturas-ocr.blade.php')));
        token_get_all($php, TOKEN_PARSE);
        $this->assertStringContainsString('propuestaCambio', $php);
    }
}
