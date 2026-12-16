<?php

namespace App\Http\Controllers;

use App\Support\ColaTareas;
use Illuminate\Http\Request;

/**
 * API que usan los PCs trabajadores (Contabilidad/TrabajadorWeb/trabajador.py). Solo conexiones de salida
 * desde el PC. Cabecera X-Token = token del trabajador (se guarda hasheado en la tabla trabajadores).
 */
class TrabajadorApiController extends Controller
{
    protected function trabajador(Request $r): object
    {
        $t = ColaTareas::autenticar($r->header('X-Token'));
        abort_unless($t, 403);

        return $t;
    }

    /** Capacidades que el trabajador dice tener, recortadas a la lista cerrada del servidor. */
    protected function capacidades(Request $r): array
    {
        return array_values(array_intersect((array) $r->input('capacidades', []), array_keys(config('contabilidad.tareas_procesos', []))));
    }

    /** Latido + reserva: devuelve la siguiente tarea o null. */
    public function siguiente(Request $r)
    {
        $t = $this->trabajador($r);
        $cap = $this->capacidades($r);
        ColaTareas::latido($t, $cap);
        // «solo»: el trabajador pregunta por separado por las tareas de Claude (van en hilos aparte) y por las demás
        $solo = (array) $r->input('solo', []);
        $tarea = ColaTareas::reservar($t, $solo ? array_values(array_intersect($cap, $solo)) : $cap);

        return response()->json(['tarea' => $tarea ? [
            'id' => $tarea->id, 'proceso' => $tarea->proceso, 'parametros' => json_decode($tarea->parametros ?? '[]', true),
        ] : null]);
    }

    public function latido(Request $r)
    {
        $t = $this->trabajador($r);
        ColaTareas::latido($t, $this->capacidades($r));

        return response()->json(['ok' => true]);
    }

    public function log(Request $r, int $id)
    {
        $t = $this->trabajador($r);
        ColaTareas::latido($t, $this->capacidades($r) ?: (json_decode($t->capacidades ?? '[]', true) ?: []));

        return response()->json(['ok' => ColaTareas::anadirLog($id, $t->id, (string) $r->input('texto', ''))]);
    }

    /** El PC se baja un fichero que dejó la web para la tarea (los que ha subido el usuario en la pantalla). */
    public function entrada(Request $r, int $id, string $nombre)
    {
        $t = $this->trabajador($r);
        abort_unless(\Illuminate\Support\Facades\DB::table('tareas')->where('id', $id)->where('trabajador_id', $t->id)->where('estado', 'en_curso')->exists(), 404);
        $ruta = ColaTareas::carpetaEntradas($id).'/'.basename($nombre);
        abort_unless(is_file($ruta), 404);

        return response()->file($ruta);
    }

    /** El PC sube un fichero resultado de la tarea (cuerpo = el fichero; nombre en X-Nombre, en base64). */
    public function fichero(Request $r, int $id)
    {
        $t = $this->trabajador($r);
        abort_unless(\Illuminate\Support\Facades\DB::table('tareas')->where('id', $id)->where('trabajador_id', $t->id)->where('estado', 'en_curso')->exists(), 404);
        $nombre = basename(str_replace('\\', '/', (string) base64_decode((string) $r->header('X-Nombre'), true)));
        abort_if($nombre === '' || $nombre[0] === '.', 422, 'Nombre no válido');
        $dir = ColaTareas::carpetaFicheros($id);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir.'/'.$nombre, $r->getContent());
        $this->registrarJustificante($id, $dir.'/'.$nombre, $nombre);

