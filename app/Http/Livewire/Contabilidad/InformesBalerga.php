<?php

namespace App\Http\Livewire\Contabilidad;

use App\Models\Entidad;
use App\Support\Anio;
use App\Support\ColaTareas;
use App\Support\FicherosBase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Livewire\Component;

/**
 * Informes de Balerga (4-nov-2026, Proc.Mensuales; clave informes_balerga). Albena (Balerga Digital) pidió el 26-oct: cada mes un resumen de
 * alquileres facturados, cobrados y pendientes de cobro + principales gastos, y cada trimestre un P&L detallado. Esta pantalla dice qué ficheros
 * de SAGE hay que subir y los recibe en los ficheros base centrales de la entidad (mayor, sumas y saldos, P&G, balance). La generación del
 * informe se genera con el botón «Generar informe» (1-dic-2026: un PC ejecuta Balerga/informe_mensual.py) y antes avisa, con una alarma propia (no del
 * navegador), si falta algún fichero o parece anterior al cierre del mes. Ver Contabilidad/Balerga/PLAN.md.
 */
class InformesBalerga extends Component
{
    public const CLAVE = 'informes_balerga';
    public const NIF = 'B21740998';

    /** Mes que se informa (AAAA-MM); por defecto el mes anterior. */
    public string $periodo = '';

    /** Al subir un fichero, se vuelve a mirar qué hay (si no, el cuadro de «falta subirlo» se queda desfasado). */
    protected $listeners = ['ficheros-base-cambiados' => '$refresh'];

    public function mount(): void
    {
        $this->periodo = now()->subMonth()->format('Y-m');
    }

    protected function puede(): bool
    {
        $u = auth()->user();

        return $u && $u->can('contabilidad.procesosmensuales') && $u->can('proceso.pm.'.self::CLAVE);
    }

    protected function entidad(): ?Entidad
    {
        return Entidad::where('nif', self::NIF)->first() ?? Entidad::where('entidad', 'like', '%alerga%')->orderBy('id')->first();
    }

    /** Alarma propia (ventana de Appmos) antes de procesar: ['titulo', 'lineas' => [], 'bloquea' => bool]; vacía = sin alarma. */
    public array $alarma = [];

    /** true cuando se muestra dentro de Acciones PDF → Balerga (la explicación ⓘ va junto al título de esa tarjeta). */
    public bool $embebido = false;

    public string $aviso = '';

    /** Qué falta o parece desfasado para informar $periodo: [bloquea, lineas]. */
    protected function revisarFicheros(Entidad $ent): array
    {
        $mes = (int) substr($this->periodo, 5);
        $cierre = strtotime(date('Y-m-01', strtotime($this->periodo.'-01 +1 month')));   // el mayor tiene que ser de después de acabar el mes
        $bloquea = false;
        $lineas = [];
        $mayor = FicherosBase::ultimo((int) $ent->id, 'mayor');
        if (! $mayor) {
            $bloquea = true;
            $lineas[] = '📒 Mayor: no hay ninguno subido.';
        } elseif ($mayor['fecha'] < $cierre) {
            $lineas[] = '📒 Mayor: «'.$mayor['nombre'].'» se subió el '.date('d/m/Y', $mayor['fecha']).', antes de acabar el mes que se informa: puede no incluirlo entero.';
        }
        $sys = FicherosBase::ultimo((int) $ent->id, 'sys', $this->periodo);
        if (! $sys) {
            $bloquea = true;
            $lineas[] = '⚖️ Sumas y saldos de '.$this->periodo.': no hay ninguno subido (el que subas debe llegar a ese mes).';
        } elseif ($sys['fecha'] < $cierre) {
            $lineas[] = '⚖️ Sumas y saldos: «'.$sys['nombre'].'» se subió el '.date('d/m/Y', $sys['fecha']).', antes de acabar el mes: puede no estar al cierre.';
        }
        if ($mes % 3 === 0 && ! FicherosBase::ultimo((int) $ent->id, 'pyg', $this->periodo)) {
            $lineas[] = '📈 Pérdidas y ganancias: es cierre de trimestre y no hay ninguno subido (se genera igual, pero el P&L trimestral saldrá sin cuadrar).';
        }

        return [$bloquea, $lineas];
    }

    public function cerrarAlarma(): void
    {
        $this->alarma = [];
    }

