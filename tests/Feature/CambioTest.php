<?php

namespace Tests\Feature;

use App\Support\Cambio;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Cambio: tipo a la fecha (BCE, o la última publicación anterior) y fuente alternativa para lo que el BCE no cotiza. */
class CambioTest extends TestCase
{
    public function test_importes_a_la_espanola_y_a_la_inglesa(): void
    {
        $this->assertSame([1234.56, 1234.56, 1234.0, 12.5, 0.125, null], array_map([Cambio::class, 'importe'], ['1.234,56', '1,234.56', '1.234', '12,5', '0.125', 'abc']));
    }

    public function test_usa_la_ultima_publicacion_anterior_y_cruza_por_el_euro(): void
    {
        Cache::flush();
        Http::fake(['data-api.ecb.europa.eu/*' => Http::response("KEY,CURRENCY,TIME_PERIOD,OBS_VALUE\na,USD,2026-11-26,1.2\nb,GBP,2026-11-26,0.8\nc,USD,2026-11-27,1.25\nd,GBP,2026-11-27,0.75\n")]);

        $r = Cambio::tipo('USD', 'EUR', '2026-11-28');
        $this->assertSame(['2026-11-27', true], [$r['fecha'], $r['oficial']]);
        $this->assertEqualsWithDelta(0.8, $r['tipo'], 1e-9);
        $this->assertEqualsWithDelta(0.6, Cambio::tipo('USD', 'GBP', '2026-11-28')['tipo'], 1e-9);
    }

    public function test_lo_que_el_bce_no_cotiza_sale_de_la_otra_fuente_y_se_marca(): void
    {
        Cache::flush();
        Http::fake(['api.frankfurter.dev/*' => Http::response([['date' => '2026-11-28', 'base' => 'EUR', 'quote' => 'ARS', 'rate' => 1753.6]])]);

        $r = Cambio::tipo('EUR', 'ARS', '2026-11-28');
        $this->assertSame([1753.6, false], [$r['tipo'], $r['oficial']]);
        Http::assertSentCount(1);
    }
}
