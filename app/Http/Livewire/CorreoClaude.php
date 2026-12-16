<?php

namespace App\Http\Livewire;

use App\Http\Livewire\Concerns\ArchivarEnviados;
use App\Http\Livewire\Concerns\BotonesCorreo;
use App\Http\Livewire\Concerns\SeleccionCorreo;
use App\Models\ConfidencialidadDoc;
use App\Support\Confidencialidad as Conf;
use App\Support\CorreoDirecciones;
use App\Support\CorreoHtml;
use App\Support\GraphMail;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * «✉ Correo» (19-nov-2026): bandeja de entrada a la izquierda, el correo en el centro (se ve en claro SOLO aquí, nunca sale hacia Anthropic) y a la derecha lo que se quiere hacer con él.
 * Para trabajar con Claude el correo (cuerpo + adjuntos) pasa por el mismo anonimizador que la pantalla Confidencialidad (se reutiliza todo): primera pasada automática,
 * «dar por bueno» (borra el original) y chat con Claude, que solo ve lo anonimizado. Lo puede usar cualquier usuario con el permiso correo.ver (19-nov-2026) y cada uno lee SOLO su buzón.
 */
class CorreoClaude extends Component
{
    use ArchivarEnviados, BotonesCorreo, SeleccionCorreo, WithFileUploads;

    public string $busqueda = '';
    public string $convVer = 'pendientes';   // en «solo con conversación»: pendientes | cerradas | todas
    public bool $enTodo = true;          // al buscar: en todo el buzón (si no, solo en la carpeta abierta)
    public int $max = 40;
    public ?string $sel = null;
    /** Orden de la lista (como Outlook): fecha | de | para | asunto, y sentido asc | desc. Vale para todas las carpetas. */
    public string $orden = 'fecha';
    public string $sentido = 'desc';
    public bool $revisarSel = false;     // se ha cambiado la vista: el abierto sigue si sale en la lista nueva; si no, el primero
    public bool $autoPrimero = true;     // al entrar (o cambiar de carpeta) se abre el primer correo de la lista
    /** Carpeta que se ve: «inbox» o el id de Graph. */
    public string $carpeta = 'inbox';
    /** Carpetas con las subcarpetas desplegadas (ids). */
    public array $abiertas = [];
    public bool $mostrarMover = false;
    /** Filtro «solo correos con conversación con Claude», estén en la carpeta que estén. */
    public bool $soloConv = false;
    protected array $convCarpetas = [];   // carpetas (ids) donde hay algún correo con conversación
    public string $convCarpeta = '';      // con el filtro de conversaciones: carpeta pulsada ('' = todas)
    public string $filtroCarpeta = '';
    public string $perfil = 'estricto';
    public string $nombres = '';
    public string $empresas = '';
    public string $instruccion = '';
    public string $aviso = '';
    /** Captura de pantalla pegada con Ctrl+V en el chat (solo conversaciones SIN anonimizar) y las ya añadidas al próximo mensaje. */
    public $captura = null;
    public array $capturasPendientes = [];
    /** Voluntario: ver las imágenes del correo (las incrustadas y las remotas). Por defecto no, para no avisar al remitente de que se ha abierto. */
    public bool $verImagenes = false;
    /** Borrador propuesto por Claude (editable antes de crearlo en Outlook). */
    public string $bModo = 'respuesta';     // respuesta | nuevo
    public bool $bTodos = false;
    public string $bPara = '';
    public string $bAsunto = '';
    public string $bTexto = '';
    public string $bHash = '';
    public string $bHecho = '';
    /** Adjuntos voluntarios del borrador: ficheros subidos, adjuntos del correo original (ids de Graph) y el id del último borrador creado a mano. */
    public array $subidasAdj = [];
    public array $adjOriginales = [];
    public string $bBorradorId = '';
    /** Vista previa de un adjunto de imagen del correo abierto (id de Graph). */
    public ?string $verAdj = null;

    // ---- Responder desde la propia pantalla (5-dic-2026). Solo se envía lo que escribe y confirma el usuario ----
    public bool $respondiendo = false;
    public bool $rTodos = false;
    public string $rPara = '';
    public string $rCc = '';
    public string $rTexto = '';
    public string $rHtml = '';           // el mismo texto con formato (negritas, listas, imágenes pegadas)
    public string $rCampo = '';          // campo de direcciones en el que se está escribiendo (para sugerir)
    public $rSubidas = [];
    public string $rModo = 'respuesta';  // respuesta | reenvio | nuevo
    public string $rAsunto = '';
    public ?int $rBoton = null;          // botón que abrió el cuadro (lo que haya que hacer con el original tras enviar)
    public string $rConfirmar = '';      // huella de lo que se ha pedido confirmar: si algo cambia, hay que volver a pedirlo

