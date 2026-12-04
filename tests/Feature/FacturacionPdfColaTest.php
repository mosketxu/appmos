<?php

namespace Tests\Feature;

use App\Http\Livewire\Contabilidad\FacturacionPdf;
use App\Support\ColaTareas;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** Facturación PDF (Suma/Balerga) en la web: el PDF viaja al PC trabajador, que lo procesa con su OneDrive. */
class FacturacionPdfColaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Storage::fake('local');   // los tests no escriben en storage/app real (en un PC es de www-data)
        config(['contabilidad.ejecucion_local' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'app.cipher' => 'AES-256-CBC']);
        \Tests\Support\TablasCola::crear();
        DB::table('users')->insert(['id' => 1]);
        $u = new \App\Models\User();
        $u->id = 1;
        $this->actingAs($u);
        $dir = sys_get_temp_dir().'/vistas_test_'.getmypid();
        @mkdir($dir.'/livewire/contabilidad', 0777, true);
        file_put_contents($dir.'/livewire/contabilidad/_subnav.blade.php', '');
        view()->getFinder()->prependLocation($dir);
        Livewire::component('menu', MenuFalsoFacturacion::class);
        $this->token = ColaTareas::crearTrabajador('PortalExomen');
    }

    protected function tearDown(): void
    {
        $b = function (string $d) use (&$b) {
            foreach (glob($d.'/*') ?: [] as $f) {
                is_dir($f) ? $b($f) : unlink($f);
            }
            @rmdir($d);
        };
        $b(storage_path('app/tareas'));
        parent::tearDown();
    }

    protected string $token;

    protected function trabajar(array $resultado): int
    {
        $h = ['X-Token' => $this->token];
        $t = $this->postJson('/api/trabajador/siguiente', ['capacidades' => ['pc.script']], $h)->assertOk()->json('tarea');
        $this->assertNotNull($t);
        $this->postJson("/api/trabajador/tareas/{$t['id']}/fin", ['ok' => true, 'resultado' => $resultado], $h)->assertOk();

        return $t['id'];
    }

    public function test_separar_y_enviar_pasan_por_el_pc(): void
    {
        $this->tablaEntidades();
        $c = Livewire::test(FacturacionPdf::class)
            ->set('archivo.Suma', UploadedFile::fake()->create('listado.pdf', 20, 'application/pdf'))
            ->call('separarPdf', 'Suma')
            ->assertSee('pedido a los PCs');
        $this->assertSame('vacio', $c->get('estado.Suma.fase'));   // aún no ha contestado el PC

        $t = DB::table('tareas')->where('proceso', 'pc.script')->first();
        $p = json_decode($t->parametros, true);
        $this->assertSame('facturacion', $p['grupo']);
        $this->assertSame(['--client', 'Suma', '--input', '{E0}', '--no-mail'], $p['pasos'][0]['args']);
        $this->assertSame('Suma/Entrada', $p['entradas'][0]['dir']);

        $this->trabajar(['ok' => true, 'pc' => 'PortalExomen', 'pasos' => [['script' => 'procesar_facturas.py', 'ok' => true, 'codigo' => 0,
            'salida' => '12 facturas separadas', 'ficheros' => [['ruta' => '/mnt/f/OneDrive/Facturas/2026-09', 'nombre' => '2026-09', 'subido' => false]]]]]);
        $c->call('revisarTareas')
            ->assertSet('estado.Suma.fase', 'separado')
            ->assertSee('12 facturas separadas');   // sin «Generadas N facturas» se ve tal cual

        $c->call('enviarCorreos', 'Suma')->call('enviarCorreos', 'Suma');   // envío real en dos pasos
        $p2 = json_decode(DB::table('tareas')->where('proceso', 'pc.script')->orderByDesc('id')->first()->parametros, true);
        $this->assertSame(['--client', 'Suma', '--input', '{E0}', '--send', '--destinatarios', '{E1}'], $p2['pasos'][0]['args']);
        $this->assertSame('Suma/_tmp', $p2['entradas'][1]['dir']);
        $this->trabajar(['ok' => true, 'pasos' => [['script' => 'procesar_facturas.py', 'ok' => true, 'codigo' => 0, 'salida' => 'enviados', 'ficheros' => []]]]);
        $c->call('revisarTareas')->assertSet('estado.Suma.fase', 'enviado');
    }

    public function test_regenerar_remesa_de_balerga_y_enlace_de_descarga(): void
    {
        $c = Livewire::test(FacturacionPdf::class, ['solo' => 'Balerga'])->set('remesaCobro', '2026-12-02')
            ->assertSee('Tratamiento de facturas')->assertSee('Remesa para el Banco Sabadell')->assertDontSee('Acciones PDF')
            ->call('regenerarRemesa');
        $p = json_decode(DB::table('tareas')->where('proceso', 'pc.script')->first()->parametros, true);
        $this->assertSame('remesa_balerga.py', $p['pasos'][0]['script']);
        $this->assertSame(['generar', '--cobro', '2026-12-02'], $p['pasos'][0]['args']);

        $tid = $this->trabajar(['ok' => true, 'pc' => 'PortalExomen', 'pasos' => [['script' => 'remesa_balerga.py', 'ok' => true, 'codigo' => 0,
            'salida' => "Remesa Balerga: 5 recibo(s), 23.784,28 €\nRESULT_FILE: /x/Remesa_Balerga_20261202.txt",
            'ficheros' => [['ruta' => '/x/Remesa_Balerga_20261202.txt', 'nombre' => 'Remesa_Balerga_20261202.txt', 'subido' => true]]]]]);
        $r = $c->instance()->remesaEstado();
        $this->assertSame('Remesa_Balerga_20261202.txt', $r['nombre']);
        $this->assertStringContainsString("/contabilidad/tarea-fichero/{$tid}/", (string) $r['enlace']);
        $this->assertStringNotContainsString('RESULT_FILE', $r['texto']);
    }

    public function test_suma_avisa_si_las_facturas_no_son_del_mes_elegido(): void
    {
        $c = Livewire::test(FacturacionPdf::class, ['solo' => 'Suma'])->set('mesSuma', '2026-11')
            ->set('archivo.Suma', UploadedFile::fake()->create('listado.pdf', 20, 'application/pdf'))->call('separarPdf', 'Suma');
        $this->trabajar(['ok' => true, 'pc' => 'PortalExomen', 'pasos' => [['script' => 'procesar_facturas.py', 'ok' => true, 'codigo' => 0,
            'salida' => "Carpeta de salida del batch: /x/Suma/Salida/2026-12\n6 facturas", 'ficheros' => []]]]);
        $c->call('revisarTareas')->assertSet('estado.Suma.mesLote', '2026-12')->assertSet('alarmaMes.lote', '2026-12')
            ->assertSee('Las facturas no son del mes elegido')->assertSee('Usar el mes 12/2026');
        $c->call('usarMesDelLote')->assertSet('mesSuma', '2026-12')->assertSet('alarmaMes', []);
        $c->set('mesSuma', '2026-11')->call('enviarCorreos', 'Suma')->assertSet('alarmaMes.lote', '2026-12');   // el envío queda parado hasta decidir
    }

    public function test_si_el_pc_falla_la_fase_no_avanza(): void
    {
        $c = Livewire::test(FacturacionPdf::class)
            ->set('archivo.Balerga', UploadedFile::fake()->create('l.pdf', 20, 'application/pdf'))
            ->call('separarPdf', 'Balerga');
        $this->trabajar(['ok' => false, 'pasos' => [['script' => 'procesar_facturas.py', 'ok' => false, 'codigo' => 1, 'salida' => 'no encuentro el PDF', 'ficheros' => []]]]);
        $c->call('revisarTareas')->assertSet('estado.Balerga.fase', 'vacio')->assertSee('código de salida 1');
    }

    public function test_cargar_destinatarios_lee_el_json_del_pc_sin_ensuciar_la_salida(): void
    {
        $c = Livewire::test(FacturacionPdf::class)->call('cargarDestinatarios', 'Balerga');
        $json = json_encode(['filas' => [['enviar' => true, 'cliente' => 'X', 'mail' => 'x@y.es', 'idioma' => '']], 'xlsx_path' => '/mnt/f/OneDrive/ToDO.xlsx', 'avisos' => []]);
        $this->trabajar(['ok' => true, 'pasos' => [['script' => 'herramientas/listar_destinatarios.py', 'ok' => true, 'codigo' => 0, 'salida' => $json, 'ficheros' => []]]]);
        $c->call('revisarTareas');
        $this->assertSame('F:\OneDrive\ToDO.xlsx', $c->get('destinatarios.Balerga.xlsxPathWindows'));
        $this->assertCount(1, $c->get('destinatarios.Balerga.filas'));
        $this->assertStringNotContainsString('filas', $c->get('salida'));
        $this->assertStringNotContainsString('pedido a los PCs', $c->get('salida'));
    }

    private function tablaEntidades(): void
    {
        Schema::dropIfExists('entidades');
        Schema::create('entidades', function ($t) {
            $t->id();
            foreach (['entidad', 'alias', 'nif', 'idioma', 'factura_mail', 'factura_cc', 'factura_bcc', 'factura_contacto', 'factura_sexo'] as $c) {
                $t->string($c)->nullable();
            }
            $t->boolean('enviar_factura')->default(false);
            $t->boolean('facturar')->default(true);
            $t->integer('estado')->default(1);
            $t->softDeletes();
            $t->timestamps();
        });
        DB::table('entidades')->insert([
            ['id' => 1, 'entidad' => 'Forza Andina Capital SL', 'nif' => 'B-11111111', 'enviar_factura' => false, 'factura_mail' => null],
            ['id' => 2, 'entidad' => 'Otra, S.L.', 'nif' => null, 'enviar_factura' => true, 'factura_mail' => 'a@otra.es'],
        ]);
    }

    public function test_las_facturas_del_lote_se_contrastan_con_entidades(): void
    {
        $this->tablaEntidades();
        $r = \App\Support\EnvioFacturas::pantalla(['dir' => '2026-11', 'facturas' => [
            ['empresa' => 'FORZA ANDINA CAPITAL, S.L.', 'cif' => 'ESB11111111'], ['empresa' => 'OTRA SL', 'cif' => ''], ['empresa' => 'Nadie SA', 'cif' => 'B22222222'],
        ]]);
        $this->assertSame(['Nadie SA'], $r['lote']['sin_entidad']);
        $this->assertSame(['FORZA ANDINA CAPITAL, S.L.'], $r['lote']['sin_envio']);
        $this->assertCount(2, array_filter($r['filas'], fn ($f) => $f['en_lote']));
        \App\Support\EnvioFacturas::guardar([1 => ['enviar' => '1', 'mail' => 'b@forza.es', 'cliente' => 'x']]);
        $this->assertSame('b@forza.es', collect(\App\Support\EnvioFacturas::paraTarea())->firstWhere('id', 1)['mail']);
    }

    public function test_suma_al_cargar_la_lista_ensena_solo_lo_que_se_va_a_enviar(): void
    {
        $this->tablaEntidades();
        $c = Livewire::test(FacturacionPdf::class, ['solo' => 'Suma'])->call('cargarDestinatarios', 'Suma');
        $json = json_encode(['lote' => ['dir' => '2026-11', 'pdfs' => 2, 'facturas' => [['empresa' => 'OTRA SL', 'cif' => ''], ['empresa' => 'Forza Andina Capital SL', 'cif' => 'B11111111']]], 'avisos' => []]);
        $this->trabajar(['ok' => true, 'pasos' => [['script' => 'herramientas/listar_destinatarios.py', 'ok' => true, 'codigo' => 0, 'salida' => $json, 'ficheros' => []]]]);
        $c->call('revisarTareas')->assertSet('soloLote.Suma', true)->assertSet('filtroEnviar.Suma', 'si');
        $this->assertCount(1, $c->instance()->destinatariosFiltrados['Suma']);
    }

    public function test_la_salida_de_facturas_dice_ok_o_solo_lo_que_falla(): void
    {
        $bien = "===== x =====\n53 paginas\nGeneradas 52 facturas en /x\n  16 correo(s) enviado(s).\n  AVISO: 36 PDF(s) sin destinatario en Appmos > Entidades.\n  Durcal -> Durcal 2026\ncopias: 16 enviada(s) copiada(s).";
        $this->assertSame('✅ OK · 16 correo(s) enviado(s)', \App\Support\ResumenSalida::de($bien));
        $mal = \App\Support\ResumenSalida::de($bien."\n  ACME  ->  NO copiada a Z:\\x: sin acceso\n  ERROR: 1 correo(s) fallaron.");
        $this->assertStringContainsString('NO copiada', $mal);
        $this->assertStringNotContainsString('Durcal', $mal);
        $this->assertSame('pedido a los PCs', \App\Support\ResumenSalida::de('pedido a los PCs'));
    }

    public function test_generico_acepta_pdf_con_cabeceras_delante_y_las_quita(): void
    {
        $f = UploadedFile::fake()->createWithContent('2600245.pdf', "date: Tue, 28 Jul 2026\r\nfrom: x\r\n\r\n%PDF-1.4\n%%EOF\n");
        $c = Livewire::test(FacturacionPdf::class)->set('nuevoArchivoGenerico', $f)->assertHasNoErrors();
        $arch = $c->get('archivosGenerico');
        $this->assertCount(1, $arch);
        $this->assertSame('2600245.pdf', $arch[0]['nombre']);
        $this->assertStringStartsWith('%PDF-', file_get_contents($arch[0]['ruta']));
    }

    public function test_el_control_sale_de_las_facturas_y_el_envio_va_en_dos_clics(): void
    {
        $this->tablaEntidades();
        Schema::table('entidades', fn ($t) => $t->string('codigo_cliente')->nullable());
        DB::table('trabajadores')->update(['activo' => true, 'ultimo_latido' => now()]);
        $c = new class extends FacturacionPdf
        {
            protected function entidadesControl(): array { return []; }

            protected function personasReparto(): array { return []; }

            protected function ajustesParaTarea(): array { return []; }
        };
        $c->mesSuma = '2026-11';
        $c->generarControl();
        $t = DB::table('tareas')->where('proceso', 'pc.control_facturacion')->first();
        $p = json_decode($t->parametros, true);
        $this->assertSame('2026-11', $p['periodo']);
        $this->assertArrayNotHasKey('entrada', $p);
        $this->assertFileExists(ColaTareas::carpetaEntradas($t->id).'/clientes.json');

        DB::table('tareas')->update(['estado' => 'ok']);
        $c->enviarControl();
        $this->assertSame(1, DB::table('tareas')->count());   // el primer clic solo pide confirmación
        $c->enviarControl();
        $this->assertSame('enviar', json_decode(DB::table('tareas')->orderByDesc('id')->first()->parametros, true)['accion']);
    }
}

class MenuFalsoFacturacion extends \Livewire\Component
{
    public $entidad;
    public $ruta;

    public function render()
    {
        return '<div></div>';
    }
}
