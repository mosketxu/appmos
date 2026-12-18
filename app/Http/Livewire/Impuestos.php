<?php

namespace App\Http\Livewire;

use App\Models\ImpuestoDocumento;
use App\Support\ColaTareas;
use App\Support\Impuestos as Imp;
use App\Support\ImpuestosPdfs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Pestaña «Impuestos» del TO-DO (7-oct-2026): qué impuestos tiene pendientes cada cliente, por periodo.
 * Una fila por cliente e impuesto; una casilla por periodo (clic = siguiente estado: vacío → pendiente rojo → revisión naranja →
 * revisado azul → presentado verde). Al lado de la marca, el PDF (presentado, o borrador en revisión/revisado).
 * Vistas: año completo (meses agrupados por trimestre + anual), un trimestre o un mes.
 * Cada usuario ve solo sus impuestos (los de sus entidades o asignados a él); Admin y Suma pueden pedir verlos todos.
 * Ver App\Support\Impuestos y Contabilidad/Impuestos/LEEME.md.
 */
class Impuestos extends Component
{
    use WithFileUploads;

    public int $ejercicio;

    /** 'anio' | 'T1'..'T4' | '01'..'12', o varios separados por comas («T1,T3», «03,06») para compararlos (Ctrl+clic, 5-dic-2026). */
    public string $vista = 'anio';

    public string $buscar = '';
    public string $filtroModelo = '';
    /** '' = todos · id de grupo · 'ninguno' = entidades sin grupo. */
    public string $filtroGrupo = '';
    /** '' = todos · sin_comunicar | comunicado | respondido | falta (❗ falta comunicar algún impuesto): según el aviso al cliente de algún periodo visible. */
    public string $filtroAviso = '';
    public bool $soloPendientes = false;
    /** Estados de casilla que se ven (15-oct-2026); vacío = todos. Las casillas de otros estados no se pintan y el cliente sin ninguna no sale. */
    public array $filtroEstados = [];
    public bool $incluirBajas = false;
    public bool $verTodos = false;

    /** Casilla a la que se sube el PDF: «obligación|periodo». */
    public string $subirA = '';
    public $archivo;

    // PDF sin cliente asignado
    public bool $mostrarSinAsignar = false;
    public string $asignarTexto = '';
    public string $buscarEnt = '';
    public string $asignarEtiqueta = '';

    /** Cliente cuya ventana «añadir o quitar impuestos» está abierta. */
    public ?int $editEnt = null;

    // Comentarios de una casilla (ventana abierta): «obligación», periodo y texto nuevo
    public ?int $comOb = null;
    public string $comPer = '';
    public string $comTexto = '';
    public bool $comObligatorio = false;   // el comentario nuevo es de lectura obligatoria
    public $adjArchivo;   // fichero para un comentario que ya existe
    public int $adjuntarA = 0;
    public $comArchivo;   // un fichero adjunto por comentario (máx. 20 MB)