    public function hydrate(): void
    {
        abort_unless(auth()->user()?->can('correo.ver'), 403);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('correo.ver'), 403);
        $this->soloConv = (bool) auth()->user()->correo_solo_conv;   // se entra como se dejó: con el filtro de conversaciones no se carga la bandeja entera
        $ver = (string) auth()->user()->correo_conv_ver;
        $this->convVer = in_array($ver, ['pendientes', 'cerradas', 'todas'], true) ? $ver : 'pendientes';
    }

    /**
     * Caché de lo que se lee del buzón. Contiene datos personales (asuntos, cuerpos, adjuntos): solo se guarda dentro del almacén cifrado de Confidencialidad;
     * si está cerrado, no se guarda en ningún disco (caché en memoria de la petición).
     */
    protected function cache(): \Illuminate\Contracts\Cache\Repository
    {
        if (! Conf::almacenAbierto()) {
            return Cache::store('array');
        }
        $dir = storage_path('app/confidencialidad/_cache_correo');
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return Cache::store('correo');
    }

    /** El buzón es SIEMPRE el del usuario que está conectado (nunca uno elegido en pantalla): cada uno ve solo el suyo. */
    protected function buzon(): string
    {
        $e = (string) auth()->user()?->email;
        abort_if($e === '', 403, 'Tu usuario no tiene correo.');

        return mb_strtolower($e);
    }

    protected function lineas(string $t): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', $t) ?: []), fn ($x) => mb_strlen($x) >= 3)));
    }

    public function alternarConv(): void
    {
        $this->limpiarMarcas();
        $this->revisarSel = true;
        $this->soloConv = ! $this->soloConv;
        auth()->user()->forceFill(['correo_solo_conv' => $this->soloConv])->save();
        $this->convCarpeta = '';
        $this->max = 40;
        $this->aviso = '';
    }

    /** Correos cuyas conversaciones están todas marcadas como cerradas. */
    protected function idsCerradas(): array
    {
        $mias = fn () => ConfidencialidadDoc::where('user_id', auth()->id())->whereNotNull('correo_id')->whereNotNull('tarea_id');

        return array_values(array_diff($mias()->where('cerrada', true)->pluck('correo_id')->unique()->all(), $mias()->where('cerrada', false)->pluck('correo_id')->all()));
    }

    /** De los correos con conversación, los que tocan según se esté viendo pendientes, cerradas o todas. */
    protected function idsSegunEstado(array $ids): array
    {
        if ($this->convVer === 'todas') {
            return $ids;
        }
        $cerradas = $this->idsCerradas();

        return array_values($this->convVer === 'cerradas' ? array_intersect($ids, $cerradas) : array_diff($ids, $cerradas));
    }

    public function verConversaciones(string $cuales): void
    {
        abort_unless(in_array($cuales, ['pendientes', 'cerradas', 'todas'], true), 422);
        $this->limpiarMarcas();
        $this->revisarSel = true;
        $this->convVer = $cuales;
        auth()->user()->forceFill(['correo_conv_ver' => $cuales])->save();
        $this->convCarpeta = '';
        $this->aviso = '';
    }

    /** Marca (o desmarca) como cerrada la conversación con Claude de un correo. */
    public function alternarCerrada(string $id): void
    {
        $docs = ConfidencialidadDoc::where('user_id', auth()->id())->where('correo_id', $id);
        abort_unless((clone $docs)->whereNotNull('tarea_id')->exists(), 422);
        $cerrar = ! in_array($id, $this->idsCerradas(), true);
        $sale = $this->soloConv && $this->convVer !== 'todas' && $id === $this->sel && ! $this->hayTextoEscrito();       // va a desaparecer de la lista que se está viendo
        $siguiente = $sale ? $this->siguienteTras([$id]) : null;
        $docs->toBase()->update(['cerrada' => $cerrar]);                // sin tocar updated_at: no altera el orden
        if ($sale) {
            if ($siguiente !== null) {
                $this->seleccionar($siguiente);
            } else {
                $this->cerrarRespuesta();
                $this->sel = null;
                $this->autoPrimero = true;
            }
        }
        $this->aviso = $cerrar ? 'Conversación cerrada.' : 'Conversación abierta de nuevo (pendiente).';
    }

    /** Ids de los correos de este usuario con conversación con Claude (hay una petición hecha), los últimos primero. */
    protected function idsConConversacion(): array
    {
        return ConfidencialidadDoc::where('user_id', auth()->id())->whereNotNull('correo_id')->whereNotNull('tarea_id')
            ->latest('updated_at')->pluck('correo_id')->unique()->values()->all();
    }

    /** Lista del filtro «con conversación»: los correos de esas conversaciones, de cualquier carpeta (con la carpeta en la que están). */
    protected function listaConConversacion(array $ids): array
    {
        $b = $this->buzon();
        $out = [];
        foreach (array_slice($this->idsSegunEstado($ids), 0, 80) as $id) {
            $r = $this->cache()->remember('correo_claude_res_'.md5($this->v().$b.$id), 120, fn () => GraphMail::resumen($b, $id) ?? ['_falta' => true]);
            if (! empty($r['_falta'])) {
                $r = $this->reencontrar($id);          // su id ya no vale (lo movieron/borraron fuera de Appmos): se busca por asunto y se actualiza
                if (! $r) {                            // no aparece: se da por perdido y deja de contar (la conversación queda guardada, sin correo)
                    ConfidencialidadDoc::where('user_id', auth()->id())->where('correo_id', $id)->update(['correo_id' => null]);
                    continue;
                }
            }
            if (($r['carpetaId'] ?? '') !== '') {
                $r['carpeta'] = $this->cache()->remember('correo_claude_nc_'.md5($b.$r['carpetaId']), 600, fn () => GraphMail::nombreCarpeta($b, $r['carpetaId']));
            }
            $out[] = $r;
        }
        $f = mb_strtolower(trim($this->busqueda));
        if ($f !== '') {
            $out = array_values(array_filter($out, fn ($c) => str_contains(mb_strtolower($c['asunto'].' '.$c['nombre'].' '.$c['de']), $f)));
        }
        $this->convCarpetas = array_values(array_unique(array_filter(array_column($out, 'carpetaId'))));
        if ($this->convCarpeta !== '') {
            $out = array_values(array_filter($out, fn ($c) => ($c['carpetaId'] ?? '') === $this->convCarpeta));
        }
        usort($out, fn ($x, $y) => strcmp($y['fecha'], $x['fecha']));
        if ($this->convCarpeta !== '' && $this->convCarpeta === $this->idBorradores()) {
            // Borradores se ve entero aunque se filtre por conversación: el borrador al que se refiere una conversación es otro correo y no la tiene
            return GraphMail::recientes($b, $this->max, $this->busqueda, $this->convCarpeta);
        }

        return $out;
    }

    /** Reencuentra por su asunto un correo cuyo id ya no existe y deja guardado el id nuevo en su conversación. */
    protected function reencontrar(string $idViejo): ?array
    {
        $docs = ConfidencialidadDoc::where('user_id', auth()->id())->where('correo_id', $idViejo)->get();
        $titulo = (string) ($docs->first()->titulo ?? '');
        $asunto = trim((string) preg_replace('/^Correo[^:]*:\s*/u', '', $titulo));
        $r = $asunto !== '' ? GraphMail::buscarPorAsunto($this->buzon(), $asunto) : null;
        if (! $r) {
            return null;
        }
        foreach ($docs as $d) {
            $d->update(['correo_id' => $r['id']]);
        }
        $this->cache()->forget('correo_claude_res_'.md5($this->v().$this->buzon().$idViejo));

        return $r;
    }

    public function irACarpeta(string $id): void
    {
        $this->limpiarMarcas();
        $this->cerrarArchivo();
        $this->revisarSel = true;
        $this->carpeta = $id;
        $this->convCarpeta = $this->soloConv ? $id : '';
        $this->max = 40;
        $this->busqueda = '';
        $this->mostrarMover = false;
        $this->aviso = '';
    }

    public function alternar(string $id): void
    {
        $this->abiertas = in_array($id, $this->abiertas, true) ? array_values(array_diff($this->abiertas, [$id])) : [...$this->abiertas, $id];
    }

    /** Desde el «Mover a…» de arriba: los marcados o, si no hay, el abierto. */
    public function moverA(string $destino): void
    {
        if ($this->marcados) {
            $this->moverVarios($destino);
        } elseif ($this->sel) {
            $this->mover($destino);
        } else {
            $this->aviso = 'No hay ningún correo elegido.';
        }
        $this->mostrarMover = false;
    }

    public function cerrarMover(): void
    {
        $this->mostrarMover = false;
        $this->mostrarMoverVarios = false;
    }

    public function abrirMover(): void
    {
        $this->mostrarMover = ! $this->mostrarMover;
        $this->filtroCarpeta = '';
    }

    /** Mueve el correo abierto a otra carpeta. */
    public function mover(string $destino): void
    {
        abort_unless($this->sel && $destino !== '', 422);
        $this->moverId($destino, $this->sel);
    }

    /** «Eliminar» como en Outlook: el correo va a Elementos eliminados (se puede recuperar de allí; no se borra para siempre desde esta pantalla). */
    public function eliminar(): void
    {
        abort_unless($this->sel, 422);
        $this->eliminarId($this->sel);
    }

    /** Lo mismo desde la 🗑 de la lista, sin tener que abrir el correo. */
    public function eliminarId(string $id): void
    {
        abort_unless($id !== '', 422);
        $destino = $this->arbol()['eliminados'] ?? null;
        if (! $destino) {
            $this->aviso = 'No se ha encontrado la carpeta de elementos eliminados.';

            return;
        }
        $this->aviso = '';
        $this->moverId($destino, $id);
        if ($this->aviso === 'Correo movido.') {
            $this->aviso = 'Correo enviado a Elementos eliminados.';
        }
    }

    /** Mueve un correo concreto (el que se arrastra a una carpeta). Graph le da un id nuevo: se cierra el abierto y se refresca todo. */
    /** Pulsar una columna: ordena por ella; pulsar la misma otra vez invierte el sentido (fecha empieza por lo más nuevo, el resto de A a Z). */
    public function ordenarPor(string $campo): void
    {
        if (! in_array($campo, ['fecha', 'de', 'para', 'asunto'], true)) {
            return;
        }
        if ($this->orden === $campo) {
            $this->sentido = $this->sentido === 'asc' ? 'desc' : 'asc';
        } else {
            $this->orden = $campo;
            $this->sentido = $campo === 'fecha' ? 'desc' : 'asc';
        }
        $this->autoPrimero = false;
    }

    protected function ordenar(array $lista): array
    {
        $clave = fn ($c) => match ($this->orden) {
            'de' => mb_strtolower((string) (($c['nombre'] ?? '') ?: ($c['de'] ?? ''))),
            'para' => mb_strtolower((string) ($c['para'] ?? '')),
            'asunto' => mb_strtolower((string) ($c['asunto'] ?? '')),
            default => (string) ($c['fecha'] ?? ''),
        };
        $mult = $this->sentido === 'asc' ? 1 : -1;
        usort($lista, fn ($x, $y) => $mult * (strnatcasecmp($clave($x), $clave($y)) ?: strcmp((string) ($y['fecha'] ?? ''), (string) ($x['fecha'] ?? ''))));

        return $lista;
    }

    /** La lista que se está viendo. */
    protected function listaActual(array $idsConversacion): array
    {
        return $this->soloConv
            ? $this->listaConConversacion($idsConversacion)
            : $this->cache()->remember($this->claveLista(), 30, fn () => $this->busquedaGlobal() ? $this->buscarEnTodo() : GraphMail::recientes($this->buzon(), $this->max, $this->busqueda, $this->carpeta));
    }

    protected function busquedaGlobal(): bool
    {
        return ! $this->soloConv && $this->enTodo && trim($this->busqueda) !== '';
    }

    /** La lista mezcla correos de varias carpetas (búsqueda en todo el buzón o filtro de conversaciones). */
    protected function listaMezclada(): bool
    {
        return $this->soloConv || $this->busquedaGlobal();
    }

    protected function buscarEnTodo(): array
    {
        $rutas = array_column($this->todasLasCarpetas(), 'ruta', 'id');

        return array_map(fn ($c) => $c + ['carpeta' => $rutas[$c['carpetaId']] ?? ''], GraphMail::buscarTodo($this->buzon(), $this->busqueda, $this->max));
    }

    public function updatedConvCarpeta(): void
    {
        $this->limpiarMarcas();
        $this->revisarSel = true;
    }

    /** Tras cambiar de vista: el abierto sigue seleccionado si la vista nueva lo enseña; si no, se pasa al primero. */
    protected function ajustarSeleccion(array &$lista): void
    {
        $this->revisarSel = $this->autoPrimero = false;
        if ($this->sel && $this->hayTextoEscrito()) {
            return;                                                  // a medio escribir: no se cambia de correo
        }
        if ($this->sel && ! in_array($this->sel, array_column($lista, 'id'), true) && ! $this->listaMezclada() && $this->busqueda === '' && $this->max < 200) {
            $r = GraphMail::resumen($this->buzon(), $this->sel);     // ¿es de esta carpeta pero más antiguo que lo cargado?
            $aqui = $this->carpeta === 'inbox' ? $this->arbol()['inbox'] : $this->carpeta;
            if ($r && $r['carpetaId'] === $aqui) {
                $antes = $this->max;
                $this->max = 200;
                $mas = $this->ordenar($this->listaActual($this->idsConConversacion()));
                if (in_array($this->sel, array_column($mas, 'id'), true)) {
                    $lista = $mas;
                } else {
                    $this->max = $antes;
                }
            }
        }
        if ($this->sel && in_array($this->sel, array_column($lista, 'id'), true)) {
            $this->dispatch('correo-sel');

            return;
        }
        $this->cerrarRespuesta();
        $this->verImagenes = false;
        $this->verAdj = null;
        $this->instruccion = $this->bTexto = $this->bHash = $this->bHecho = $this->bPara = $this->bBorradorId = '';
        $this->subidasAdj = $this->adjOriginales = [];
        $this->sel = $lista[0]['id'] ?? null;
    }

    protected function idBorradores(): string
    {
        $b = $this->buzon();

        return (string) $this->cache()->remember('correo_claude_idborr_'.md5($b), 3600, fn () => (string) GraphMail::carpetaConocida($b, 'drafts'));
    }

    /** Desde la conversación: abre Borradores con el que dejó Claude seleccionado. */
    public function verBorrador(): void
    {
        $d = $this->doc();
        $id = (string) ($d ? (Conf::leerMeta($d)['borrador_auto']['id'] ?? '') : '') ?: $this->bBorradorId;
        abort_if($id === '', 422);
        $this->irACarpeta($this->idBorradores());
        $this->sel = $id;
    }

    protected function idsDeLaLista(): array
    {
        try {
            return array_column($this->ordenar($this->listaActual($this->idsConConversacion())), 'id');
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Flechas arriba (-1) y abajo (+1): correo anterior o siguiente de la lista. */
    public function paso(int $d): void
    {
        if ($this->hayTextoEscrito()) {
            $this->aviso = 'No cambio de correo para no perder lo que estás escribiendo: envíalo, guárdalo o descártalo.';

            return;
        }
        $ids = $this->idsDeLaLista();
        if (! $ids) {
            return;
        }
        $i = array_search($this->sel, $ids, true);
        $j = $i === false ? 0 : max(0, min(count($ids) - 1, $i + ($d < 0 ? -1 : 1)));
        if ($ids[$j] !== $this->sel) {
            $this->seleccionar($ids[$j]);
            $this->dispatch('correo-sel');
        }
    }

    public function moverId(string $destino, string $id, bool $leer = true): void
    {
        abort_unless($id !== '' && $destino !== '', 422);
        if ($destino === $this->carpeta && ! $this->listaMezclada()) {
            return;                                   // soltarlo en la carpeta donde ya está
        }
        $siguiente = $id === $this->sel ? $this->siguienteTras([$id]) : null;
        $nuevo = $this->moverUno($destino, $id, $leer);
        if ($nuevo === null) {
            $this->aviso = 'No se ha podido mover el correo.';

            return;
        }
        if ($id === $this->sel) {
            if ($this->hayTextoEscrito()) {
                $this->sel = $nuevo !== '' ? $nuevo : $id;   // a medio escribir: sigue abierto para no perder el texto
            } elseif ($siguiente !== null) {
                $this->seleccionar($siguiente);
                $this->dispatch('correo-sel');
            } else {
                $this->cerrarRespuesta();
                $this->sel = null;
                $this->autoPrimero = true;
            }
        }
        $this->mostrarMover = false;
        Cache::forever('correo_claude_v', $this->v() + 1);     // listas y recuentos de carpetas: se vuelven a pedir
        $this->aviso = 'Correo movido.';
    }

    /** Carpetas de primer nivel (las de siempre primero) con las subcarpetas desplegadas, en una lista plana con su nivel. */
    /** Orden de carpetas como en Outlook: un «_» delante sube la carpeta (y cuantos más, más arriba). */
    public static function compararCarpetas(string $a, string $b): int
    {
        $k = fn (string $n) => str_replace('_', '!', mb_strtolower($n));

        return strnatcmp($k($a), $k($b));
    }

    protected function arbol(?array $solo = null): array
    {
        $b = $this->buzon();
        $conocidas = $this->cache()->remember('correo_claude_conocidas_'.md5($b), 3600, function () use ($b) {
            $o = [];
            foreach (['inbox', 'drafts', 'sentitems', 'deleteditems', 'junkemail', 'archive'] as $i => $n) {
                if ($id = GraphMail::carpetaConocida($b, $n)) {
                    $o[$id] = $i;
                }
            }

            return $o;
        });
        $raiz = $this->cache()->remember('correo_claude_raiz_'.md5($this->v().$b), 120, fn () => GraphMail::carpetasHijas($b));
        usort($raiz, fn ($x, $y) => (($conocidas[$x['id']] ?? 99) <=> ($conocidas[$y['id']] ?? 99)) ?: self::compararCarpetas($x['nombre'], $y['nombre']));
        $plana = [];
        $mantener = $abrir = null;
        if ($solo !== null) {                  // filtro de conversaciones: solo las carpetas con alguna y las que las contienen (abiertas); Borradores, siempre
            if (($borradores = array_search(1, $conocidas, true)) !== false) {
                $solo[] = $borradores;
            }
            $mantener = $abrir = [];
            $raizIds = array_column($raiz, 'id');
            foreach ($solo as $leaf) {
                $x = $leaf;
                for ($i = 0; $x && $i < 8; $i++) {
                    $mantener[$x] = true;
                    if ($x !== $leaf) {
                        $abrir[$x] = true;
                    }
                    if (in_array($x, $raizIds, true)) {
                        break;
                    }
                    $x = $this->cache()->remember('correo_claude_padre_'.md5($b.$x), 3600, fn () => GraphMail::carpetaPadre($b, $x) ?? '');
                }
            }
        }
        $anadir = function (array $lista, int $nivel) use (&$anadir, &$plana, $b, $mantener, $abrir) {
            foreach ($lista as $c) {
                if ($mantener !== null && ! isset($mantener[$c['id']])) {
                    continue;
                }
                $abierta = in_array($c['id'], $this->abiertas, true) || isset($abrir[$c['id']]);
                $plana[] = $c + ['nivel' => $nivel, 'abierta' => $abierta];
                if ($abierta && $c['hijos'] > 0) {
                    $h = $this->cache()->remember('correo_claude_hijas_'.md5($this->v().$b.$c['id']), 120, fn () => GraphMail::carpetasHijas($b, $c['id']));
                    usort($h, fn ($x, $y) => self::compararCarpetas($x['nombre'], $y['nombre']));
                    $anadir($h, $nivel + 1);
                }
            }
        };
        $anadir($raiz, 0);

        return ['plana' => $plana, 'inbox' => array_search(0, $conocidas, true), 'borradores' => array_search(1, $conocidas, true), 'enviados' => array_search(2, $conocidas, true), 'eliminados' => array_search(3, $conocidas, true)];
    }

    /** Todas las carpetas con su ruta (para el selector de «Mover a…»), recorridas por niveles; tope de 300 por si el buzón es enorme. */
    protected function todasLasCarpetas(): array
    {
        $b = $this->buzon();

        return $this->cache()->remember('correo_claude_todas3_'.md5($b), 600, function () use ($b) {
            $out = [];
            $cola = array_map(fn ($c) => $c + ['ruta' => $c['nombre']], GraphMail::carpetasHijas($b));
            while ($cola && count($out) < 300) {
                $c = array_shift($cola);
                $out[] = ['id' => $c['id'], 'ruta' => $c['ruta']];
                if ($c['hijos'] > 0) {
                    foreach (GraphMail::carpetasHijas($b, $c['id']) as $h) {
                        $cola[] = $h + ['ruta' => $c['ruta'].' / '.$h['nombre']];
                    }
                }
            }
            // «Mover a…»: alfabético por el nombre de la propia carpeta (sin guiones bajos iniciales ni tildes), no por la ruta entera
            $clave = function (array $c): string {
                $n = trim((string) preg_replace('/^.*\s\/\s/u', '', $c['ruta']), " _\t");

                return mb_strtolower((string) (iconv('UTF-8', 'ASCII//TRANSLIT', $n) ?: $n));
            };
            usort($out, fn ($x, $y) => strnatcmp($clave($x), $clave($y)) ?: strcmp($x['ruta'], $y['ruta']));

            return $out;
        });
    }

    /** Direcciones válidas de un texto (separadas por coma, punto y coma o espacios). */
    protected function direcciones(string $t): array
    {
        return array_values(array_filter(preg_split('/[\s,;]+/', $t) ?: [], fn ($x) => filter_var($x, FILTER_VALIDATE_EMAIL)));
    }

    protected function firma(): string
    {
        return Conf::firmaDe(auth()->user());
    }

    /** Usa la última respuesta de Claude entera como borrador (si no la dio entre ---BORRADOR--- y ---FIN---). */
    public function usarRespuesta(): void
    {
        $d = $this->doc();
        abort_unless($d, 422);
        foreach (array_reverse(Conf::conversacion($d)) as $r) {
            if ($r['quien'] === 'claude') {
                $this->bTexto = trim($r['texto']);
                $this->bHash = md5('manual'.$this->bTexto);
                $this->bHecho = '';

                return;
            }
        }
    }

    public function verAdjunto(?string $id): void
    {
        $this->verAdj = ($id === null || $id === $this->verAdj) ? null : $id;
    }

    /** Adjunta al borrador $borradorId lo que se haya elegido (adjuntos del correo original y ficheros subidos). Devuelve cuántos. */
    protected function aplicarAdjuntos(string $borradorId): int
    {
        $this->validate(['subidasAdj.*' => 'file|max:12288'], ['subidasAdj.*.max' => 'Cada fichero puede pesar hasta 12 MB.', 'subidasAdj.*.file' => 'Fichero no válido.']);
        $n = 0;
        foreach ($this->adjOriginales as $aid) {
            $a = GraphMail::adjuntoContenido($this->buzon(), $this->sel, $aid);
            $bytes = base64_decode($a['bytes'], true);
            if ($bytes === false || $bytes === '') {
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'adj_');
            file_put_contents($tmp, $bytes);
            try {
                GraphMail::adjuntar($this->buzon(), $borradorId, $a['nombre'], $tmp);
                $n++;
            } finally {
                @unlink($tmp);
            }
        }
        foreach ($this->subidasAdj as $f) {
            GraphMail::adjuntar($this->buzon(), $borradorId, $f->getClientOriginalName(), $f->getRealPath());
            $n++;
        }
        $this->adjOriginales = [];
        $this->subidasAdj = [];

        return $n;
    }

    /** Añade adjuntos a un borrador ya creado (el de la última petición, o el creado a mano). */
    public function adjuntarAlBorrador(): void
    {
        $d = $this->doc();
        $id = (string) ($d ? (Conf::leerMeta($d)['borrador_auto']['id'] ?? '') : '') ?: $this->bBorradorId;
        if ($id === '') {
            $this->aviso = 'Todavía no hay un borrador creado al que adjuntar.';

            return;
        }
        try {
            $n = $this->aplicarAdjuntos($id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->aviso = 'No se han podido adjuntar los ficheros al borrador.';

            return;
        }
        $this->aviso = $n ? "Se han añadido {$n} adjunto(s) al borrador. Si ya lo tenías abierto en Outlook, ciérralo y vuelve a abrirlo (F9)." : 'No has elegido ningún adjunto.';
    }

    /** Crea el borrador en el Outlook de quien está conectado (carpeta Borradores; no se envía nada). */
    public function crearBorrador(): void
    {
        abort_unless($this->sel, 422);
        $this->validate(['bTexto' => 'required|string|min:3|max:20000', 'bModo' => 'required|in:respuesta,nuevo', 'bAsunto' => 'nullable|string|max:250', 'bPara' => 'nullable|string|max:500'],
            ['bTexto.required' => 'El borrador está vacío.', 'bTexto.min' => 'El borrador está vacío.']);
        $html = GraphMail::html(rtrim($this->bTexto)."\n\n".$this->firma()).GraphMail::pieRgpd();      // texto + firma + logo + pie legal
        try {
            $id = $this->bModo === 'respuesta'
                ? GraphMail::crearBorradorRespuesta($this->buzon(), $this->sel, $html, $this->bTodos)
                : GraphMail::crearBorradorHtml($this->buzon(), $this->direcciones($this->bPara), [], trim($this->bAsunto) ?: '(sin asunto)', $html);
            $this->bBorradorId = $id;
            $n = $this->aplicarAdjuntos($id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->aviso = 'No se ha podido crear el borrador en Outlook.';

            return;
        }
        $this->bHecho = 'Borrador creado en tu carpeta Borradores de Outlook (no se envía solo)'.($n ? " con {$n} adjunto(s)" : '').'. Revísalo y envíalo desde Outlook.';
    }

    /** Abre el cuadro de respuesta del correo abierto, con los destinatarios que pondría Outlook (editables). */
    public function responder(bool $todos = false): void
    {
        abort_unless($this->sel, 422);
        $m = $this->mensaje();
        $yo = $this->buzon();
        $sinMi = fn (array $l) => array_values(array_filter($l, fn ($a) => mb_strtolower($a) !== $yo));
        $mio = mb_strtolower($m['de']) === $yo;                     // respondiendo a un correo que envié yo: va a quien se lo envié
        $para = $this->direcciones($mio ? $m['para'] : (($m['responderA'] ?? '') ?: $m['de']));
        $cc = [];
        if ($todos) {
            $para = array_values(array_unique(array_merge($para, $sinMi($this->direcciones($m['para'])))));
            $cc = array_values(array_diff($sinMi($this->direcciones($m['cc'])), $para));
        }
        $this->respondiendo = true;
        $this->rModo = 'respuesta';
        $this->rBoton = null;
        $this->rAsunto = '';
        $this->rTodos = $todos;
        $this->rPara = implode(', ', $para ?: [$m['de']]);
        $this->rCc = implode(', ', $cc);
        $this->rConfirmar = '';
        $this->aviso = '';
        $this->resetValidation();
    }

    /** Abre el cuadro para reenviar el correo abierto o para escribir uno nuevo (desde un botón). */
    protected function abrirCorreo(string $modo, string $para, string $asunto, ?int $boton): void
    {
        if ($this->hayTextoEscrito()) {
            $this->aviso = 'No abro otro correo para no perder lo que estás escribiendo: envíalo, guárdalo o descártalo.';

            return;
        }
        $this->cerrarRespuesta();
        $this->respondiendo = true;
        $this->rModo = $modo;
        $this->rPara = $para;
        $this->rAsunto = $asunto;
        $this->rBoton = $boton;
        $this->aviso = '';
        $this->resetValidation();
    }

    public function cerrarRespuesta(): void
    {
        $this->rModo = 'respuesta';
        $this->rAsunto = '';
        $this->rBoton = null;
        $this->respondiendo = $this->rTodos = false;
        $this->rPara = $this->rCc = $this->rTexto = $this->rHtml = $this->rCampo = $this->rConfirmar = '';
        $this->rSubidas = [];
    }

    /** Valida la respuesta y devuelve [para, cc], o null si hay algo mal (queda explicado en pantalla). */
    protected function validarRespuesta(): ?array
    {
        abort_unless($this->respondiendo && ($this->sel || $this->rModo === 'nuevo'), 422);
        $texto = $this->rModo === 'respuesta' && ! str_contains($this->rHtml, '<img') ? 'required|string|min:2|max:20000' : 'nullable|string|max:20000';      // reenvío o correo nuevo pueden ir sin texto, como en Outlook
        $this->validate(['rHtml' => 'nullable|string|max:'.($this->rModo === 'borrador' ? 8000000 : 4000000), 'rTexto' => $texto, 'rAsunto' => 'nullable|string|max:250', 'rPara' => 'required|string|max:2000', 'rCc' => 'nullable|string|max:2000', 'rSubidas.*' => 'file|max:12288'],
            ['rHtml.max' => 'El texto pesa demasiado: quita alguna imagen pegada y adjúntala como fichero.', 'rTexto.required' => 'Escribe la respuesta.', 'rTexto.min' => 'Escribe la respuesta.', 'rPara.required' => 'Falta el destinatario.', 'rSubidas.*.max' => 'Cada fichero puede pesar hasta 12 MB.']);
        $out = [];
        foreach (['rPara', 'rCc'] as $campo) {
            $trozos = array_values(array_filter(array_map(fn ($t) => trim($t, " \t<>"), preg_split('/[,;\n]+/', $this->{$campo}) ?: []), fn ($t) => $t !== ''));
            $malos = array_filter($trozos, fn ($t) => ! filter_var($t, FILTER_VALIDATE_EMAIL));
            if ($malos) {
                $this->addError($campo, 'Dirección no válida: '.implode(', ', $malos).' (sepáralas con comas).');

                return null;
            }
            $out[] = $trozos;
        }

        return $out;
    }

    protected function huellaRespuesta(): string
    {
        return sha1(json_encode([$this->rModo === 'nuevo' ? null : $this->sel, $this->rModo, $this->rAsunto, $this->rPara, $this->rCc, trim($this->rTexto), sha1($this->rHtml), array_map(fn ($f) => $f->getClientOriginalName(), (array) $this->rSubidas)]));
    }

    /** Primer paso del envío: se enseña a quién va y hay que confirmar. */
    public function pedirEnvio(): void
    {
        $this->rConfirmar = $this->validarRespuesta() === null ? '' : $this->huellaRespuesta();
    }

    /** Monta la respuesta en Borradores (con la cita, la firma y los adjuntos) y devuelve su id. */
    protected function montarRespuesta(array $para, array $cc): string
    {
        $imagenes = [];
        if (trim($this->rHtml) !== '') {
            ['html' => $cuerpo, 'imagenes' => $imagenes] = CorreoHtml::limpiar($this->rHtml);
            $html = '<div style="font-family:Calibri,Arial,sans-serif;font-size:11pt">'.$cuerpo.'</div>'.GraphMail::html("\n".$this->firma()).GraphMail::pieRgpd();
        } else {
            $html = GraphMail::html(rtrim($this->rTexto)."\n\n".$this->firma()).GraphMail::pieRgpd();
        }
        if ($this->rModo === 'borrador') {                    // el borrador ya existe: destinatarios, asunto, texto si se ha editado y adjuntos nuevos
            $id = (string) $this->sel;
            $imagenes = [];
            if ($this->rHtml !== '') {
                ['html' => $nuevoCuerpo, 'imagenes' => $imagenes] = CorreoHtml::reconstruir((string) GraphMail::mensaje($this->buzon(), $id)['html'], $this->rHtml);
                GraphMail::cuerpoBorrador($this->buzon(), $id, $nuevoCuerpo);
            }
            GraphMail::destinatarios($this->buzon(), $id, $para, $cc, trim($this->rAsunto), true);
        } elseif ($this->rModo === 'nuevo') {
            $id = GraphMail::crearBorradorHtml($this->buzon(), $para, $cc, trim($this->rAsunto) ?: '(sin asunto)', $html);
        } else {
            $reenvio = $this->rModo === 'reenvio';
            $id = GraphMail::crearBorradorRespuesta($this->buzon(), $this->sel, $html, $this->rTodos, $reenvio);      // al reenviar, Graph lleva los adjuntos del original
            GraphMail::destinatarios($this->buzon(), $id, $para, $cc, ($reenvio ? 'RV: ' : 'RE: ').($this->mensaje()['asunto'] ?? ''));
        }
        foreach ($imagenes as $i) {
            GraphMail::adjuntarInline($this->buzon(), $id, $i['cid'], $i['tipo'], $i['base64']);
        }
        foreach ((array) $this->rSubidas as $f) {
            GraphMail::adjuntar($this->buzon(), $id, $f->getClientOriginalName(), $f->getRealPath());
        }

        return $id;
    }

    /** Tras cambiar un borrador, lo que estaba en caché de él ya no vale. */
    protected function olvidarMensaje(): void
    {
        foreach (['correo_claude_msg_', 'correo_claude_img_', 'correo_claude_adj_'] as $k) {
            $this->cache()->forget($k.md5($this->buzon().'|'.$this->sel));
        }
        Cache::forever('correo_claude_v', $this->v() + 1);
    }

    public function guardarRespuesta(): void
    {
        if (($d = $this->validarRespuesta()) === null) {
            return;
        }
        try {
            $this->montarRespuesta(...$d);
        } catch (\Throwable $e) {
            report($e);
            $this->aviso = 'No se ha podido guardar el borrador. No se ha enviado nada.';

            return;
        }
        if ($this->rModo === 'borrador') {
            $this->olvidarMensaje();
        }
        $this->cerrarRespuesta();
        $this->aviso = 'Guardado en Borradores de Outlook. No se ha enviado.';
    }

    /** Segundo paso: envía. Cada respuesta sale una sola vez (guardia de 10 minutos) y nunca se reintenta sola. */
    public function enviarRespuesta(): void
    {
        if (! $this->respondiendo || $this->rConfirmar === '') {
            return;                                   // doble clic o ya enviado: nada que hacer
        }
        if (($d = $this->validarRespuesta()) === null || $this->rConfirmar !== $this->huellaRespuesta()) {
            $this->rConfirmar = '';
            $this->aviso = 'La respuesta ha cambiado: revísala y vuelve a pulsar «Enviar».';

            return;
        }
        $guardia = 'correo_respuesta_'.auth()->id().'_'.$this->rConfirmar;
        if (! Cache::add($guardia, 1, 600)) {
            $this->rConfirmar = '';
            $this->aviso = 'Esta misma respuesta ya se ha mandado hace un momento: mira Enviados.';

            return;
        }
        try {
            $id = $this->montarRespuesta(...$d);
        } catch (\Throwable $e) {
            report($e);
            Cache::forget($guardia);                  // no se llegó a enviar: se puede volver a intentar
            $this->rConfirmar = '';
            $this->aviso = 'No se ha podido preparar la respuesta. No se ha enviado nada.';

            return;
        }
        try {
            GraphMail::enviarBorrador($this->buzon(), $id);
        } catch (\Throwable $e) {
            report($e);
            $this->rConfirmar = '';
            $this->aviso = 'Microsoft no ha confirmado el envío. Antes de repetirlo mira Enviados y Borradores en Outlook.';

            return;
        }
        $a = implode(', ', array_merge(...$d));
        try {
            CorreoDirecciones::usadas($this->buzon(), array_merge(...$d));
        } catch (\Throwable $e) {
            report($e);
        }
        $que = ['respuesta' => 'Respuesta enviada', 'reenvio' => 'Correo reenviado', 'nuevo' => 'Correo enviado', 'borrador' => 'Borrador enviado'][$this->rModo] ?? 'Enviado';
        $eraBorrador = $this->rModo === 'borrador';
        $siguiente = $eraBorrador ? $this->siguienteTras([$this->sel]) : null;
        $boton = $this->rBoton && $this->rModo === 'reenvio' ? $this->misBotones()->find($this->rBoton) : null;
        $original = $this->sel;
        $this->cerrarRespuesta();
        Cache::forever('correo_claude_v', $this->v() + 1);
        if ($eraBorrador) {                     // ya no está en Borradores
            $this->sel = $siguiente;
            $this->autoPrimero = $siguiente === null;
        }
        $fallo = $boton && ! $this->aplicarBoton($boton, $original) ? ' '.$this->aviso : '';
        $this->aviso = $que.' a '.$a.'.'.$fallo;
    }

    protected function hayTextoEscrito(): bool
    {
        if ($this->respondiendo && $this->rModo === 'borrador') {
            return $this->rHtml !== '';                 // solo si se ha tocado el texto
        }

        return $this->respondiendo && (trim($this->rTexto) !== '' || str_contains($this->rHtml, '<img'));
    }

    /** «✉ Nuevo» */
    public function nuevoCorreo(): void
    {
        $this->abrirCorreo('nuevo', '', '', null);
    }

    /** «➜ Reenviar» el correo abierto. */
    public function reenviar(): void
    {
        abort_unless($this->sel, 422);
        $this->abrirCorreo('reenvio', '', '', null);
    }

    /** En Borradores: revisar destinatarios y asunto y enviar el borrador tal como está. */
    public function abrirBorrador(): void
    {
        abort_unless($this->sel, 422);
        $m = $this->mensaje();
        abort_unless($m['borrador'] ?? false, 422);
        $this->abrirCorreo('borrador', $m['para'], $m['asunto'], null);
        $this->rCc = $m['cc'];
    }

    public function updatedRPara(): void
    {
        $this->rCampo = 'rPara';
    }

    public function updatedRCc(): void
    {
        $this->rCampo = 'rCc';
    }

    public function elegirDireccion(string $email): void
    {
        abort_unless(in_array($this->rCampo, ['rPara', 'rCc'], true), 422);
        $t = $this->{$this->rCampo};
        $corte = max((int) strrpos(','.$t, ','), (int) strrpos(';'.$t, ';'));
        $antes = rtrim(substr($t, 0, $corte), " ,;");
        $this->{$this->rCampo} = ($antes === '' ? '' : $antes.', ').$email.', ';
        $this->rCampo = '';
        $this->rConfirmar = '';
    }

    /** ✕ junto a una sugerencia: no vuelve a salir. */
    public function olvidarDireccion(string $email): void
    {
        CorreoDirecciones::ocultar($this->buzon(), $email);
    }

    protected function sugerencias(): array
    {
        if (! $this->respondiendo || ! in_array($this->rCampo, ['rPara', 'rCc'], true)) {
            return [];
        }
        $trozos = preg_split('/[,;]/', $this->{$this->rCampo}) ?: [''];
        $q = trim((string) array_pop($trozos));
        if (mb_strlen($q) < 2) {
            return [];
        }
        try {
            CorreoDirecciones::cosechar($this->buzon());
        } catch (\Throwable $e) {
            report($e);
        }

        return CorreoDirecciones::sugerir($this->buzon(), $q, array_merge($this->direcciones($this->rPara), $this->direcciones($this->rCc)));
    }

    public function seleccionar(string $id): void
    {
        $this->limpiarMarcas();
        $this->cerrarRespuesta();
        $this->sel = $id;
        $this->verImagenes = false;
        $this->bTexto = $this->bHash = $this->bHecho = $this->bPara = $this->bBorradorId = '';
        $this->subidasAdj = $this->adjOriginales = [];
        $this->verAdj = null;
        $this->bModo = 'respuesta';
        $this->bTodos = false;
        $this->instruccion = '';
        $this->aviso = '';
        $this->marcarAlAbrir($id);
    }

    public function masCorreos(): void
    {
        $this->max = min($this->max + 40, 200);
    }

    public function refrescar(): void
    {
        $this->cache()->forget($this->claveLista());
        $this->aviso = '';
    }

    /** Versión de la caché de listas y carpetas: se sube al mover un correo (así no se vacía la caché de toda la aplicación). */
    protected function v(): int
    {
        return (int) Cache::get('correo_claude_v', 1);
    }

    protected function claveLista(): string
    {
        return 'correo_claude_lista_'.md5($this->v().'|'.$this->buzon().'|'.$this->carpeta.'|'.$this->max.'|'.mb_strtolower(trim($this->busqueda)).'|'.(int) $this->enTodo);
    }

    /** El documento anonimizado de este correo (el último de quien está conectado), si ya se preparó. */
    protected function doc(): ?ConfidencialidadDoc
    {
        return $this->sel ? ConfidencialidadDoc::where('user_id', auth()->id())->where('correo_id', $this->sel)->latest('id')->first() : null;
    }

    protected function docOFalla(): ConfidencialidadDoc
    {
        $d = $this->doc();
        abort_unless($d, 422);

        return $d;
    }

    /** Trae el correo (cuerpo + adjuntos) y lo anonimiza en segundo plano. */
    public function preparar(bool $enviar = false): void
    {
        $this->aviso = '';
        abort_unless($this->sel, 422);
        $this->validate(['perfil' => 'required|in:estricto,contable,mercantil']);
        if ($enviar) {
            $this->validate(['instruccion' => 'required|string|min:3|max:4000'], ['instruccion.required' => 'Escribe qué quieres que haga Claude.', 'instruccion.min' => 'Escribe qué quieres que haga Claude.']);
        }
        if (! Conf::almacenAbierto()) {
            $this->aviso = Conf::MENSAJE_CERRADO;

            return;
        }
        try {
            $m = $this->mensaje();
            $archivos = Conf::archivosDeCorreo($this->buzon(), $this->sel);
        } catch (\Throwable $e) {
            $this->aviso = 'No se ha podido traer el correo del buzón.';

            return;
        }
        $d = Conf::crear(auth()->user(), array_slice($archivos, 0, 25), $this->lineas($this->nombres), $this->lineas($this->empresas), $this->perfil, mb_substr('Correo: '.($m['asunto'] ?? ''), 0, 120), $enviar ? $this->instruccion : null);
        $d->update(['correo_id' => $this->sel]);
        $this->nombres = $this->empresas = '';
        if ($enviar) {
            $this->instruccion = '';
        }
        $this->aviso = $d->estado === 'error' ? '' : ($enviar ? 'Anonimizando en segundo plano; en cuanto termine se envía a Claude solo (no hace falta que esperes aquí).'
            : 'Anonimizando en segundo plano (los adjuntos escaneados tardan). Cuando termine podrás revisarlo.');
    }

    /** Voluntario: trabajar el correo con Claude SIN anonimizar (la pantalla ya ha pedido confirmación). */
    public function sinAnonimizar(): void
    {
        $this->aviso = '';
        abort_unless($this->sel, 422);
        try {
            $m = $this->mensaje();
            $archivos = Conf::archivosDeCorreo($this->buzon(), $this->sel);
        } catch (\Throwable $e) {
            $this->aviso = 'No se ha podido traer el correo del buzón.';

            return;
        }
        [$d, $omitidos] = Conf::crearSinAnonimizar(auth()->user(), $archivos, mb_substr('Correo (sin anonimizar): '.($m['asunto'] ?? ''), 0, 120));
        $d->update(['correo_id' => $this->sel]);
        $extra = $omitidos ? 'No se incluyen estos adjuntos (solo PDF, imágenes y texto): '.implode(', ', $omitidos).'. ' : '';
        if (mb_strlen(trim($this->instruccion)) >= 3) {          // con el texto ya escrito se envía en el mismo paso
            Conf::pedirAClaude($d, auth()->user(), $this->instruccion);
            $this->instruccion = '';
            $this->aviso = 'Enviado a Claude tal cual (sin anonimizar). '.$extra.'La respuesta sale aquí en cuanto la tenga.';

            return;
        }
        $this->aviso = 'Listo: el correo irá a Claude tal cual. '.$extra.'Escribe qué quieres que haga.';
    }

    public function darPorBueno(): void
    {
        $d = $this->docOFalla();
        abort_unless($d->estado === 'borrador', 422);
        Conf::finalizar($d, false);
        $this->aviso = 'Hecho: el original se ha borrado del servidor. Ya puedes pedirle algo a Claude con el correo anonimizado.';
    }

    /** Vuelve a empezar con otro perfil o más nombres (borra el documento actual y su mapa). */
    public function descartar(): void
    {
        Conf::borrar($this->docOFalla());
        $this->aviso = 'Documento anonimizado y su mapa borrados.';
    }

    /** Qué pasa de verdad con el mensaje que espera respuesta (en cola, trabajando y desde cuándo, o nada en marcha). */
    private function estadoClaude(int $tareaId): string
    {
        $c = \Illuminate\Support\Facades\DB::table('tareas')->where('proceso', 'claude.todo')->whereIn('estado', ['pendiente', 'en_curso'])
            ->whereRaw("json_extract(parametros, '$.tarea_id') = ?", [$tareaId])->orderByDesc('id')->first();
        if (! $c) {
            return '⚠ No hay nada en marcha para este mensaje (Claude en pausa, sin autorizar o falló). Vuelve a enviarlo.';
        }
        $desde = \Illuminate\Support\Carbon::parse($c->estado === 'en_curso' ? $c->iniciada_at : $c->created_at);
        $hace = (int) abs($desde->diffInMinutes(now()));
        $cuando = $desde->format('H:i').($hace ? " (hace {$hace} min)" : '');
        if ($c->estado === 'en_curso') {
            $pc = \Illuminate\Support\Facades\DB::table('trabajadores')->where('id', $c->trabajador_id)->value('nombre');

            return "⚙ Claude está trabajando en ello en {$pc} desde las {$cuando}. La respuesta sale sola aquí.";
        }

        return "⏳ En cola desde las {$cuando}: todavía no lo ha cogido ningún PC.";
    }

    public function pedir(?string $texto = null): void
    {
        $d = $this->docOFalla();
        abort_unless(in_array($d->estado, ['borrador', 'listo'], true), 422);
        if ($texto !== null) {
            $this->instruccion = $texto;
        }
        $this->validate(['instruccion' => 'required|string|min:3|max:4000'], ['instruccion.required' => 'Escribe qué quieres que haga Claude.']);
        $nueva = ! $d->tarea_id;
        $texto = $this->instruccion;
        if ($this->capturasPendientes && Conf::esClaro($d)) {
            $texto .= "\n\n[Capturas de pantalla pegadas con este mensaje (están entre los ficheros del documento; léelas con Read): ".implode(', ', $this->capturasPendientes).']';
        }
        $this->capturasPendientes = [];
        Conf::pedirAClaude($d, auth()->user(), $texto);
        if ($d->correo_id) {                    // si se le vuelve a pedir algo, la conversación vuelve a estar pendiente
            ConfidencialidadDoc::where('user_id', auth()->id())->where('correo_id', $d->correo_id)->toBase()->update(['cerrada' => false]);
        }
        $this->instruccion = '';
        $this->aviso = $nueva ? 'Petición enviada. debajo verás si está en cola o trabajando; la respuesta sale aquí.' : 'Indicación enviada a Claude.';
    }

    /** Ctrl+V de una imagen en el chat: solo en conversaciones sin anonimizar (una captura no se puede anonimizar con fiabilidad). Viaja a Claude como fichero del documento. */
    public function updatedCaptura(): void
    {
        $f = $this->captura;
        $this->captura = null;
        if (! $f) {
            return;
        }
        $d = $this->doc();
        if (! $d || ! Conf::esClaro($d)) {
            $this->aviso = 'Las capturas solo se admiten en conversaciones «sin anonimizar» (una captura no se puede anonimizar con fiabilidad).';
            try { $f->delete(); } catch (\Throwable $e) {}

            return;
        }
        $ext = strtolower($f->getClientOriginalExtension() ?: 'png');
        if (! in_array($ext, ['png', 'jpg', 'jpeg'], true) || $f->getSize() > 8 * 1024 * 1024) {
            $this->aviso = 'La captura debe ser PNG o JPG de menos de 8 MB.';
            try { $f->delete(); } catch (\Throwable $e) {}

            return;
        }
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $archivos = array_values($d->archivos ?? []);
        $dir = Conf::dir($d).'/f1';
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $nombre = sprintf('%02d', count($archivos) + 1).'_captura_'.now()->format('His').'.'.$ext;
        copy($f->getRealPath(), $dir.'/'.$nombre);
        chmod($dir.'/'.$nombre, 0600);
        try { $f->delete(); } catch (\Throwable $e) {}
        $archivos[] = 'f1/'.$nombre;
        $d->update(['archivos' => $archivos]);
        $this->capturasPendientes[] = $nombre;
        $this->aviso = '';
    }

    /** El correo abierto (con caché breve: no se guarda en la página para no viajar en cada actualización). */
    protected function mensaje(): array
    {
        return $this->cache()->remember('correo_claude_msg_'.md5($this->buzon().'|'.$this->sel), 300, fn () => GraphMail::mensaje($this->buzon(), $this->sel));
    }

    /**
     * HTML del correo listo para un iframe aislado: sin scripts. Por defecto sin imágenes (así no se «avisa» al remitente de que se ha abierto);
     * con $imagenes las incrustadas (cid:) se ponen como datos del propio correo y se permiten las remotas (https).
     *
     * @param  array<string, string>  $cid  contentId => data URI
     */
    public static function documentoSeguro(array $m, array $cid = [], bool $imagenes = false): string
    {
        $cuerpo = ($m['tipo'] ?? 'html') === 'html' ? (string) $m['html'] : '<pre style="white-space:pre-wrap;font:inherit">'.e((string) $m['html']).'</pre>';
        $cuerpo = preg_replace('/(?is)<(script|iframe|object|embed|form)\b.*?<\/\1\s*>/', '', $cuerpo);   // con su contenido
        $cuerpo = preg_replace('/(?is)<\/?(script|iframe|object|embed|form|link|meta|base)\b[^>]*>/', '', $cuerpo);   // restos sin cierre
        if ($imagenes && $cid) {
            $cuerpo = preg_replace_callback('/cid:([^"\'\s)>]+)/i', fn ($x) => $cid[strtolower(trim($x[1], '<>'))] ?? $x[0], $cuerpo);
        }

        return '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:'.($imagenes ? ' https:' : '').'">'
            .'<style>body{font:14px/1.45 Calibri,Arial,sans-serif;margin:12px;color:#222;word-wrap:break-word}img{max-width:100%}table{max-width:100%}</style></head><body>'.$cuerpo.'</body></html>';
    }

    /** Imágenes del correo como data URI, por su contentId (en minúsculas). Solo se piden a Graph si se ha pulsado «Mostrar imágenes». */
    protected function imagenesIncrustadas(): array
    {
        return $this->cache()->remember('correo_claude_img_'.md5($this->buzon().'|'.$this->sel), 300, function () {
            $out = [];
            foreach (GraphMail::adjuntos($this->buzon(), $this->sel) as $a) {
                if ($a['cid'] !== '' && str_starts_with($a['tipo'], 'image/') && strlen($a['bytes']) < 4_000_000) {
                    $out[strtolower($a['cid'])] = 'data:'.$a['tipo'].';base64,'.$a['bytes'];
                }
            }

            return $out;
        });
    }

    public function render()
    {
        $aviso = '';
        $sinPermiso = '';
        $idsConversacion = $this->idsConConversacion();
        $lista = [];
        $cerrado = ! GraphMail::configurado();
        if (! $cerrado) {
            try {
                $lista = $this->ordenar($this->listaActual($idsConversacion));
                if ($this->revisarSel) {
                    $this->ajustarSeleccion($lista);
                }
                if ($this->autoPrimero && ! $this->sel && $lista) {
                    $this->sel = $lista[0]['id'];
                    $this->autoPrimero = false;
                }
            } catch (\App\Support\GraphSinPermiso $e) {
                $sinPermiso = $e->getMessage();        // el buzón de este usuario aún no está en el grupo de Exchange de Appmos: el texto dice qué hacer
            } catch (\Throwable $e) {
                $aviso = 'No se ha podido leer el buzón ('.class_basename($e).').';
            }
        }
        $idsConversacion = $this->idsConConversacion();      // otra vez: la lista pudo dar por perdidas conversaciones cuyo correo ya no existe
        $carpetas = ['plana' => [], 'inbox' => null, 'eliminados' => null, 'borradores' => null];
        $recientes = [];
        $destinos = [];
        if (! $cerrado) {
            try {
                $carpetas = $this->arbol($this->soloConv ? $this->convCarpetas : null);
                if ($this->mostrarMover || $this->mostrarMoverVarios) {
                    $recientes = trim($this->filtroCarpeta) === '' ? $this->destinosRecientes() : [];
                    $f = mb_strtolower(trim($this->filtroCarpeta));
                    $destinos = array_values(array_filter($this->todasLasCarpetas(), fn ($c) => $f === '' || str_contains(mb_strtolower($c['ruta']), $f)));
                }
            } catch (\Throwable $e) {
                $aviso = $aviso ?: 'No se han podido leer las carpetas ('.class_basename($e).').';
            }
        }
        $m = null;
        $adjuntos = [];
        if ($this->sel && ! $cerrado) {
            try {
                $m = $this->mensaje();
                $adjuntos = collect($this->cache()->remember('correo_claude_adj_'.md5($this->buzon().'|'.$this->sel), 300, fn () => GraphMail::adjuntosInfo($this->buzon(), $this->sel)))->reject(fn ($a) => $a['incrustado'])->values()->all();
            } catch (\Throwable $e) {
                $aviso = 'No se ha podido abrir ese correo.';
            }
        }
        $vistaAdj = null;
        if ($this->verAdj && $m) {
            try {
                $x = $this->cache()->remember('correo_claude_vista_'.md5($this->buzon().'|'.$this->sel.'|'.$this->verAdj), 300, fn () => GraphMail::adjuntoContenido($this->buzon(), $this->sel, $this->verAdj));
                if (str_starts_with($x['tipo'], 'image/') && strlen($x['bytes']) < 8_000_000) {
                    $vistaAdj = 'data:'.$x['tipo'].';base64,'.$x['bytes'];
                }
            } catch (\Throwable $e) {
                $this->aviso = 'No se ha podido abrir ese adjunto.';
            }
        }
        $doc = $this->doc();
        $texto = null;
        $imagenes = [];
        $conversacion = [];
        $progreso = [];
        $claro = $doc ? Conf::esClaro($doc) : false;
        $auto = $doc && $doc->estado === 'procesando' && ! empty(Conf::leerMeta($doc)['auto']);
        if ($doc && $doc->estado !== 'error') {
            foreach ($doc->archivos ?? [] as $n => $a) {
                if (str_ends_with($a, '.txt')) {
                    $texto .= (str_contains($a, '/') ? '— '.$a." —\n" : '').mb_substr((string) @file_get_contents(Conf::dir($doc).'/'.$a), 0, 20000)."\n\n";
                } else {
                    $imagenes[] = $n;
                }
            }
            $conversacion = Conf::conversacion($doc);
            $progreso = $doc->estado === 'procesando' ? Conf::progreso($doc) : [];
        }
        $hayRespuesta = false;
        $borradorAuto = $doc ? (Conf::leerMeta($doc)['borrador_auto'] ?? null) : null;
        foreach (array_reverse($conversacion) as $r) {
            if ($r['quien'] === 'claude') {
                $hayRespuesta = true;
                // las marcas ---BORRADOR--- / ---FIN---, cada una en su línea (no si Claude solo las nombra dentro de una frase)
                if (preg_match('/^[ \t]*-{3}\s*BORRADOR\s*-{3}[ \t]*\R(.*?)\R[ \t]*-{3}\s*FIN\s*-{3}[ \t]*$/msu', $r['texto'], $mm) && md5(trim($mm[1])) !== $this->bHash
                    && (Conf::leerMeta($doc)['borrador_auto']['hash'] ?? null) !== md5(trim($mm[1]))) {      // los ya creados solos no se vuelven a ofrecer
                    $this->bHash = md5(trim($mm[1]));
                    $this->bTexto = trim($mm[1]);
                    $this->bAsunto = (string) ($m['asunto'] ?? '');
                    $this->bHecho = '';
                }
                break;
            }
        }
        $esperaClaude = $doc && $doc->tarea_id && (count($conversacion) === 0 || end($conversacion)['quien'] === 'yo');
        $estadoClaude = $esperaClaude ? $this->estadoClaude((int) $doc->tarea_id) : '';
        $cid = [];
        if ($m && $this->verImagenes) {
            try {
                $cid = $this->imagenesIncrustadas();
            } catch (\Throwable $e) {
                $this->aviso = 'No se han podido traer las imágenes del correo.';
            }
        }
        $seguro = $m ? self::documentoSeguro($m, $cid, $this->verImagenes) : null;
        $this->aviso = $this->aviso ?: $aviso;

        $editorBorrador = null;
        if ($this->respondiendo && $this->rModo === 'borrador' && $m) {
            try {
                $cuerpoBorrador = ($m['tipo'] ?? 'html') === 'html' ? (string) $m['html'] : nl2br(e((string) $m['html']), false);
                $editorBorrador = CorreoHtml::documentoBorrador($cuerpoBorrador, str_contains($cuerpoBorrador, 'cid:') ? $this->imagenesIncrustadas() : []);
            } catch (\Throwable $e) {
                $this->aviso = 'No se ha podido preparar el borrador para editarlo.';
            }
        }
        $buscandoEnTodo = $this->busquedaGlobal();
        $cerradas = $this->idsCerradas();
        $nPendientes = count(array_diff($idsConversacion, $cerradas));
        $nCerradas = count(array_intersect($idsConversacion, $cerradas));
        $propuestas = [];
        if (! $cerrado) {
            try {
                $enEntrada = ! $this->listaMezclada() && ($this->carpeta === 'inbox' || $this->carpeta === ($carpetas['inbox'] ?? null));
                if ($enEntrada) {
                    $propuestas = $this->propuestas($lista, $botones ?? $this->misBotones()->get());
                    if ($m && $this->sel && ! isset($propuestas[$this->sel]) && ! in_array($this->sel, array_column($lista, 'id'), true)) {
                        $propuestas += $this->propuestas([['id' => $this->sel] + $m], $this->misBotones()->get());
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $sugerencias = $this->sugerencias();
        $botones = $this->misBotones()->get();
        $destinosBoton = [];
        if ($this->editandoBotones && ! $cerrado) {
            try {
                $f = mb_strtolower(trim($this->btBuscar));
                $todas = $this->todasLasCarpetas();
                $destinosBoton = array_slice(array_values(array_filter($todas, fn ($x) => $f === '' || str_contains(mb_strtolower($x['ruta']), $f) || $x['id'] === $this->btCarpetaId)), 0, 100);
            } catch (\Throwable $e) {
                $this->aviso = 'No se han podido leer las carpetas.';
            }
        }

        return view('livewire.correo-claude', compact('propuestas', 'cerradas', 'nPendientes', 'nCerradas', 'recientes', 'editorBorrador', 'buscandoEnTodo', 'sugerencias', 'botones', 'destinosBoton', 'lista', 'm', 'adjuntos', 'doc', 'texto', 'imagenes', 'conversacion', 'progreso', 'cerrado', 'esperaClaude', 'estadoClaude', 'seguro', 'claro', 'carpetas', 'destinos', 'auto', 'sinPermiso', 'hayRespuesta', 'borradorAuto', 'vistaAdj', 'idsConversacion'));
    }
}
