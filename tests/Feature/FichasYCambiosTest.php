<?php

namespace Tests\Feature;

use App\Models\Cambio;
use App\Models\Entidad;
use App\Models\Ficha;
use App\Models\FichaPlantilla;
use App\Models\Pu;
use App\Models\User;
use App\Support\Accesos;
use App\Support\Cambios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Fichas de entidad y registro de cambios con «Deshacer» (4-dic-2026). */
class FichasYCambiosTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $permisos = ['entidades.ver', 'entidades.editar'], array $entidades = []): User
    {
        static $n = 0;
        $id = DB::table('users')->insertGetId(['name' => 'Usuario '.++$n, 'email' => "u{$n}@example.com", 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $u = User::find($id);
        foreach (['entidades.ver', 'entidades.editar', 'entidades.todas', 'entidades.altas'] as $p) {
            Permission::findOrCreate($p);
        }
        $u->givePermissionTo($permisos);
        foreach ($entidades as $e) {
            DB::table('entidad_user')->insert(['entidad_id' => $e->id, 'user_id' => $id]);
        }
        Accesos::olvidar();

        return $u;
    }

    private function entidad(string $nombre = 'Cliente Uno'): Entidad
    {
        return Entidad::withoutGlobalScopes()->forceCreate(['entidad' => $nombre]);
    }

    private function plantilla(): FichaPlantilla
    {
        return FichaPlantilla::create(['nombre' => 'Contrato', 'secciones' => FichaPlantilla::normalizar([
            ['nombre' => 'Renta', 'repetible' => true, 'campos' => [['etiqueta' => 'Desde', 'tipo' => 'fecha'], ['etiqueta' => 'Importe', 'tipo' => 'importe']]],
            ['nombre' => 'Cobro', 'campos' => [['etiqueta' => 'IBAN', 'tipo' => 'iban']]],
        ])]);
    }

    public function test_crear_editar_ver_y_deshacer_una_ficha(): void
    {
        $e = $this->entidad();
        $p = $this->plantilla();
        $u = $this->usuario(entidades: [$e]);
        $this->actingAs($u);

        $c = Livewire::test(\App\Http\Livewire\Fichas::class, ['entidad' => $e])
            ->call('nueva')->set('plantillaId', $p->id)->set('titulo', 'Local')
            ->set('sec.renta.0.importe', '100')->call('anadirFila', 'renta')->set('sec.renta.1.importe', '110')
            ->set('sec.cobro.0.iban', 'ES0000000000000000000000')
            ->call('guardar')->assertHasNoErrors();
        $f = Ficha::firstOrFail();
        $this->assertCount(2, $f->datos['sec']['renta']);
        $this->assertStringNotContainsString('ES0000', DB::table('fichas')->value('datos'), 'los datos van cifrados');
        $c->assertSee('ES0000000000000000000000')->assertDontSee('Desde');   // los campos vacíos no se ven

        Cambios::nuevoLote();
        $c->call('editar', $f->id)->set('sec.cobro.0.iban', 'ES1111')->call('guardar');
        $mod = Cambio::where('tipo', 'ficha')->where('accion', 'modificado')->firstOrFail();
        $this->assertSame($u->id, $mod->user_id);
        $this->assertContains(['Cobro › IBAN', 'ES0000000000000000000000', 'ES1111'], Cambios::detalle($mod));

        Livewire::test(\App\Http\Livewire\RegistroCambios::class, ['entidad' => $e])->assertSee('ES1111')->call('deshacer', $mod->id)->assertSet('error', '');
        $this->assertSame('ES0000000000000000000000', $f->fresh()->datos['sec']['cobro'][0]['iban']);

        Cambios::nuevoLote();
        $c->call('borrar', $f->id);
        $this->assertNull(Ficha::find($f->id));
        $this->assertNull(Cambios::deshacer(Cambio::where('tipo', 'ficha')->where('accion', 'borrado')->latest('id')->firstOrFail()));
        $this->assertNotNull(Ficha::find($f->id));
    }

    public function test_deshacer_avisa_si_se_volvio_a_tocar(): void
    {
        $e = $this->entidad();
        $this->actingAs($this->usuario(entidades: [$e]));
        $e->update(['tfno' => '1']);
        $primero = Cambio::latest('id')->first();
        $e->update(['tfno' => '2']);
        Livewire::test(\App\Http\Livewire\RegistroCambios::class, ['entidad' => $e])
            ->call('deshacer', $primero->id)->assertSet('confirmar', $primero->id)->assertSee('¿Estás seguro?')
            ->call('deshacer', $primero->id, true)->assertSet('confirmar', null);
        $this->assertNull(Entidad::find($e->id)->tfno);
    }

    public function test_borrar_una_pu_se_puede_deshacer_con_sus_adjuntos(): void
    {
        Storage::fake('local');
        $e = $this->entidad();
        $this->actingAs($this->usuario(entidades: [$e]));
        $c = Livewire::test(\App\Http\Livewire\Pu::class, ['entidad' => $e])->call('create')->set('editing.destino', 'Banco')
            ->set('nuevas', [UploadedFile::fake()->create('a.pdf', 5)])->call('save');
        $pu = Pu::firstOrFail();
        Cambios::nuevoLote();
        $c->call('delete', $pu->id);
        $this->assertSame(0, Pu::count());
        $this->assertNull(Cambios::deshacer(Cambio::where('tipo', 'pu')->where('accion', 'borrado')->firstOrFail()));
        $this->assertSame(1, Pu::firstOrFail()->adjuntos()->count());
        Storage::disk('local')->assertExists(Pu::first()->adjuntos->first()->ruta);
    }

    public function test_cada_uno_solo_lo_suyo_y_responsables_y_altas_solo_admin(): void
    {
        $mia = $this->entidad('Mía');
        $ajena = $this->entidad('Ajena');
        $ajena->update(['tfno' => '9']);
        $u = $this->usuario(entidades: [$mia]);
        $this->actingAs($u)->get(route('entidad.fichas', $mia->id))->assertOk();
        $this->get(route('entidad.fichas', $ajena->id))->assertNotFound();
        $this->get(route('entidad.cambios', $ajena->id))->assertNotFound();
        $this->get(route('entidad.cambios-todos'))->assertForbidden();
        $this->get(route('entidad.nueva', 'entidades'))->assertForbidden();
        $this->get(route('entidad.ficha-plantillas'))->assertOk();
        Livewire::test(\App\Http\Livewire\Ent::class, ['entidad' => $mia, 'ruta' => 'entidad.edit'])
            ->set('entidad.tfno', '555')->set('entidad.tipoiva', 0.21)->set('entidad.suma_id', 99)->call('save')->assertHasNoErrors();
        $this->assertSame('555', Entidad::find($mia->id)->tfno);
        $this->assertNull(Entidad::find($mia->id)->suma_id);
        $this->assertTrue(Cambio::where('entidad_id', $mia->id)->where('user_id', $u->id)->exists());
        Livewire::test(\App\Http\Livewire\Ents::class)->call('delete', $mia->id)->assertForbidden();
    }

    public function test_las_escrituras_directas_tambien_quedan_anotadas(): void
    {
        $e = $this->entidad();
        $this->actingAs($this->usuario(entidades: [$e]));
        Livewire::test(\App\Http\Livewire\EntidadImpuestos::class, ['entidadId' => $e->id])->call('marcar', 'redeme', true);
        $this->assertTrue(Cambio::where('tipo', 'entidad')->where('accion', 'modificado')->exists());
    }
}
