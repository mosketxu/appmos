<?php

namespace Tests\Feature;

use App\Models\Entidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EntidadRepartoTest extends TestCase
{
    use RefreshDatabase;

    public function test_guarda_el_reparto_por_persona(): void
    {
        $e = Entidad::create(['entidad' => 'CLIENTE REPARTO', 'tipoiva' => 0.21]);
        $e->guardarReparto(['marta' => 0, 'susana' => 50, 'julia' => '50', 'otra' => 10]);
        $this->assertEqualsCanonicalizing(['susana' => 50.0, 'julia' => 50.0], $e->repartoMapa());
        $e->guardarReparto(['susana' => 100]);
        $this->assertSame(['susana' => 100.0], $e->repartoMapa());
        $e->guardarReparto([]);
        $this->assertSame([], $e->repartoMapa());
    }
}
