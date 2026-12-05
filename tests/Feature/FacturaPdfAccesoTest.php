<?php

namespace Tests\Feature;

use App\Models\Entidad;
use App\Models\User;
use App\Support\Accesos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Los PDF de facturas emitidas solo se ven con sesión y de las entidades propias (5-dic-2026). */
class FacturaPdfAccesoTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $permisos, array $entidades = []): User
    {
        static $n = 0;
        $id = DB::table('users')->insertGetId(['name' => 'F '.++$n, 'email' => "f{$n}@example.com", 'password' => 'x', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['facturacion.ver', 'entidades.todas'] as $p) {
            Permission::findOrCreate($p);
        }
        $u = User::find($id);
        $u->givePermissionTo($permisos);
        foreach ($entidades as $e) {
            DB::table('entidad_user')->insert(['entidad_id' => $e->id, 'user_id' => $id]);
        }
        Accesos::olvidar();

        return $u;
    }

    public function test_el_pdf_exige_sesion_permiso_y_entidad(): void
    {
        Storage::fake('public');
        $e = Entidad::withoutGlobalScopes()->forceCreate(['entidad' => 'Uno']);
        $ciclo = DB::table('ciclos')->insertGetId(['ciclo' => 'Mensual']);
        DB::table('facturacion')->insert(['ciclo_id' => $ciclo, 'entidad_id' => $e->id, 'ruta' => 'facturas/26/01', 'fichero' => 'a.pdf']);
        Storage::disk('public')->put('facturas/26/01/a.pdf', '%PDF-1.4');
        $url = '/storage/facturas/26/01/a.pdf';

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->usuario(['facturacion.ver'], [$e]))->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->usuario(['facturacion.ver']))->get($url)->assertNotFound();
        $this->actingAs($this->usuario([], [$e]))->get($url)->assertForbidden();
        $this->actingAs($this->usuario(['facturacion.ver', 'entidades.todas']))->get($url)->assertOk();
        $this->get('/storage/facturas/26/01/no.pdf')->assertNotFound();
    }

    public function test_apache_no_sirve_las_facturas_directamente(): void
    {
        $this->assertStringContainsString('RewriteRule ^/*storage/+facturas(/|$) index.php [L]', file_get_contents(public_path('.htaccess')));
    }
}