    /** «Generar informe»: revisa los ficheros (alarma propia) y pide a un PC que ejecute informe_mensual.py. */
    public function procesar(bool $forzar = false): void
    {
        $this->aviso = '';
        $ent = $this->puede() ? $this->entidad() : null;
        if (! $ent || ! preg_match('/^\d{4}-\d{2}$/', $this->periodo)) {
            return;
        }
        [$bloquea, $lineas] = $this->revisarFicheros($ent);
        if ($bloquea || ($lineas && ! $forzar)) {
            $this->alarma = ['titulo' => $bloquea ? 'Faltan ficheros para el informe de '.$this->periodo : 'Revisa estos ficheros antes de generar el informe', 'lineas' => $lineas, 'bloquea' => $bloquea];

            return;
        }
        $this->alarma = [];
        if (! Schema::hasTable('tareas') || ! Schema::hasTable('trabajadores')) {
            $this->aviso = '⚠️ La cola de tareas no está disponible en este servidor.';

            return;
        }
        if ($this->estadoInforme()['enCurso']) {
            $this->aviso = 'Ya hay un informe en marcha.';

            return;
        }
        if (DB::table('trabajadores')->where('activo', true)->where('ultimo_latido', '>=', now()->subSeconds(ColaTareas::LATIDO_MAX))->count() === 0) {
            $this->alarma = ['titulo' => 'No hay ningún PC trabajador conectado', 'lineas' => ['El informe lo prepara un PC (miniServ, AlexMiniPC o PortalExomen) y ahora ninguno da señales. Inténtalo cuando alguno esté encendido.'], 'bloquea' => true];

            return;
        }
        ColaTareas::crear('pc.script', ['grupo' => 'balerga', 'pasos' => [['script' => 'informe_mensual.py', 'args' => [$this->periodo], 'timeout' => 300]]],
            ColaTareas::pcElegido() ?: null, auth()->id(), null, ColaTareas::preferido('balerga'));
    }

    /** Última generación del informe: en curso, resumen y enlace de descarga (persiste aunque se recargue la página). */
    public function estadoInforme(): array
    {
        $r = ['enCurso' => false, 'ok' => null, 'texto' => '', 'nombre' => '', 'enlace' => null, 'fecha' => ''];
        if (! Schema::hasTable('tareas')) {
            return $r;
        }
        $t = DB::table('tareas')->where('proceso', 'pc.script')->where('parametros', 'like', '%informe_mensual.py%')->orderByDesc('id')->first(['id', 'estado', 'resultado', 'created_at']);
        if (! $t) {
            return $r;
        }
        $r['enCurso'] = in_array($t->estado, ['pendiente', 'en_curso', 'preparando'], true);
        $r['fecha'] = date('d/m/Y H:i', strtotime((string) $t->created_at));
        foreach ((json_decode((string) $t->resultado, true) ?: [])['pasos'] ?? [] as $p) {
            if (($p['script'] ?? '') !== 'informe_mensual.py') {
                continue;
            }
            $r['ok'] = ! empty($p['ok']);
            $r['texto'] = trim(preg_replace('/^RESULT_FILE:.*$/m', '', (string) ($p['salida'] ?? '')));
            foreach ($p['ficheros'] ?? [] as $f) {
                if (! empty($f['subido'])) {
                    $r['nombre'] = (string) $f['nombre'];
                    $r['enlace'] = URL::temporarySignedRoute('contabilidad.tarea-fichero', now()->addHours(2), ['id' => $t->id, 'nombre' => $r['nombre']]);
                }
            }
        }

        return $r;
    }

    public function render()
    {
        $puede = $this->puede();
        $ent = $puede ? $this->entidad() : null;
        $valido = (bool) preg_match('/^\d{4}-\d{2}$/', $this->periodo);
        $mes = $valido ? (int) substr($this->periodo, 5) : 0;
        $estado = [];
        if ($ent && $valido) {
            $inicioMesActual = strtotime(now()->startOfMonth()->toDateString());
            $mayor = FicherosBase::ultimo((int) $ent->id, 'mayor');
            $estado['mayor'] = ['ultimo' => $mayor, 'antiguo' => $mayor && $mayor['fecha'] < $inicioMesActual];
            foreach (['sys', 'pyg', 'balance'] as $t) {
                $estado[$t] = ['ultimo' => FicherosBase::ultimo((int) $ent->id, $t, $this->periodo), 'antiguo' => false];
            }
        }

        return view('livewire.contabilidad.informes-balerga', [
            'puede' => $puede, 'ent' => $ent, 'valido' => $valido, 'estado' => $estado, 'informe' => $puede ? $this->estadoInforme() : null,
            'trimestre' => $valido && $mes % 3 === 0 ? intdiv($mes, 3) : null,
            'anio' => $valido ? (int) substr($this->periodo, 0, 4) : Anio::actual(),
        ]);
    }
}