        return response()->json(['ok' => true]);
    }

    /**
     * Justificante de una presentación en la AEAT (16-dic-2026): si la tarea dice dónde se guarda (justificante_dir/nombre) y el PC sube
     * ese PDF, entra ya en la casilla de Seguimiento (presentado), sin esperar a que se cierre la ventana ni a subirlo a mano.
     * Se registra con su ruta de OneDrive: la búsqueda de PDF no lo duplica.
     */
    protected function registrarJustificante(int $id, string $fichero, string $nombre): void
    {
        $p = json_decode((string) \Illuminate\Support\Facades\DB::table('tareas')->where('id', $id)->value('parametros'), true) ?: [];
        $base = preg_replace('/\.pdf$/i', '', (string) ($p['justificante_nombre'] ?? ''));
        if ($base === '' || empty($p['justificante_dir']) || ! str_starts_with($nombre, $base) || ! preg_match('/\.pdf$/i', $nombre)) {
            return;
        }
        \App\Support\ImpuestosPdfs::registrar(['ruta' => trim($p['justificante_dir'], '/').'/'.$nombre, 'tam' => filesize($fichero), 'mtime' => time()], $fichero);
    }

    public function fin(Request $r, int $id)
    {
        $t = $this->trabajador($r);
        $d = $r->validate(['ok' => 'required|boolean', 'resultado' => 'nullable|array', 'log' => 'nullable|string']);

        return response()->json(['ok' => ColaTareas::terminar($id, $t->id, (bool) $d['ok'], $d['resultado'] ?? null, (string) ($d['log'] ?? ''))]);
    }

    /** Tarea de la cola «claude.todo» que este trabajador tiene en curso, con su tarea del TO-DO. */
    protected function tareaClaude(Request $r, int $id): \App\Models\TodoTarea
    {
        $t = $this->trabajador($r);
        $cola = \Illuminate\Support\Facades\DB::table('tareas')->where('id', $id)->where('proceso', 'claude.todo')
            ->where('trabajador_id', $t->id)->where('estado', 'en_curso')->first();
        abort_unless($cola, 404);

        return \App\Models\TodoTarea::findOrFail((int) (json_decode($cola->parametros ?? '{}', true)['tarea_id'] ?? 0));
    }

    /** Lo que Claude tiene que hacer: la tarea del TO-DO con su hilo de respuestas. */
    public function todo(Request $r, int $id)
    {
        return response()->json(\App\Support\TodoClaude::detalle($this->tareaClaude($r, $id)));
    }

    /** Un fichero ANONIMIZADO de un documento de Confidencialidad ligado a la tarea del TO-DO que Claude tiene en curso (nunca el mapa ni el original). */
    public function anonimo(Request $r, int $id, int $doc, int $n)
    {
        $t = $this->tareaClaude($r, $id);
        $d = \App\Models\ConfidencialidadDoc::where('id', $doc)->where('tarea_id', $t->id)->whereIn('estado', ['borrador', 'listo'])->firstOrFail();
        $a = ($d->archivos ?? [])[$n] ?? null;
        abort_unless($a && preg_match('#^f\d+/[\w.-]+\.(jpg|png|txt|pdf)$#', $a), 404);
        $ruta = \App\Support\Confidencialidad::dir($d).'/'.$a;
        abort_unless(is_file($ruta), 404);

        return response()->file($ruta);
    }

    /** Resultado de una pasada de Claude: estado (hecha | bloqueada | en_curso), respuesta y uso. */
    public function todoResultado(Request $r, int $id)
    {
        $t = $this->tareaClaude($r, $id);
        $d = $r->validate([
            'estado' => 'nullable|in:hecha,bloqueada,en_curso', 'respuesta' => 'nullable|string|max:20000', 'alerta' => 'nullable|string|max:2000',
            'uso' => 'nullable|array', 'uso.coste_usd' => 'nullable|numeric', 'uso.turnos' => 'nullable|integer',
            'uso.tokens' => 'nullable|integer', 'uso.segundos' => 'nullable|integer', 'uso.ok' => 'nullable|boolean', 'uso.pc' => 'nullable|string',
        ]);
        \App\Support\TodoClaude::registrar($t, $d['estado'] ?? null, $d['respuesta'] ?? null, $d['uso'] ?? null, $d['alerta'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** Uso real del plan de Claude leído en un PC (`claude -p "/usage"`). */
    public function claudeUso(Request $r)
    {
        $t = $this->trabajador($r);
        $d = $r->validate([
            'sesion_pct' => 'nullable|integer|min:0|max:100', 'sesion_reinicia' => 'nullable|string|max:60',
            'semana_pct' => 'nullable|integer|min:0|max:100', 'semana_reinicia' => 'nullable|string|max:60',
        ]);
        \Illuminate\Support\Facades\DB::table('claude_uso')->updateOrInsert(['pc' => $t->nombre], $d + ['leido_at' => now(), 'updated_at' => now(), 'created_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** Estado de la sesión de Claude Code de un PC (`claude auth status`): avisa si caduca. */
    public function claudeSesion(Request $r)
    {
        $t = $this->trabajador($r);
        $d = $r->validate(['conectado' => 'required|boolean', 'expira' => 'nullable|date']);
        \App\Support\SesionClaude::informar($t->nombre, (bool) $d['conectado'], $d['expira'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** Copia diaria de la BD de mmcontrol: ¿está hecha hoy? (los trabajadores deciden si les toca hacerla) */
    public function mmcontrolBdEstado(Request $r)
    {
        $this->trabajador($r);

        return response()->json(['hecha_hoy' => \App\Support\BackupMmcontrol::hechaHoy()] + \App\Support\BackupMmcontrol::estado());
    }

    public function mmcontrolBdResultado(Request $r)
    {
        $t = $this->trabajador($r);
        $d = $r->validate(['ok' => 'required|boolean', 'mensaje' => 'nullable|string|max:2000']);
        \App\Support\BackupMmcontrol::registrar($t->nombre, (bool) $d['ok'], (string) ($d['mensaje'] ?? ''));

        return response()->json(['ok' => true]);
    }
}