    public ?int $tareaPdfs = null;
    public string $aviso = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('impuestos.ver'), 403);
        $this->ejercicio = (int) now()->format('Y');
        // Al volver a la pantalla se recuerdan los filtros de la última vez (guardados en el usuario, valen desde cualquier PC)
        $g = (array) (auth()->user()->impuestos_filtros ?? []);
        $this->ejercicio = (int) ($g['ejercicio'] ?? $this->ejercicio);
        $this->vista = $this->normalizarVista((string) ($g['vista'] ?? ''));
        $this->buscar = (string) ($g['buscar'] ?? '');
        $this->filtroModelo = (string) ($g['filtroModelo'] ?? '');
        $this->filtroGrupo = (string) ($g['filtroGrupo'] ?? '');
        $this->filtroAviso = in_array($g['filtroAviso'] ?? '', ['sin_comunicar', 'comunicado', 'respondido', 'falta'], true) ? $g['filtroAviso'] : '';
        $this->soloPendientes = (bool) ($g['soloPendientes'] ?? false);
        $this->filtroEstados = array_values(array_intersect(array_keys(Imp::COLOR), (array) ($g['filtroEstados'] ?? [])));
        $this->incluirBajas = (bool) ($g['incluirBajas'] ?? false);
        $this->verTodos = $this->puedeTodos() && (bool) ($g['verTodos'] ?? false);
        Imp::asegurarEjercicio($this->ejercicio);
    }

    /** Periodos que se pueden elegir en la vista. */
    protected function tokensVista(): array
    {
        return array_merge(['T1', 'T2', 'T3', 'T4'], array_map(fn ($m) => sprintf('%02d', $m), range(1, 12)), ['A']);   // A = «Anuales» (12-dic-2026)
    }

    /** Deja la vista en «anio» o en una lista ordenada y sin repetidos de T1..T4 / 01..12 (lo que no valga se quita). */
    protected function normalizarVista(string $v): string
    {
        $ok = array_values(array_intersect($this->tokensVista(), explode(',', $v)));

        return $ok ? implode(',', $ok) : 'anio';
    }

    /** Último periodo pulsado sin Mayús: punto de partida del rango con Mayús+clic. */
    public string $anclaVista = '';

    /**
     * Botón de periodo: clic = solo ese periodo; Ctrl+clic = lo añade o lo quita de los elegidos; Mayús+clic = rango desde el último pulsado
     * (02→05 = 02 03 04 05; T1→T3 = T1 T2 T3; entre un mes y un trimestre, los meses que van de uno a otro). «Año» siempre deja el año completo.
     */
    public function elegirVista(string $k, bool $sumar = false, bool $rango = false): void
    {
        $ancla = $this->anclaVista;
        if ($k === 'anio' || ! in_array($k, $this->tokensVista(), true)) {
            $this->vista = 'anio';
            $this->anclaVista = '';
        } elseif ($rango && $ancla !== '' && $ancla !== $k && $k !== 'A' && $ancla !== 'A') {
            $this->vista = $this->normalizarVista(implode(',', $this->rangoVista($ancla, $k)));
        } elseif (! $sumar || $this->vista === 'anio') {
            $this->vista = $k;
            $this->anclaVista = $k;
        } else {
            $this->anclaVista = $k;
            $sel = explode(',', $this->vista);
            $sel = in_array($k, $sel, true) ? array_diff($sel, [$k]) : [...$sel, $k];
            $this->vista = $this->normalizarVista(implode(',', $sel));
        }
        $this->recordarFiltros();
    }

    /** Periodos entre dos botones (ambos incluidos). Dos trimestres → trimestres; si hay algún mes → meses (un trimestre cuenta desde su 1.er o hasta su último mes). */
    protected function rangoVista(string $a, string $b): array
    {
        if (! ctype_digit($a) && ! ctype_digit($b)) {
            [$x, $y] = [(int) substr($a, 1), (int) substr($b, 1)];

            return array_map(fn ($q) => 'T'.$q, range(min($x, $y), max($x, $y)));
        }
        $ini = fn ($t) => ctype_digit($t) ? (int) $t : 3 * (int) substr($t, 1) - 2;
        $fin = fn ($t) => ctype_digit($t) ? (int) $t : 3 * (int) substr($t, 1);
        [$desde, $hasta] = $ini($a) <= $ini($b) ? [$ini($a), $fin($b)] : [$ini($b), $fin($a)];

        return array_map(fn ($m) => sprintf('%02d', $m), range($desde, max($desde, $hasta)));
    }

    /** Periodos elegidos: [meses sueltos (int), trimestres completos (int)]. «anio» = los 4 trimestres. */
    protected function seleccion(): array
    {
        if ($this->vista === 'anio') {
            return [[], [1, 2, 3, 4]];
        }
        $meses = $qs = [];
        foreach (explode(',', $this->vista) as $t) {
            if ($t === 'A') {
                continue;   // «Anuales»: no es un periodo, lo mira anualEnVista()
            }
            ctype_digit($t) ? $meses[] = (int) $t : $qs[] = (int) substr($t, 1);
        }

        return [$meses, $qs];
    }

    /** Meses del trimestre $q que se ven: los 3 si el trimestre está elegido entero; si no, solo los meses elegidos de ese trimestre. */
    protected function mesesDeTrimestre(int $q): array
    {
        [$meses, $qs] = $this->seleccion();

        return in_array($q, $qs, true) ? range(3 * $q - 2, 3 * $q) : array_values(array_filter($meses, fn ($m) => (int) ceil($m / 3) === $q));
    }

    /** Texto de la vista para la impresión y el Excel: «año completo», «mes 03», «T1 + T3»… */
    public function vistaTexto(): string
    {
        return $this->vista === 'anio' ? 'año completo' : collect(explode(',', $this->vista))->map(fn ($t) => $t === 'A' ? 'anuales' : (ctype_digit($t) ? 'mes '.$t : $t))->implode(' + ');
    }

    public function updated($propiedad): void
    {
        if ($propiedad === 'vista') {
            $this->vista = $this->normalizarVista($this->vista);
        }
        if (str_starts_with($propiedad, 'filtroEstados')) {
            $this->filtroEstados = array_values(array_intersect(array_keys(Imp::COLOR), $this->filtroEstados));
            $this->recordarFiltros();
        }
        if (in_array($propiedad, ['vista', 'buscar', 'filtroModelo', 'filtroGrupo', 'filtroAviso', 'soloPendientes', 'incluirBajas', 'verTodos'], true)) {
            $this->recordarFiltros();
        }
    }

    protected function recordarFiltros(): void
    {
        \App\Models\User::whereKey(auth()->id())->update(['impuestos_filtros' => json_encode(['ejercicio' => $this->ejercicio, 'vista' => $this->vista, 'buscar' => $this->buscar, 'filtroModelo' => $this->filtroModelo, 'filtroGrupo' => $this->filtroGrupo, 'filtroAviso' => $this->filtroAviso,
            'soloPendientes' => $this->soloPendientes, 'incluirBajas' => $this->incluirBajas, 'verTodos' => $this->verTodos, 'filtroEstados' => $this->filtroEstados])]);
    }

    public function cambiarEjercicio(int $d): void
    {
        $this->ejercicio += $d;
        Imp::asegurarEjercicio($this->ejercicio);
        $this->recordarFiltros();
    }

    public function puedeVisto(): bool
    {
        return Imp::puedeVisto();
    }

    public function puedeTodos(): bool
    {
        return Imp::esGestor();
    }

    // ------------------------------------------------------------------ datos

    /** Bloques plegados (T1..T4, A). */
    public array $plegados = [];

    public function alternarBloque(string $k): void
    {
        in_array($k, ['T1', 'T2', 'T3', 'T4', 'A'], true) || abort(422);
        $this->plegados = in_array($k, $this->plegados, true) ? array_values(array_diff($this->plegados, [$k])) : [...$this->plegados, $k];
    }

    /** ¿Se ven los impuestos anuales? Solo con «Año» o con el botón «Anuales» (12-dic-2026, Alex: los meses y trimestres ya no los arrastran). */
    protected function anualEnVista(object $m): bool
    {
        // Un anual también sale en la vista de su mes de presentación (`mes_anual`: el 840 en enero, el 347 en marzo…)
        return $this->vista === 'anio' || in_array('A', explode(',', $this->vista), true)
            || ($m->mes_anual && in_array((int) $m->mes_anual, $this->seleccion()[0], true));
    }

    /**
     * Orden de la pantalla: trimestre → mes → impuesto. Bloques de columnas, cada uno con sus columnas [ps periodo según la periodicidad de la obligación, g grupo («01», «03 / T1»…), cod impuesto]:
     * T1 [01 02 03 | T1] (con los impuestos mensuales bajo cada mes y los trimestrales bajo T1), …, y al final las «Anuales».
     * Un anual con `despues_de` (D2) va justo después de ese trimestre. $tiene = [kind => [codigo => true]] de las obligaciones visibles.
     */
    /** Mes → [pago del 202, ¿réplica fantasma?]. Se presenta en abril, octubre y diciembre; el mes anterior sale la réplica. */
    protected const PAGOS_202 = [3 => ['P1', true], 4 => ['P1', false], 9 => ['P2', true], 10 => ['P2', false], 11 => ['P3', true], 12 => ['P3', false]];

    protected function bloques(array $modelos, array $tiene): array
    {
        [$mesesSel, $qsSel] = $this->seleccion();
        $qs = array_values(array_unique(array_merge($qsSel, array_map(fn ($m) => (int) ceil($m / 3), $mesesSel))));
        sort($qs);
        $mens = array_filter($modelos, fn ($m) => isset($tiene['M'][$m->codigo]));
        $trim = array_filter($modelos, fn ($m) => isset($tiene['T'][$m->codigo]) || isset($tiene['P'][$m->codigo]));
        $conPagos = array_filter($modelos, fn ($m) => isset($tiene['P'][$m->codigo]));
        $anuales = array_filter($modelos, fn ($m) => isset($tiene['A'][$m->codigo]) && $this->anualEnVista($m));
        $out = [];
        foreach ($qs as $q) {
            $cols = [];
            foreach ($this->mesesDeTrimestre($q) as $m) {
                // El mes que cierra el trimestre y el trimestre comparten columnas (03 / T1): un 303 mensual y uno trimestral van en la misma
                $cierra = $m % 3 === 0;
                // Pagos del 202 (5-dic-2026): en el mes en que se presentan (1P abril, 2P octubre, 3P diciembre) y, como réplica fantasma
                // para que no se escape, en el mes anterior (marzo, septiembre, noviembre). Es la misma casilla: se marca en cualquiera de las dos.
                [$pago, $fantasma] = self::PAGOS_202[$m] ?? [null, false];
                $mods = $cierra ? $mens + $trim : ($pago ? $mens + $conPagos : $mens);
                uasort($mods, fn ($x, $y) => $x->orden <=> $y->orden);
                foreach ($mods as $mod) {
                    $ps = [];
                    if (isset($tiene['M'][$mod->codigo])) {
                        $ps['M'] = sprintf('%02d', $m);
                    }
                    if ($cierra && isset($tiene['T'][$mod->codigo])) {
                        $ps['T'] = 'T'.$q;
                    }
                    if ($pago && isset($tiene['P'][$mod->codigo])) {
                        $ps['P'] = $pago;
                    }
                    if ($ps) {
                        $cols[] = ['ps' => $ps, 'g' => $cierra ? sprintf('%02d / T%d', $m, $q) : sprintf('%02d', $m), 'cod' => $mod->codigo, 'fantasma' => $fantasma && isset($ps['P'])];
                    }
                }
            }
            if ($cols) {
                $out[] = ['k' => 'T'.$q, 'titulo' => 'T'.$q, 'plegable' => true, 'cols' => $cols];
            }
            foreach ($anuales as $cod => $mod) {
                if ($mod->despues_de === 'T'.$q) {
                    $out[] = ['k' => 'D'.$cod, 'titulo' => $cod, 'plegable' => false, 'cols' => [['ps' => ['A' => 'A'], 'g' => 'Anual', 'cod' => (string) $cod]]];
                }
            }
        }
        $cols = [];
        foreach ($anuales as $cod => $mod) {
            $enSuTrimestre = in_array($mod->despues_de, ['T1', 'T2', 'T3', 'T4'], true) && in_array((int) substr($mod->despues_de, 1), $qs, true);
            if (! $enSuTrimestre) {
                $cols[] = ['ps' => ['A' => 'A'], 'g' => 'Anual', 'cod' => (string) $cod];
            }
        }
        if ($cols) {
            $out[] = ['k' => 'A', 'titulo' => 'Anuales', 'plegable' => true, 'cols' => $cols];
        }

        return $out;
    }

    protected function consulta()
    {
        $q = DB::table('entidad_impuestos as ei')
            ->join('entidades as e', 'e.id', '=', 'ei.entidad_id')
            ->join('impuesto_modelos as m', 'm.id', '=', 'ei.modelo_id')
            ->leftJoin('sumas as s', 's.id', '=', 'e.suma_id')
            ->leftJoin('entidad_grupos as g', 'g.id', '=', 'e.grupo_id')
            ->where('m.activo', true)
            ->select('ei.id', 'ei.entidad_id', 'ei.etiqueta', 'ei.periodicidad', 'e.entidad', 'e.alias', 'e.estado as estado_ent', 'e.redeme', 'e.gran_empresa', 's.nombre as resp', 'g.nombre as grupo',
                'm.codigo', 'm.nombre as modelo_nombre', 'm.orden', 'm.mes_anual', 'm.despues_de', 'm.desfase')
            ->orderBy('e.entidad')->orderBy('m.orden');   // siempre alfabético (13-oct: Alex prefiere filtrar por grupo a verlos agrupados)
        Imp::soloVisibles($q, null, $this->verTodos);
        if (! $this->incluirBajas) {
            $q->where('e.estado', 1);
        }
        if ($this->filtroGrupo === 'ninguno') {
            $q->whereNull('e.grupo_id');
        } elseif ($this->filtroGrupo !== '') {
            $q->where('e.grupo_id', (int) $this->filtroGrupo);
        }
        if ($this->filtroModelo !== '') {
            $q->where('m.codigo', $this->filtroModelo);
        }
        if (trim($this->buscar) !== '') {
            $b = '%'.trim($this->buscar).'%';
            $q->where(fn ($w) => $w->where('e.entidad', 'like', $b)->orWhere('e.alias', 'like', $b)->orWhere('e.codigo_cliente', 'like', $b));
        }

        return $q;
    }

    // ------------------------------------------------------------------ acciones

    protected function autorizarCasilla(int $obId): void
    {
        abort_unless(auth()->user()?->can('impuestos.ver') && Imp::puedeVer($obId, $this->verTodos), 403);
    }

    /** Clic en una casilla: pasa al siguiente estado. */
    public function clic(int $obId, string $periodo, bool $mayus = false): void
    {
        $this->autorizarCasilla($obId);
        $ob = DB::table('entidad_impuestos')->find($obId);
        if (! $ob || ! in_array($periodo, Imp::periodos($ob->periodicidad), true)) {
            return;
        }
        // Comentarios de lectura obligatoria sin validar: salta la alarma y no se cambia el estado
        $pendientes = DB::table('impuesto_comentarios')->where(['entidad_impuesto_id' => $obId, 'ejercicio' => $this->ejercicio, 'periodo' => $periodo, 'obligatorio' => 1])
            ->whereNull('validado_at')->orderBy('id')->pluck('texto');
        if ($pendientes->isNotEmpty()) {
            $this->js('alert('.\Illuminate\Support\Js::from("⚠️ Comentario de lectura obligatoria sin validar:\n\n".$pendientes->filter()->implode("\n\n")."\n\nAbre 💬 y marca «Leído y validado» para poder cambiar el estado.").')');

            return;
        }
        $fila = DB::table('impuesto_estados')->where(['entidad_impuesto_id' => $obId, 'ejercicio' => $this->ejercicio, 'periodo' => $periodo])->first();
        $actual = $fila->estado ?? 'no';
        if ($actual === 'visto' && ! Imp::puedeVisto()) {
            return;   // lo ha validado Marta: solo ella lo cambia
        }
        if ($mayus && in_array($actual, ['visto'], true) && ! Imp::puedeVisto()) {
            return;
        }
        // Mayús+clic: «no se presenta este periodo» (y otra vez Mayús+clic lo reabre como pendiente)
        $codigo = DB::table('impuesto_modelos')->where('id', $ob->modelo_id)->value('codigo');
        $nuevo = $mayus ? ($actual === 'nopresenta' ? 'pendiente' : 'nopresenta') : Imp::siguiente($actual, $codigo);
        if ($nuevo === 'visto' && ! Imp::puedeVisto()) {
            $nuevo = Imp::siguiente('visto', $codigo);   // los demás se saltan «visto»: de presentado a vacío
        }
        if ($fila) {
            DB::table('impuesto_estados')->where('id', $fila->id)->update(['estado' => $nuevo, 'user_id' => auth()->id(), 'updated_at' => now()]);
        } else {
            DB::table('impuesto_estados')->insert(['entidad_impuesto_id' => $obId, 'ejercicio' => $this->ejercicio, 'periodo' => $periodo, 'estado' => $nuevo,
                'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Ventana «Preparar correo al cliente» (componente ImpuestoCorreo): cliente y bloque abiertos. */
    public ?int $ciEnt = null;
    public string $ciBloque = '';

    public function ciAbrir(int $entId, string $bloque): void
    {
        $this->autorizarAviso($entId);
        $this->ciEnt = $entId;
        $this->ciBloque = $bloque;
    }

    #[On('ci-cerrar')]
    public function ciCerrar(): void
    {
        $this->ciEnt = null;
    }

    /** Ventana «Petición de documentación» (componente ImpuestoPeticion): cliente y periodo AAAA-MM abiertos. */
    public ?int $pdEnt = null;
    public string $pdPer = '';

    public function pdAbrir(int $entId, string $periodo): void
    {
        $this->autorizarAviso($entId);
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodo), 422);
        $this->pdEnt = $entId;
        $this->pdPer = $periodo;
    }

    #[On('pd-cerrar')]
    public function pdCerrar(): void
    {
        $this->pdEnt = null;
    }

    /** Ventana «Revisión del mayor» de una casilla mensual (modelo MAYOR; 18-oct-2026): empresa y mes AAAA-MM. Ahí se sube el mayor de ese mes. */
    public ?int $mrEnt = null;
    /** Entidad cuyo modal de ficheros base de SAGE está abierto (20-oct-2026). */
    public ?int $fbEnt = null;
    public string $mrPer = '';

    public function mrAbrir(int $entId, string $mes): void
    {
        $this->autorizarAviso($entId);
        abort_unless(preg_match('/^(0[1-9]|1[0-2])$/', $mes), 422);
        $this->mrEnt = $entId;
        $this->mrPer = $this->ejercicio.'-'.$mes;
    }

    public function mrCerrar(): void
    {
        $this->mrEnt = null;
    }

    /** Ventana «Vencimientos» de una casilla mensual del modelo VENC (empresas del Grupo; ImpuestoVencimientos). */
    public ?int $vtEnt = null;
    public string $vtPer = '';
    public bool $vtNotarios = false;

    public function vtAbrir(int $entId, string $mes, bool $notarios = false): void
    {
        $this->vtNotarios = $notarios;
        $this->autorizarAviso($entId);
        abort_unless(preg_match('/^(0[1-9]|1[0-2])$/', $mes), 422);
        $this->vtEnt = $entId;
        $this->vtPer = $this->ejercicio.'-'.$mes;
    }

    #[On('vt-cerrar')]
    public function vtCerrar(): void
    {
        $this->vtEnt = null;
    }

    #[On('pd-hecho')]
    public function pdHecho(): void
    {
    }

    /** Pedir o no la documentación a este cliente (entidades.mail_peticion_check; antes se marcaba en Proc.Mensuales). */
    public function alternarPedirDoc(int $entidadId): void
    {
        $this->autorizarAviso($entidadId);
        \App\Support\Cambios::actualizarEntidad($entidadId, ['mail_peticion_check' => DB::table('entidades')->where('id', $entidadId)->value('mail_peticion_check') ? 0 : 1]);
    }

    /** El correo ha dejado borrador o se ha enviado: se vuelve a pintar (comentario 📝/✉ y estado del sobre). */
    #[On('ci-hecho')]
    public function ciHecho(): void
    {
    }

    /** Panel de aviso que se mantiene abierto tras un comentario (clave «entidad|bloque»). */
    public string $avisoAbierto = '';

    protected function autorizarAviso(int $entidadId): void
    {
        abort_unless(auth()->user()?->can('impuestos.ver'), 403);
        $ver = DB::table('entidad_impuestos')->where('entidad_id', $entidadId)->pluck('id')->first(fn ($id) => Imp::puedeVer($id, $this->verTodos));
        abort_unless($ver, 403);
    }

    /** Aviso al cliente (uno por cliente y periodo/bloque): sin_comunicar | comunicado | respondido (la marca «falta comunicar algún impuesto» va aparte, ver alternarFalta). La fecha es la del primer paso a comunicado/parcial. */
    public function fijarAviso(int $entidadId, string $bloque, string $estado): void
    {
        $this->autorizarAviso($entidadId);
        $this->avisoAbierto = '';
        abort_unless(in_array($estado, ['sin_comunicar', 'comunicado', 'respondido'], true), 422);
        $clave = ['entidad_id' => $entidadId, 'ejercicio' => $this->ejercicio, 'bloque' => $bloque];
        $fila = DB::table('impuesto_avisos')->where($clave)->first();
        $fecha = $estado === 'sin_comunicar' ? null : ($fila->avisado_at ?? now());
        $datos = ['estado' => $estado, 'avisado_at' => $fecha, 'user_id' => auth()->id(), 'updated_at' => now()];
        if ($fila) {
            DB::table('impuesto_avisos')->where('id', $fila->id)->update($datos);
        } else {
            DB::table('impuesto_avisos')->insert($clave + $datos + ['created_at' => now()]);
        }
    }

    /** Marca/desmarca «falta comunicar algún impuesto» (❗ a la derecha del sobre; no cambia el estado). */
    public function alternarFalta(int $entidadId, string $bloque): void
    {
        $this->autorizarAviso($entidadId);
        $clave = ['entidad_id' => $entidadId, 'ejercicio' => $this->ejercicio, 'bloque' => $bloque];
        $fila = DB::table('impuesto_avisos')->where($clave)->first();
        if ($fila) {
            DB::table('impuesto_avisos')->where('id', $fila->id)->update(['falta' => ! $fila->falta, 'user_id' => auth()->id(), 'updated_at' => now()]);
        } else {
            DB::table('impuesto_avisos')->insert($clave + ['estado' => 'sin_comunicar', 'falta' => true, 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function comentarAviso(int $entidadId, string $bloque, string $texto): void
    {
        $this->autorizarAviso($entidadId);
        $texto = trim($texto);
        if ($texto === '') {
            return;
        }
        DB::table('impuesto_aviso_comentarios')->insert(['entidad_id' => $entidadId, 'ejercicio' => $this->ejercicio, 'bloque' => $bloque,
            'texto' => mb_substr($texto, 0, 2000), 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        $this->avisoAbierto = $entidadId.'|'.$bloque;
    }

    // ------------------------------------------------------------------ petición de documentación (correo de Proc.Mensuales)

    /**
     * Estado de la petición de documentación de un cliente y mes (15-oct-2026, mismo dato que Proc.Mensuales → Pet. Documentación
     * Impuestos, tabla procesos_estado): null = no solicitado · solicitado · recibido. Se pone «solicitado» solo al enviar el correo.
     */
    public function fijarPeticion(int $entidadId, string $periodo, ?string $estado): void
    {
        $this->autorizarAviso($entidadId);
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodo) && in_array($estado, [null, 'solicitado', 'recibido'], true), 422);
        $q = \App\Models\ProcesoEstado::where(['proceso' => 'petdocimpuestos', 'entidad_id' => $entidadId, 'periodo' => $periodo]);
        if ($estado === null) {
            $q->delete();

            return;
        }
        $fila = $q->first() ?? new \App\Models\ProcesoEstado(['proceso' => 'petdocimpuestos', 'entidad_id' => $entidadId, 'periodo' => $periodo]);
        $fila->estado = $estado;
        $fila->user_id = auth()->id();
        $fila->solicitado_at ??= now();
        $fila->recibido_at = $estado === 'recibido' ? ($fila->recibido_at ?? now()) : null;
        $fila->save();
    }

    /**
     * Peticiones de documentación del bloque (T1..T4) de un cliente: [[periodo AAAA-MM, etiqueta, estado|null, fila de procesos_estado|null, correo enviado|null]].
     * Ciclo mensual: un mes cada uno; trimestral (u otro): una por trimestre, en el mes que tenga datos o, si no, el que cierra el trimestre.
     * No salen los meses futuros ni, si la entidad no tiene marcado «Mail petición documentación», los que no tienen nada.
     */
    public function peticionesBloque(int $entId, string $bloque, array $pet): array
    {
        if (! preg_match('/^T([1-4])$/', $bloque, $m)) {
            return [];
        }
        $q = (int) $m[1];
        $meses = $this->mesesDeTrimestre($q);
        $per = fn ($mes) => sprintf('%d-%02d', $this->ejercicio, $mes);
        $hoy = now()->format('Y-m');
        $hayDatos = fn ($p) => isset($pet['estado'][$entId.'|'.$p]) || isset($pet['mail'][$entId.'|'.$p]);
        $mensual = (int) ($pet['ciclo'][$entId] ?? 0) === 1;
        $lista = [];
        if ($mensual) {
            foreach ($meses as $mes) {
                $lista[] = [$per($mes), ucfirst(\App\Http\Livewire\Contabilidad\ProcesosMensuales::MESES['ES'][$mes - 1])];
            }
        } else {
            $p = collect(range(3 * $q, 3 * $q - 2))->map($per)->first($hayDatos) ?? $per(3 * $q);
            $lista[] = [$p, 'T'.$q];
        }
        $out = [];
        foreach ($lista as [$p, $etq]) {
            if ($p > $hoy && ! $hayDatos($p)) {
                continue;
            }
            $fila = $pet['estado'][$entId.'|'.$p] ?? null;
            $out[] = [$p, $etq, $fila->estado ?? null, $fila, $pet['mail'][$entId.'|'.$p] ?? null];
        }

        return $out;
    }

    /** Datos de la petición de documentación de los clientes que se ven, para todo el ejercicio. */
    protected function peticiones(array $entIds): array
    {
        $pet = ['check' => [], 'ciclo' => [], 'estado' => [], 'mail' => []];
        foreach (array_chunk($entIds ?: [0], 1000) as $trozo) {
            DB::table('entidades')->whereIn('id', $trozo)->get(['id', 'mail_peticion_check', 'cicloimpuesto_id'])->each(function ($e) use (&$pet) {
                $pet['check'][$e->id] = (bool) $e->mail_peticion_check;
                $pet['ciclo'][$e->id] = $e->cicloimpuesto_id;
            });
            DB::table('procesos_estado')->where('proceso', 'petdocimpuestos')->whereIn('entidad_id', $trozo)->where('periodo', 'like', $this->ejercicio.'-%')
                ->get(['entidad_id', 'periodo', 'estado', 'solicitado_at', 'recibido_at'])->each(function ($r) use (&$pet) {
                    $pet['estado'][$r->entidad_id.'|'.$r->periodo] = $r;
                });
            DB::table('mails_enviados')->where('proceso', 'petdocimpuestos')->whereIn('entidad_id', $trozo)->where('periodo', 'like', $this->ejercicio.'-%')
                ->whereNotNull('enviado_at')->orderBy('enviado_at')
                ->get(['entidad_id', 'periodo', 'enviado_at', 'destinatarios', 'cc', 'asunto', 'texto', 'error'])->each(function ($r) use (&$pet) {
                    $pet['mail'][$r->entidad_id.'|'.$r->periodo] = $r;   // el último enviado del mes
                });
        }

        return $pet;
    }

    public function borrarComentarioAviso(int $id): void
    {
        $c = DB::table('impuesto_aviso_comentarios')->find($id);
        if ($c && ($c->user_id === auth()->id() || $this->puedeTodos())) {
            $this->autorizarAviso($c->entidad_id);
            DB::table('impuesto_aviso_comentarios')->where('id', $id)->delete();
        }
    }

    /** Se ha elegido un PDF para la casilla $subirA: se guarda como borrador (revisión/revisado) o como presentado. */
    public function updatedArchivo(): void
    {
        $this->validate(['archivo' => 'file|mimes:pdf,xlsx,xls|max:30720'], ['archivo.mimes' => 'Tiene que ser un PDF o un Excel (.xlsx, .xls).', 'archivo.max' => 'El fichero pesa más de 30 MB.']);
        [$obId, $periodo] = array_pad(explode('|', $this->subirA, 2), 2, '');
        $obId = (int) $obId;
        $this->autorizarCasilla($obId);
        $ob = DB::table('entidad_impuestos as ei')->join('impuesto_modelos as m', 'm.id', '=', 'ei.modelo_id')->where('ei.id', $obId)->first(['ei.*', 'm.codigo']);
        $estado = DB::table('impuesto_estados')->where(['entidad_impuesto_id' => $obId, 'ejercicio' => $this->ejercicio, 'periodo' => $periodo])->value('estado');
        if (! $ob || ! $estado) {
            $this->archivo = null;

            return;
        }
        $nombre = basename((string) $this->archivo->getClientOriginalName());
        $sha = hash_file('sha256', $this->archivo->getRealPath());
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        $ext = in_array($ext, ['xlsx', 'xls'], true) ? $ext : 'pdf';
        $almacen = 'impuestos/docs/'.$sha.'.'.$ext;
        Storage::disk('local')->put($almacen, fopen($this->archivo->getRealPath(), 'rb'));
        ImpuestoDocumento::create(['entidad_id' => $ob->entidad_id, 'modelo' => $ob->codigo, 'etiqueta' => $ob->etiqueta, 'ejercicio' => $this->ejercicio, 'periodo' => $periodo,
            'tipo' => $ext !== 'pdf' ? 'otro' : (in_array($estado, ['presentado', 'visto'], true) ? 'presentado' : 'borrador'), 'nombre' => $nombre, 'almacen' => $almacen, 'tam' => $this->archivo->getSize(),
            'sha256' => $sha, 'origen' => 'web', 'user_id' => auth()->id()]);
        $this->archivo = null;
        $this->subirA = '';
    }

    // ------------------------------------------------------------------ impuestos del cliente

    public function abrirFicherosBase(int $entId): void
    {
        $this->fbEnt = $entId;
    }

    public function cerrarFicherosBase(): void
    {
        $this->fbEnt = null;
    }

    public function abrirEntidad(int $entidadId): void
    {
        $q = DB::table('entidad_impuestos as ei')->where('ei.entidad_id', $entidadId);
        abort_unless(auth()->user()?->can('impuestos.ver') && Imp::soloVisibles($q, null, $this->verTodos)->exists(), 403);
        $this->editEnt = $entidadId;
    }

    public function cerrarEntidad(): void
    {
        $this->editEnt = null;
    }

    /** Lo dispara la ventana de impuestos del cliente al añadir, quitar o cambiar algo: la tabla se vuelve a pintar. */
    #[On('impuestos-cambiados')]
    public function refrescar(): void
    {
    }

    // ------------------------------------------------------------------ comentarios

    public function abrirComentarios(int $obId, string $periodo): void
    {
        $this->autorizarCasilla($obId);
        $this->comOb = $obId;
        $this->comPer = $periodo;
        $this->comTexto = '';
    }

    /** Esc: cierra la ventana abierta (comentarios o impuestos del cliente). */
    public function cerrarModales(): void
    {
        $this->pdEnt ? $this->pdCerrar() : ($this->ciEnt ? $this->ciCerrar() : ($this->comOb ? $this->cerrarComentarios() : $this->cerrarEntidad()));
    }

    public function cerrarComentarios(): void
    {
        $this->comOb = null;
        $this->comPer = '';
        $this->comTexto = '';
        $this->comObligatorio = false;
        $this->comArchivo = null;
    }

    /** «Leído y validado» de un comentario obligatorio (cualquiera que vea la casilla); volver a pulsarlo lo deja otra vez pendiente. */
    public function validarComentario(int $id): void
    {
        $c = DB::table('impuesto_comentarios')->find($id);
        if (! $c || ! $c->obligatorio) {
            return;
        }
        $this->autorizarCasilla($c->entidad_impuesto_id);
        DB::table('impuesto_comentarios')->where('id', $id)->update($c->validado_at
            ? ['validado_user_id' => null, 'validado_at' => null, 'updated_at' => now()]
            : ['validado_user_id' => auth()->id(), 'validado_at' => now(), 'updated_at' => now()]);
    }

    /** Convierte un comentario en obligatorio (o lo quita): su autor, Admin y Suma. */
    public function alternarObligatorio(int $id): void
    {
        $c = DB::table('impuesto_comentarios')->find($id);
        if (! $c) {
            return;
        }
        $this->autorizarCasilla($c->entidad_impuesto_id);
        abort_unless($c->user_id === auth()->id() || $this->puedeTodos(), 403);
        DB::table('impuesto_comentarios')->where('id', $id)->update(['obligatorio' => ! $c->obligatorio, 'validado_user_id' => null, 'validado_at' => null, 'updated_at' => now()]);
    }

    /** Guarda un fichero de comentario en el almacén (por SHA-256) y devuelve las columnas adjunto_*. */
    protected function guardarAdjunto($archivo): array
    {
        $nombre = mb_substr(basename(str_replace('\\', '/', (string) $archivo->getClientOriginalName())), -200);
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($nombre, PATHINFO_EXTENSION)));
        $sha = hash_file('sha256', $archivo->getRealPath());
        $almacen = 'impuestos/adjuntos/'.$sha.($ext !== '' ? '.'.mb_substr($ext, 0, 8) : '');
        if (! Storage::disk('local')->exists($almacen)) {
            Storage::disk('local')->put($almacen, fopen($archivo->getRealPath(), 'rb'));
        }

        return ['adjunto_nombre' => $nombre, 'adjunto_almacen' => $almacen, 'adjunto_tam' => $archivo->getSize()];
    }

    /** Añade un fichero a un comentario ya hecho (el suyo; Admin y Suma, cualquiera). */
    public function updatedAdjArchivo(): void
    {
        $this->validate(['adjArchivo' => 'file|max:20480'], ['adjArchivo.max' => 'El fichero pesa más de 20 MB.', 'adjArchivo.file' => 'No se ha podido subir el fichero.']);
        $c = DB::table('impuesto_comentarios')->find($this->adjuntarA);
        if ($c) {
            $this->autorizarCasilla($c->entidad_impuesto_id);
            abort_unless($c->user_id === auth()->id() || $this->puedeTodos(), 403);
            if (! $c->adjunto_almacen) {
                DB::table('impuesto_comentarios')->where('id', $c->id)->update($this->guardarAdjunto($this->adjArchivo) + ['updated_at' => now()]);
            }
        }
        $this->adjArchivo = null;
        $this->adjuntarA = 0;
    }

    /** Quita el fichero de un comentario (el comentario se queda). Borra el fichero si ningún otro lo usa. */
    public function quitarAdjunto(int $id): void
    {
        $c = DB::table('impuesto_comentarios')->find($id);
        if (! $c || ! $c->adjunto_almacen) {
            return;
        }
        $this->autorizarCasilla($c->entidad_impuesto_id);
        abort_unless($c->user_id === auth()->id() || $this->puedeTodos(), 403);
        DB::table('impuesto_comentarios')->where('id', $id)->update(['adjunto_nombre' => null, 'adjunto_almacen' => null, 'adjunto_tam' => null, 'updated_at' => now()]);
        if (! DB::table('impuesto_comentarios')->where('adjunto_almacen', $c->adjunto_almacen)->exists()
            && ! ImpuestoDocumento::where('almacen', $c->adjunto_almacen)->exists()) {
            Storage::disk('local')->delete($c->adjunto_almacen);
        }
    }

    /** Al elegir un fichero sin haber escrito texto se guarda ya como comentario (si no, parecía subido y no quedaba en ningún sitio). */
    public function updatedComArchivo(): void
    {
        if ($this->comArchivo && $this->comOb && trim($this->comTexto) === '') {
            $this->comentar();
        }
    }

    public function comentar(): void
    {
        abort_unless($this->comOb, 422);
        $this->autorizarCasilla($this->comOb);
        $this->validate(['comArchivo' => 'nullable|file|max:20480'], ['comArchivo.max' => 'El fichero pesa más de 20 MB.', 'comArchivo.file' => 'No se ha podido subir el fichero.']);
        $texto = trim($this->comTexto);
        if ($texto === '' && ! $this->comArchivo) {
            return;
        }
        $adj = ['adjunto_nombre' => null, 'adjunto_almacen' => null, 'adjunto_tam' => null];
        if ($this->comArchivo) {
            $nombre = mb_substr(basename(str_replace('\\', '/', (string) $this->comArchivo->getClientOriginalName())), -200);
            $ext = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($nombre, PATHINFO_EXTENSION)));
            $sha = hash_file('sha256', $this->comArchivo->getRealPath());
            $almacen = 'impuestos/adjuntos/'.$sha.($ext !== '' ? '.'.mb_substr($ext, 0, 8) : '');
            if (! Storage::disk('local')->exists($almacen)) {
                Storage::disk('local')->put($almacen, fopen($this->comArchivo->getRealPath(), 'rb'));
            }
            $adj = ['adjunto_nombre' => $nombre, 'adjunto_almacen' => $almacen, 'adjunto_tam' => $this->comArchivo->getSize()];
        }
        DB::table('impuesto_comentarios')->insert(['entidad_impuesto_id' => $this->comOb, 'ejercicio' => $this->ejercicio, 'periodo' => $this->comPer,
            'texto' => mb_substr($texto, 0, 2000), 'obligatorio' => $this->comObligatorio, 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()] + $adj);
        $this->comTexto = '';
        $this->comArchivo = null;
    }

    public function borrarComentario(int $id): void
    {
        $c = DB::table('impuesto_comentarios')->find($id);
        if (! $c) {
            return;
        }
        $this->autorizarCasilla($c->entidad_impuesto_id);
        abort_unless($c->user_id === auth()->id() || $this->puedeTodos(), 403);   // el suyo; Admin y Suma, cualquiera
        DB::table('impuesto_comentarios')->where('id', $id)->delete();
        if ($c->adjunto_almacen && ! DB::table('impuesto_comentarios')->where('adjunto_almacen', $c->adjunto_almacen)->exists()) {
            Storage::disk('local')->delete($c->adjunto_almacen);   // nadie más usa ese fichero
        }
    }

    /** Datos de la ventana de comentarios abierta. */
    public function getComentariosAbiertosProperty(): array
    {
        if (! $this->comOb) {
            return [];
        }
        $ob = DB::table('entidad_impuestos as ei')->join('entidades as e', 'e.id', '=', 'ei.entidad_id')->join('impuesto_modelos as m', 'm.id', '=', 'ei.modelo_id')
            ->where('ei.id', $this->comOb)->first(['ei.etiqueta', 'e.entidad', 'm.codigo', 'm.desfase']);
        $lista = DB::table('impuesto_comentarios as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->leftJoin('users as v', 'v.id', '=', 'c.validado_user_id')
            ->where(['c.entidad_impuesto_id' => $this->comOb, 'c.ejercicio' => $this->ejercicio, 'c.periodo' => $this->comPer])
            ->orderBy('c.id')->get(['c.id', 'c.texto', 'c.user_id', 'c.created_at', 'c.adjunto_nombre', 'c.adjunto_tam', 'c.obligatorio', 'c.validado_at', 'v.name as validador', 'u.name']);

        return ['ob' => $ob, 'lista' => $lista];
    }

    // ------------------------------------------------------------------ PDF de OneDrive

    public function actualizarPdfs(): void
    {
        abort_unless($this->puedeTodos(), 403);
        if (DB::table('tareas')->where('proceso', 'pc.impuestos_pdfs')->whereIn('estado', ['pendiente', 'en_curso'])->exists()) {
            $this->aviso = 'Ya hay una búsqueda de PDF en marcha.';

            return;
        }
        $this->tareaPdfs = ColaTareas::crear('pc.impuestos_pdfs', ['anios' => [$this->ejercicio]], ColaTareas::pcElegido() ?: null, auth()->id());
        $this->aviso = 'Pedido a un PC: buscará los PDF en OneDrive (puede tardar unos minutos).';
    }

    // ------------------------------------------------------------------ quitar PDF / Excel

    /**
     * Borra de Appmos un PDF o Excel de una casilla (el original sigue en OneDrive). Se elimina el fichero del servidor; si venía de OneDrive
     * queda solo una marca (sin fichero) para que la búsqueda no lo vuelva a subir. Solo Admin y Suma.
     */
    public function quitarPdf(int $id): void
    {
        abort_unless($this->puedeTodos(), 403);
        $d = ImpuestoDocumento::whereNull('quitado_at')->find($id);
        if (! $d) {
            return;
        }
        $nombre = $d->nombre;
        $almacen = $d->almacen;
        $deOneDrive = (bool) $d->ruta_origen;
        if ($deOneDrive) {
            $d->update(['quitado_at' => now(), 'quitado_por' => auth()->id()]);
        } else {
            $d->delete();
        }
        if (! ImpuestoDocumento::where('almacen', $almacen)->whereNull('quitado_at')->exists() && ! DB::table('impuesto_comentarios')->where('adjunto_almacen', $almacen)->exists()) {
            Storage::disk('local')->delete($almacen);
        }
        $this->aviso = '«'.$nombre.'» borrado de Appmos.'.($deOneDrive ? ' (El de OneDrive no se toca y no se vuelve a subir.)' : '');
    }

    /** Botón «Actualizar libros IVA»: un PC mira si los Excel «IVA …» registrados en las casillas 303 se han modificado a mano en OneDrive. (Además lo hacen solos cada pocos minutos.) */
    public function actualizarLibros(): void
    {
        abort_unless($this->puedeTodos(), 403);
        if (DB::table('tareas')->where('proceso', 'pc.libros_iva_sync')->whereIn('estado', ['pendiente', 'en_curso'])->exists()) {
            $this->aviso = 'Ya hay una actualización de libros en marcha.';

            return;
        }
        ColaTareas::crear('pc.libros_iva_sync', [], ColaTareas::pcElegido() ?: null, auth()->id());
        $this->aviso = 'Pedido a un PC: mirará si has modificado algún libro de IVA en OneDrive y lo actualizará aquí.';
    }

    /** Botón «Agrupar IVA y retenciones» (mes elegido): un PC deja en Grupo/Impuestos/MM Mes la versión reducida de los libros y retenciones de cada empresa. */
    public function agruparIva(): void
    {
        abort_unless($this->puedeTodos(), 403);
        if (! preg_match('/^\d{2}$/', (string) $this->vista)) {
            $this->aviso = 'Elige primero un solo mes (ene…dic) para agrupar su IVA y retenciones.';

            return;
        }
        if (DB::table('tareas')->where('proceso', 'pc.iva_grupo')->whereIn('estado', ['pendiente', 'en_curso'])->exists()) {
            $this->aviso = 'Ya hay un agrupado de IVA y retenciones en marcha.';

            return;
        }
        ColaTareas::crear('pc.iva_grupo', ['mes' => $this->ejercicio.'-'.$this->vista], ColaTareas::pcElegido() ?: null, auth()->id());
        $this->aviso = 'Pedido a un PC: agrupará el IVA y las retenciones de '.$this->vista.'/'.$this->ejercicio.' del Grupo (un minuto o dos).';
    }

    public function getTareaIvaGrupoProperty(): ?object
    {
        return DB::table('tareas')->where('proceso', 'pc.iva_grupo')->orderByDesc('id')->first(['id', 'estado', 'resultado', 'terminada_at', 'created_at']);
    }

    /** Botón «Agrupar vencimientos» (mes elegido): un PC junta los «MM Vtos …xlsx» repasados de cada empresa del Grupo en un Excel con el formato de Z:\\VENCIMIENTOS. */
    public function agruparVencimientos(): void
    {
        abort_unless($this->puedeTodos(), 403);
        if (! preg_match('/^\d{2}$/', (string) $this->vista)) {
            $this->aviso = 'Elige primero un solo mes (ene…dic) para agrupar sus vencimientos.';

            return;
        }
        if (DB::table('tareas')->where('proceso', 'pc.vencimientos_grupo')->whereIn('estado', ['pendiente', 'en_curso'])->exists()) {
            $this->aviso = 'Ya hay un agrupado de vencimientos en marcha.';

            return;
        }
        ColaTareas::crear('pc.vencimientos_grupo', ['mes' => $this->ejercicio.'-'.$this->vista], ColaTareas::pcElegido() ?: null, auth()->id());
        $this->aviso = 'Pedido a un PC: agrupará los vencimientos de '.$this->vista.'/'.$this->ejercicio.' del Grupo (unos segundos).';
    }

    public function getTareaVencGrupoProperty(): ?object
    {
        return DB::table('tareas')->where('proceso', 'pc.vencimientos_grupo')->orderByDesc('id')->first(['id', 'estado', 'resultado', 'terminada_at', 'created_at']);
    }

    public function getTareaPdfsEstadoProperty(): ?object
    {
        return DB::table('tareas')->where('proceso', 'pc.impuestos_pdfs')->orderByDesc('id')->first(['id', 'estado', 'resultado', 'terminada_at', 'created_at']);
    }

    /** Carpeta IVA de OneDrive que se eligió en el Libro de IVA para cada empresa [entidad_id => ruta relativa]: la ruta que se copia al subir un PDF/Excel al 303. */
    public function getCarpetasLibroProperty(): array
    {
        try {
            return DB::table('libro_iva_carpetas')->pluck('carpeta', 'entidad_id')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getSinAsignarProperty()
    {
        if (! $this->puedeTodos()) {
            return collect();
        }

        return DB::table('impuesto_documentos')->whereNull('quitado_at')->whereNull('entidad_id')->where('origen', 'onedrive')->whereNotNull('modelo')
            ->select('cliente_texto', DB::raw('count(*) as n'))->groupBy('cliente_texto')->orderByDesc('n')->orderBy('cliente_texto')->get();
    }

    public function getResultadosEntidadProperty()
    {
        $b = trim($this->buscarEnt);
        if (strlen($b) < 2) {
            return collect();
        }

        return DB::table('entidades')->where(fn ($w) => $w->where('entidad', 'like', "%$b%")->orWhere('alias', 'like', "%$b%"))
            ->orderByDesc('estado')->orderBy('entidad')->limit(8)->get(['id', 'entidad', 'estado']);
    }

    /** Asigna a una entidad todos los PDF con ese texto de cliente y recuerda el nombre para los próximos. */
    public function asignar(int $entidadId): void
    {
        abort_unless($this->puedeTodos() && $this->asignarTexto !== '', 403);
        $a = ImpuestosPdfs::normalizar($this->asignarTexto);
        if (strlen($a) >= 2 && DB::table('entidades')->where('id', $entidadId)->exists()) {
            DB::table('impuesto_alias')->updateOrInsert(['alias' => $a], ['entidad_id' => $entidadId, 'etiqueta' => trim($this->asignarEtiqueta), 'created_at' => now(), 'updated_at' => now()]);
            ImpuestosPdfs::reasociarSinAsignar();
        }
        $this->asignarTexto = '';
        $this->buscarEnt = '';
        $this->asignarEtiqueta = '';
    }

    /** Todo lo que pintan la pantalla y el Excel (según vista, filtros y permisos). */
    protected function datos(): array
    {
        $obs = $this->consulta()->get();
        $ids = $obs->pluck('id')->all();
        $estados = [];
        foreach (array_chunk($ids ?: [0], 1000) as $trozo) {
            DB::table('impuesto_estados')->where('ejercicio', $this->ejercicio)->whereIn('entidad_impuesto_id', $trozo)
                ->get(['entidad_impuesto_id', 'periodo', 'estado'])->each(function ($r) use (&$estados) {
                    $estados[$r->entidad_impuesto_id][$r->periodo] = $r->estado;
                });
        }
        $avisos = [];   // [entidad|bloque] => [estado, fecha]
        DB::table('impuesto_avisos')->where('ejercicio', $this->ejercicio)->get()->each(function ($r) use (&$avisos) {
            $avisos[$r->entidad_id.'|'.$r->bloque] = [$r->estado, $r->avisado_at, (bool) $r->falta];
        });
        $avisoCom = [];   // [entidad|bloque] => [[texto, autor, fecha, id, user_id]]
        DB::table('impuesto_aviso_comentarios as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->where('c.ejercicio', $this->ejercicio)
            ->orderBy('c.id')->get(['c.id', 'c.entidad_id', 'c.bloque', 'c.texto', 'c.created_at', 'c.user_id', 'u.name'])->each(function ($c) use (&$avisoCom) {
                $avisoCom[$c->entidad_id.'|'.$c->bloque][] = [$c->texto, $c->name, $c->created_at, $c->id, $c->user_id];
            });
        $docs = [];
        $entIds = $obs->pluck('entidad_id')->unique()->all();
        foreach (array_chunk($entIds ?: [0], 1000) as $trozo) {
            DB::table('impuesto_documentos')->whereNull('quitado_at')->where('ejercicio', $this->ejercicio)->whereIn('entidad_id', $trozo)->whereNotNull('periodo')
                ->orderBy('id')->get(['id', 'entidad_id', 'modelo', 'etiqueta', 'periodo', 'tipo', 'nombre', 'updated_at', 'ruta_origen'])->each(function ($d) use (&$docs) {
                    $docs[$d->entidad_id.'|'.$d->modelo.'|'.$d->etiqueta.'|'.$d->periodo][] = $d;
                });
        }
        $cuenta = ['pendiente' => 0, 'revision' => 0, 'revisado' => 0, 'presentado' => 0, 'visto' => 0, 'nopresenta' => 0];
        $modelosVis = [];
        $tiene = ['M' => [], 'T' => [], 'P' => [], 'A' => []];
        $porEnt = [];
        foreach ($obs as $ob) {
            // Las casillas «para el cliente» (303C, 111C) van en la misma columna que su impuesto (303, 111), cada una con su periodo
            $col = ['303C' => '303', '111C' => '111'][$ob->codigo] ?? $ob->codigo;
            $modelo = (object) ['codigo' => $col, 'nombre' => $ob->modelo_nombre, 'orden' => $ob->orden, 'mes_anual' => $ob->mes_anual, 'despues_de' => $ob->despues_de];
            if ($col === $ob->codigo) {
                $modelosVis[$col] = $modelo;   // el propio impuesto manda sobre su casilla de cliente (nombre y orden)
            } else {
                $modelosVis[$col] ??= $modelo;
            }
            $tiene[$ob->periodicidad][$col] = true;
            $porEnt[$ob->entidad_id][$col][] = $ob;
        }
        foreach ($porEnt as $e => $porCod) {   // en la celda, primero el impuesto y luego su casilla de cliente
            foreach ($porCod as $c => $lista) {
                usort($lista, fn ($x, $y) => (int) ($x->codigo !== $c) <=> (int) ($y->codigo !== $c));
                $porEnt[$e][$c] = $lista;
            }
        }
        uasort($modelosVis, fn ($x, $y) => $x->orden <=> $y->orden);
        $bloques = $this->bloques($modelosVis, $tiene);
        $coment = [];   // [«obligación|periodo»] => [[texto, autor, fecha]] de las casillas visibles
        foreach (array_chunk($ids ?: [0], 1000) as $trozo) {
            DB::table('impuesto_comentarios as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->where('c.ejercicio', $this->ejercicio)->whereIn('c.entidad_impuesto_id', $trozo)
                ->orderBy('c.id')->get(['c.entidad_impuesto_id', 'c.periodo', 'c.texto', 'c.created_at', 'c.adjunto_nombre', 'c.obligatorio', 'c.validado_at', 'u.name'])->each(function ($c) use (&$coment) {
                    $coment[$c->entidad_impuesto_id.'|'.$c->periodo][] = [$c->texto, $c->name, $c->created_at, $c->adjunto_nombre, (bool) $c->obligatorio && ! $c->validado_at];
                });
        }
        $filas = [];
        foreach ($obs->groupBy('entidad_id') as $entId => $lista) {
            $matriz = [];    // [bloque][columna] => [[ob, periodo, estado]]
            $resumen = [];   // [bloque] => [estado => n]  (para los bloques plegados)
            $hay = $pend = false;
            foreach ($bloques as $bl) {
                foreach ($bl['cols'] as $ci => $col) {
                    foreach ($porEnt[$entId][$col['cod']] ?? [] as $ob) {
                        $per = $col['ps'][$ob->periodicidad] ?? null;
                        $e = $per ? ($estados[$ob->id][$per] ?? null) : null;
                        if ($e === null || ($this->filtroEstados && ! in_array($e, $this->filtroEstados, true))) {
                            continue;
                        }
                        $fantasma = ! empty($col['fantasma']) && $ob->periodicidad === 'P';   // réplica del pago del 202 en el mes anterior: no cuenta dos veces
                        $matriz[$bl['k']][$ci][] = [$ob, $per, $e, $fantasma];
                        $resumen[$bl['k']][$e] = ($resumen[$bl['k']][$e] ?? 0) + 1;
                        $hay = true;
                        $pend = $pend || $e === 'pendiente';
                        if (isset($cuenta[$e]) && ! $fantasma) {
                            $cuenta[$e]++;
                        }
                    }
                }
            }
            if (! $hay || ($this->soloPendientes && ! $pend)) {
                continue;
            }
            if ($this->filtroAviso !== '') {
                $coincide = false;
                foreach (array_keys($matriz) as $bk) {
                    [$av, , $falta] = $avisos[$entId.'|'.$bk] ?? ['sin_comunicar', null, false];
                    if ($this->filtroAviso === 'falta' ? $falta : $av === $this->filtroAviso) {
                        $coincide = true;
                        break;
                    }
                }
                if (! $coincide) {
                    continue;
                }
            }
            $filas[$entId] = ['ent' => $lista->first(), 'matriz' => $matriz, 'resumen' => $resumen];
        }
        // columnas que de verdad se usan (no se pintan impuestos/bloques sin ninguna casilla)
        $usadas = [];
        foreach ($filas as $f) {
            foreach ($f['matriz'] as $bk => $cols) {
                foreach (array_keys($cols) as $ci) {
                    $usadas[$bk][$ci] = true;
                }
            }
        }
        foreach ($bloques as $i => $bl) {
            $bloques[$i]['cols'] = array_filter($bl['cols'], fn ($ci) => isset($usadas[$bl['k']][$ci]), ARRAY_FILTER_USE_KEY);
            if (! $bloques[$i]['cols']) {
                unset($bloques[$i]);
            }
        }
        $modelos = DB::table('impuesto_modelos')->where('activo', true)->get(['codigo', 'nombre'])->sortBy('codigo', SORT_NATURAL | SORT_FLAG_CASE)->values();   // alfabético por código

        return ['filas' => $filas, 'bloques' => $bloques, 'pet' => $this->peticiones(array_keys($filas)), 'coment' => $coment, 'avisos' => $avisos, 'avisoCom' => $avisoCom, 'obsPorId' => $obs->keyBy('id'), 'estados' => $estados, 'docs' => $docs, 'cuenta' => $cuenta, 'modelos' => $modelos,
            'grupos' => DB::table('entidad_grupos')->orderBy('nombre')->get(['id', 'nombre'])];
    }

    public function render()
    {
        return view('livewire.impuestos', $this->datos());
    }

    /** Excel con la lista tal como está filtrada (vista, buscador, filtros), con todos los bloques desplegados, los colores de las marcas y los comentarios. */
    public function exportarExcel()
    {
        abort_unless(auth()->user()?->can('impuestos.ver'), 403);
        $d = $this->datos();
        $hoja = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ws = $hoja->getActiveSheet()->setTitle('Impuestos '.$this->ejercicio);
        $fila0 = 1;
        $ws->setCellValue([1, 1], 'Impuestos '.$this->ejercicio.' · vista '.$this->vistaTexto().' · '.($this->verTodos ? 'todos los clientes' : 'mis clientes').' · '.now()->format('d/m/Y H:i'));
        $ws->getStyle([1, 1])->getFont()->setBold(true)->setSize(12);
        $h1 = 3; $h2 = 4; $h3 = 5; $primeraDatos = 6;
        $ws->setCellValue([1, $h3], 'Cliente');
        $ws->setCellValue([2, $h3], 'Resp.');
        $gris = 'FFE5E7EB';
        $col = 3;
        $mapa = [];   // [bloque][ci] => columna del Excel
        foreach ($d['bloques'] as $bl) {
            $ini = $col;
            $gAnt = null; $gIni = $col;
            foreach ($bl['cols'] as $ci => $c) {
                if ($gAnt !== null && $c['g'] !== $gAnt) {
                    $ws->setCellValue([$gIni, $h2], $gAnt);
                    $ws->mergeCells([$gIni, $h2, $col - 1, $h2]);
                    $gIni = $col;
                }
                $gAnt = $c['g'];
                $ws->setCellValue([$col, $h3], (ctype_digit((string) $c['cod']) ? 'M' : '').$c['cod']);
                $mapa[$bl['k']][$ci] = $col;
                $col++;
            }
            if ($gAnt !== null) {
                $ws->setCellValue([$gIni, $h2], $gAnt);
                $ws->mergeCells([$gIni, $h2, $col - 1, $h2]);
            }
            $ws->setCellValue([$ini, $h1], $bl['titulo']);
            $ws->mergeCells([$ini, $h1, $col - 1, $h1]);
            // barra gruesa a la izquierda de cada bloque
            $ws->getStyle([$ini, $h1, $ini, $primeraDatos + count($d['filas'])])->getBorders()->getLeft()->setBorderStyle('medium');
        }
        $ult = max($col - 1, 2);
        $ws->getStyle([1, $h1, $ult, $h3])->applyFromArray(['font' => ['bold' => true], 'alignment' => ['horizontal' => 'center'],
            'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => $gris]]]);
        $r = $primeraDatos;
        foreach ($d['filas'] as $f) {
            $ws->setCellValue([1, $r], $f['ent']->entidad.($f['ent']->estado_ent != 1 ? ' (baja)' : ''));
            $ws->setCellValue([2, $r], $f['ent']->resp);
            foreach ($f['matriz'] as $bk => $cols) {
                foreach ($cols as $ci => $lista) {
                    $c = $mapa[$bk][$ci] ?? null;
                    if (! $c) {
                        continue;
                    }
                    $txt = [];
                    $coms = [];
                    foreach ($lista as [$ob, $per, $e]) {
                        $txt[] = ($ob->etiqueta !== '' ? mb_substr($ob->etiqueta, 0, 3).' ' : '').($e === 'no' ? '' : Imp::LETRA[$e]);
                        foreach ($d['coment'][$ob->id.'|'.$per] ?? [] as $cm) {
                            $coms[] = ($cm[1] ?: '—').' · '.\Illuminate\Support\Carbon::parse($cm[2])->format('d/m/Y H:i').': '.$cm[0].($cm[3] ? ' [adjunto: '.$cm[3].']' : '');
                        }
                    }
                    $ws->setCellValue([$c, $r], trim(implode(' ', $txt)));
                    $estado = $lista[0][2];
                    if (! empty($lista[0][3])) {   // réplica fantasma del 202: sin relleno, en gris
                        $ws->setCellValue([$c, $r], trim(implode(' ', $txt)).' (réplica)');
                        $ws->getStyle([$c, $r])->getFont()->setItalic(true)->getColor()->setARGB('FF9CA3AF');
                    } elseif ($estado !== 'no') {
                        $ws->getStyle([$c, $r])->applyFromArray(['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                            'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'FF'.strtoupper(ltrim(Imp::COLOR[$estado], '#'))]]]);
                    }
                    $ws->getStyle([$c, $r])->getAlignment()->setHorizontal('center');
                    if ($coms) {
                        $ws->getComment([$c, $r])->getText()->createTextRun(implode("\n", $coms));
                    }
                }
            }
            $r++;
        }
        $ws->getColumnDimension('A')->setWidth(38);
        $ws->getColumnDimension('B')->setWidth(14);
        for ($i = 3; $i <= $ult; $i++) {
            $ws->getColumnDimensionByColumn($i)->setWidth(6.5);
        }
        $ws->freezePane([3, $primeraDatos]);
        // Leyenda en otra hoja
        $ley = $hoja->createSheet()->setTitle('Leyenda');
        $i = 1;
        foreach (['pendiente', 'revision', 'revisado', 'presentado', 'visto', 'nopresenta'] as $e) {
            $ley->setCellValue([1, $i], Imp::LETRA[$e]);
            $ley->setCellValue([2, $i], Imp::ESTADOS[$e]);
            $ley->getStyle([1, $i])->applyFromArray(['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']], 'alignment' => ['horizontal' => 'center'],
                'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'FF'.strtoupper(ltrim(Imp::COLOR[$e], '#'))]]]);
            $i++;
        }
        $ley->setCellValue([2, $i], 'Casilla vacía: no tiene que presentarlo');
        $ley->getColumnDimension('B')->setWidth(42);
        $hoja->setActiveSheetIndex(0);
        $nombre = 'Impuestos_'.$this->ejercicio.'_'.($this->vista === 'anio' ? 'año' : str_replace(',', '-', $this->vista)).'.xlsx';

        return response()->streamDownload(function () use ($hoja) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($hoja))->save('php://output');
        }, $nombre, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
