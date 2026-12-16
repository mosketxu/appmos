<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Cola de tareas web -> PCs trabajadores. Solo se aceptan procesos de la lista cerrada
 * config('contabilidad.tareas_procesos'); el trabajador tampoco ejecuta nada que no conozca.
 */
class ColaTareas
{
    /** Segundos sin latido tras los cuales una tarea «en curso» se da por perdida y vuelve a la cola. */
    public const LATIDO_MAX = 120;

    /** Minutos durante los que el PC que hizo la última tarea FIQ sigue siendo el «preferido» para la siguiente. */
    public const PREFERIDO_MIN = 15;

    /** Minutos que una tarea fijada a un PC espera a que vuelva antes de que la coja un PC de relevo (pc_grupos.<grupo>.relevo). */
    public const RELEVO_MIN = 3;

    /**
     * $estado 'preparando': la tarea aún no la coge nadie (la web está dejando los ficheros de entrada); se libera con liberar().
     */
    public static function crear(string $proceso, array $parametros = [], ?string $destino = null, ?int $userId = null, $noAntesDe = null, ?string $preferido = null, string $estado = 'pendiente'): int
    {
        abort_unless(array_key_exists($proceso, config('contabilidad.tareas_procesos', [])), 422, 'Proceso no permitido');
        if ($proceso === 'pc.facturasocr') {
            abort_unless(preg_match('/^[A-Za-z0-9 _.-]+$/', (string) ($parametros['cliente'] ?? '')), 422, 'Cliente no válido');
        }
        if ($proceso === 'pc.limpieza') {
            abort_unless(is_int($parametros['dias'] ?? null) && $parametros['dias'] >= 0 && $parametros['dias'] <= 365 && is_bool($parametros['borrar'] ?? null), 422, 'Limpieza no válida');
        }
        if ($proceso === 'pc.prefacturacion') {
            abort_unless(in_array($parametros['accion'] ?? null, ['generar', 'enviar'], true) && is_int($parametros['mes'] ?? null) && $parametros['mes'] >= 1 && $parametros['mes'] <= 12 && (! isset($parametros['anio']) || (is_int($parametros['anio']) && $parametros['anio'] >= 2020 && $parametros['anio'] <= 2100)), 422, 'Prefacturación no válida');
        }
        if ($proceso === 'pc.whatsapp') {
            abort_unless(preg_match('/^[a-z0-9-]{1,60}$/', (string) ($parametros['clave'] ?? '')) && preg_match('/^[A-Za-z0-9 _.-]{1,60}$/', (string) ($parametros['carpeta'] ?? '')), 422, 'Chat no válido');
        }
        if (in_array($proceso, ['pc.script', 'pc.estado', 'pc.fichero'], true)) {
            $grupo = config('contabilidad.pc_grupos.'.($parametros['grupo'] ?? ''));
            abort_unless(is_array($grupo), 422, 'Grupo no permitido');
            foreach ((array) ($parametros['pasos'] ?? []) as $paso) {
                abort_unless(in_array($paso['script'] ?? null, $grupo['scripts'], true), 422, 'Script no permitido');
                abort_unless(collect($paso['args'] ?? [])->every(fn ($a) => is_scalar($a)), 422, 'Argumentos no válidos');
            }
            foreach ((array) ($parametros['entradas'] ?? []) as $e) {
                abort_unless(self::rutaRelativaSegura((string) ($e['dir'] ?? '')) && basename((string) ($e['nombre'] ?? '')) !== '', 422, 'Entrada no válida');
            }
            if ($proceso === 'pc.fichero') {
                abort_unless(self::rutaRelativaSegura((string) ($parametros['relativa'] ?? '')), 422, 'Ruta no válida');
            }
        }

        return DB::table('tareas')->insertGetId([
            'proceso' => $proceso, 'parametros' => json_encode($parametros, JSON_UNESCAPED_UNICODE), 'destino' => $destino, 'no_antes_de' => $noAntesDe,
            'preferido' => $preferido, 'estado' => $estado, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Ruta relativa a la carpeta de un grupo: sin «..», sin rutas absolutas ni unidades de Windows. */
    public static function rutaRelativaSegura(string $r): bool
    {
        return $r !== '' && ! str_starts_with($r, '/') && ! str_starts_with($r, '\\') && ! preg_match('/^[A-Za-z]:/', $r)
            && ! in_array('..', preg_split('#[/\\\\]#', $r), true);
    }

    /** La tarea estaba «preparando» (la web subía los ficheros de entrada): ya la pueden coger los PCs. */
    public static function liberar(int $id): void
    {
        DB::table('tareas')->where('id', $id)->where('estado', 'preparando')->update(['estado' => 'pendiente', 'updated_at' => now()]);
    }

    /**
     * PC que hizo la última tarea FIQ hace poco y sigue conectado: los pasos encadenados de un proceso van mejor
     * al mismo PC (OneDrive tarda en sincronizar el fichero que acaba de dejar el otro).
     */
    public static function preferido(string $grupo = 'fiq'): ?string
    {
        $t = DB::table('tareas')->join('trabajadores', 'trabajadores.id', '=', 'tareas.trabajador_id')
            ->where('tareas.proceso', 'pc.script')->where('tareas.estado', 'ok')
            ->where('tareas.parametros', 'like', '%"grupo":"'.$grupo.'"%')
            ->where('tareas.terminada_at', '>=', now()->subMinutes(self::PREFERIDO_MIN))
            ->where('trabajadores.ultimo_latido', '>=', now()->subSeconds(self::LATIDO_MAX))
            ->orderByDesc('tareas.id')->first(['trabajadores.nombre']);

        return $t->nombre ?? null;
    }

    /**
     * PC elegido en el selector «Ejecutar en» de la barra de menú (cookie `appmos_pc` de ESTE navegador): lo que se lance desde Appmos se ejecuta ahí,
     * con su Outlook, su OneDrive y sus ventanas. null = automático (el PC de cada proceso o el que esté libre). Solo vale si es un trabajador
     * dado de alta y con señales recientes; si no, se ignora y manda el reparto normal (con su relevo).
     */
    public static function pcElegido(): ?string
    {
        try {
            $n = trim((string) request()->cookie('appmos_pc'));
            if ($n === '' || ! preg_match('/^[A-Za-z0-9 _.-]{1,60}$/', $n)) {
                return null;
            }
            $vivo = DB::table('trabajadores')->where('nombre', $n)->where('activo', true)
                ->where('ultimo_latido', '>=', now()->subSeconds(self::LATIDO_MAX))->exists();

            return $vivo ? $n : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function estado(string $clave): mixed
    {
        $v = DB::table('estado_procesos')->where('clave', $clave)->value('valor');

        return $v === null ? null : json_decode($v, true);
    }

    public static function guardarEstado(string $clave, mixed $valor, ?string $origen = null): void
    {
        DB::table('estado_procesos')->updateOrInsert(['clave' => $clave],
            ['valor' => json_encode($valor, JSON_UNESCAPED_UNICODE), 'origen' => $origen, 'updated_at' => now(), 'created_at' => now()]);
    }

    /** Carpeta donde se guardan los ficheros que subió el PC al terminar una tarea. */
    public static function carpetaFicheros(int $tareaId): string
    {
        return storage_path('app/tareas/'.$tareaId);
    }

    /** Ficheros que la web deja para el PC antes de la tarea (los que ha subido el usuario). */
    public static function carpetaEntradas(int $tareaId): string
    {
        return storage_path('app/tareas/'.$tareaId.'/entrada');
    }

    /** Alta de un trabajador; devuelve el token en claro (solo se ve esta vez). */
    public static function crearTrabajador(string $nombre): string
    {
        $token = bin2hex(random_bytes(24));
        DB::table('trabajadores')->updateOrInsert(['nombre' => $nombre],
            ['token_hash' => hash('sha256', $token), 'activo' => true, 'updated_at' => now(), 'created_at' => now()]);

        return $token;
    }

    public static function autenticar(?string $token): ?object
    {
        if (! $token) {
            return null;
        }

        return DB::table('trabajadores')->where('token_hash', hash('sha256', $token))->where('activo', true)->first();
    }

    public static function latido(object $t, array $capacidades): void
    {
        if (! empty($t->silenciado_at)) {   // estaba apagado a propósito y ha vuelto: se reactiva la vigilancia
            VigilanciaTrabajadores::reactivar($t);
        }
        DB::table('trabajadores')->where('id', $t->id)
            ->update(['ultimo_latido' => now(), 'capacidades' => json_encode(array_values($capacidades)), 'updated_at' => now()]);
        VigilanciaTrabajadores::revisar();   // avisa si OTRO PC lleva rato sin dar señales (como mucho una vez por minuto)
    }

    /** Las tareas «en curso» de un trabajador que dejó de dar señales vuelven a la cola. */
    public static function recuperarPerdidas(): int
    {
        // «preparando» (la web iba a dejar ficheros de entrada y no llegó a liberarla): se descarta a los 10 min
        DB::table('tareas')->where('estado', 'preparando')->where('created_at', '<', now()->subMinutes(10))
            ->update(['estado' => 'cancelada', 'updated_at' => now()]);
        $limite = now()->subSeconds(self::LATIDO_MAX);
        $ids = DB::table('tareas')->join('trabajadores', 'trabajadores.id', '=', 'tareas.trabajador_id')
            ->where('tareas.estado', 'en_curso')
            ->where(fn ($q) => $q->whereNull('trabajadores.ultimo_latido')->orWhere('trabajadores.ultimo_latido', '<', $limite))
            ->pluck('tareas.id');
        if ($ids->isEmpty()) {
            return 0;
        }
        // Días de cortesía (14-dic-2026): firma ante la AEAT; una tarea perdida NO se repite sola, se deja en error para revisarla
        DB::table('tareas')->whereIn('id', $ids)->where('estado', 'en_curso')->where('proceso', 'pc.cortesia')
            ->update(['estado' => 'error', 'terminada_at' => now(), 'updated_at' => now()]);

        return DB::table('tareas')->whereIn('id', $ids)->where('estado', 'en_curso')->update([
            'estado' => 'pendiente', 'trabajador_id' => null, 'iniciada_at' => null, 'updated_at' => now(),
        ]);
    }

    /** Reserva atómica de la tarea pendiente más antigua que este trabajador sepa hacer. */
    public static function reservar(object $t, array $capacidades): ?object
    {
        self::recuperarPerdidas();

        return DB::transaction(function () use ($t, $capacidades) {
            $q = DB::table('tareas')->where('estado', 'pendiente')
                ->whereIn('proceso', $capacidades)
                ->where(function ($q) use ($t) {
                    $q->whereNull('destino')->orWhere('destino', $t->nombre);
                    // Relevo general (4-oct-2026): lo fijado a un PC (el de FACTURASOCR_PC, NETEGES_PC... o el elegido en el selector) que lleva ≥3 min sin señales
                    // lo coge cualquier otro PC que sepa hacerlo (Alex no trabaja en los dos a la vez; Neteges ya hace pull/push de la base por git)
                    $q->orWhere(fn ($r) => $r->whereNotNull('destino')
                        ->where('parametros', 'not like', '%"grupo":"fiq"%')   // los de FIQ siguen sin relevo (decisión anterior); los demás sí
                        ->whereNotIn('proceso', ['pc.aeat_349', 'pc.aeat_111', 'pc.cortesia'])   // M349: Edge con ventana en el PC de quien lo lanza (17-oct-2026); en otro PC no hay nadie para elegir el certificado
                        ->where('created_at', '<=', now()->subMinutes(self::RELEVO_MIN))
                        ->whereNotIn('destino', DB::table('trabajadores')->where('ultimo_latido', '>=', now()->subSeconds(self::LATIDO_MAX))->select('nombre')));
                    // Relevo del traspaso de Facturas OCR al OneDrive (fijado a FACTURASOCR_PC): si ese PC no da señales, lo hace el de relevo
                    if (in_array($t->nombre, (array) config('contabilidad.facturasocr_relevo', []), true)) {
                        $q->orWhere(fn ($r) => $r->where('proceso', 'pc.facturasocr')
                            ->where('created_at', '<=', now()->subMinutes(self::RELEVO_MIN))
                            ->whereNotIn('destino', DB::table('trabajadores')->where('ultimo_latido', '>=', now()->subSeconds(self::LATIDO_MAX))->select('nombre')));
                    }
                    // Relevo: lo fijado a otro PC (p. ej. Neteges y Durcal a AlexMiniPC) lo hace este si ese PC no da señales y la tarea lleva esperando
                    foreach (config('contabilidad.pc_grupos', []) as $grupo => $g) {
                        if (in_array($t->nombre, (array) ($g['relevo'] ?? []), true)) {
                            $q->orWhere(fn ($r) => $r->where('parametros', 'like', '%"grupo":"'.$grupo.'"%')
                                ->where('created_at', '<=', now()->subMinutes(self::RELEVO_MIN))
                                ->whereNotIn('destino', DB::table('trabajadores')->where('ultimo_latido', '>=', now()->subSeconds(self::LATIDO_MAX))->select('nombre')));
                        }
                    }
                })
                ->where(function ($q) {
                    // Grupos «exclusivos» (Neteges, Durcal: escriben en una base/OneDrive que no admite dos PCs a la vez): si ya hay una tarea
                    // del grupo en curso en un PC que sigue dando señales, no se entrega otra a nadie hasta que termine.
                    foreach (config('contabilidad.pc_grupos', []) as $grupo => $g) {
                        if (! empty($g['exclusivo'])) {
                            $like = '%"grupo":"'.$grupo.'"%';
                            $q->whereRaw('not (tareas.parametros like ? and exists (select 1 from tareas t2 join trabajadores w on w.id = t2.trabajador_id '
                                .'where t2.estado = ? and t2.parametros like ? and w.ultimo_latido >= ?))',
                                [$like, 'en_curso', $like, now()->subSeconds(self::LATIDO_MAX)->toDateTimeString()]);
                        }
                    }
                })
                ->where(fn ($q) => $q->whereNull('preferido')->orWhere('preferido', $t->nombre)
                    ->orWhereNotIn('preferido', DB::table('trabajadores')->where('ultimo_latido', '>=', now()->subSeconds(self::LATIDO_MAX))->select('nombre')))
                ->where(fn ($q) => $q->whereNull('no_antes_de')->orWhere('no_antes_de', '<=', now()))
                // las de Claude, por la prioridad que Alex les ha dado en su lista del TO-DO (después de los procesos normales)
                ->orderByRaw("case when proceso = 'claude.todo' then 1 else 0 end")
                ->orderByRaw("coalesce((select p.orden from todo_tarea_user p join users u on u.id = p.user_id and u.name = 'Claude' and u.email is null where p.tarea_id = json_extract(tareas.parametros, '$.tarea_id')), 999999)")
                ->orderBy('id')->lockForUpdate();
            // Tareas de Claude: nada si está en pausa general o se ha llegado al tope del día; y las pausadas una a una no salen
            if (! TodoClaude::permitido()) {
                $q->where('proceso', '!=', 'claude.todo');
            } else {
                $q->where(fn ($w) => $w->where('proceso', '!=', 'claude.todo')->orWhereRaw(
                    "not exists (select 1 from todo_tareas tt where tt.id = json_extract(tareas.parametros, '$.tarea_id') and tt.claude_pausada = 1)"));
            }
            // Tareas de Claude: el PC principal primero; el secundario si el principal no da señales o la tarea espera >10 min
            $principal = config('contabilidad.claude_todo_primario');
            if ($principal && $t->nombre !== $principal) {
                $latido = DB::table('trabajadores')->where('nombre', $principal)->where('activo', true)->value('ultimo_latido');
                $vivo = $latido && \Illuminate\Support\Carbon::parse($latido)->gt(now()->subSeconds(self::LATIDO_MAX));
                if ($vivo) {
                    $q->where(fn ($w) => $w->where('proceso', '!=', 'claude.todo')->orWhere('created_at', '<=', now()->subMinutes(10)));
                }
            }
            $tarea = $q->first();
            if (! $tarea) {
                return null;
            }
            $n = DB::table('tareas')->where('id', $tarea->id)->where('estado', 'pendiente')
                ->update(['estado' => 'en_curso', 'trabajador_id' => $t->id, 'iniciada_at' => now(), 'updated_at' => now()]);

            return $n ? DB::table('tareas')->find($tarea->id) : null;
        });
    }

    public static function anadirLog(int $id, int $trabajadorId, string $texto): bool
    {
        $tarea = DB::table('tareas')->where('id', $id)->where('trabajador_id', $trabajadorId)->where('estado', 'en_curso')->first();
        if (! $tarea) {
            return false;
        }
        $nuevo = mb_substr(($tarea->log ?? '').$texto, -60000);
        DB::table('tareas')->where('id', $id)->update(['log' => $nuevo, 'updated_at' => now()]);

        // true = la tarea sigue en curso. No se usa el nº de filas cambiadas: con texto vacío en el mismo segundo MySQL
        // da 0 y el PC creía que la habían cancelado (16-oct-2026: dos subidas a Anaplan cortadas en la 6/10 y la 8/10).
        return true;
    }

    /** Cierra la tarea y ejecuta, si lo hay, el efecto del lado servidor (p. ej. guardar el escaneo de certificados). */
    public static function terminar(int $id, int $trabajadorId, bool $ok, ?array $resultado, string $log = ''): bool
    {
        $tarea = DB::table('tareas')->where('id', $id)->where('trabajador_id', $trabajadorId)->where('estado', 'en_curso')->first();
        if (! $tarea) {
            return false;
        }
        $extra = '';
        if ($ok && $tarea->proceso === 'certificados.escanear' && is_array($resultado)) {
            try {
                DB::table('certificados_escaneos')->updateOrInsert(['pc' => $resultado['pc']],
                    ['escaneado' => $resultado['escaneado'], 'certs' => json_encode($resultado['certs'], JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()]);
            } catch (\Throwable $e) {
                $ok = false;
                $extra = "\nNo se pudo guardar el escaneo: ".$e->getMessage();
            }
        }
        // Procesos FIQ: el PC sube una copia del estado que han dejado los scripts (OneDrive sigue siendo la verdad).
        if ((str_starts_with($tarea->proceso, 'pc.') || str_starts_with($tarea->proceso, 'fiq.')) && is_array($resultado['estado'] ?? null)) {
            $nombre = DB::table('trabajadores')->where('id', $trabajadorId)->value('nombre');
            foreach ($resultado['estado'] as $clave => $valor) {
                self::guardarEstado((string) $clave, $valor, $nombre);
            }
            unset($resultado['estado']);
        }
        DB::table('tareas')->where('id', $id)->update([
            'estado' => $ok ? 'ok' : 'error', 'resultado' => $resultado === null ? null : json_encode($resultado, JSON_UNESCAPED_UNICODE),
            'log' => mb_substr(($tarea->log ?? '').$log.$extra, -60000), 'terminada_at' => now(), 'updated_at' => now(),
        ]);
        if (! $ok) {
            // Todo error de una tarea llega a Alex y a Claude como tarea del TO-DO (App\Support\ErroresApp)
            ErroresApp::deTarea($tarea, (string) (DB::table('trabajadores')->where('id', $trabajadorId)->value('nombre') ?? ''), (string) ($tarea->log ?? '').$log, $resultado);
        }
        if ($tarea->proceso === 'claude.todo') {
            TodoClaude::atenderLoEscritoMientras((int) (json_decode($tarea->parametros ?? '[]', true)['tarea_id'] ?? 0), (string) $tarea->iniciada_at);
        }

        return true;
    }
}
