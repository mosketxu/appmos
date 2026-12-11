<?php

namespace App\Http\Livewire\Concerns;

use App\Models\ConfidencialidadDoc;
use App\Support\GraphMail;
use Illuminate\Support\Facades\Cache;

/** Leído / no leído y selección de varios correos en ✉ Correo (como Outlook: casilla, Ctrl+clic, Mayús+clic, Supr). */
trait SeleccionCorreo
{
    public array $marcados = [];

    public string $ancla = '';

    public bool $mostrarMoverVarios = false;

    public function limpiarMarcas(): void
    {
        $this->marcados = [];
        $this->ancla = '';
        $this->mostrarMoverVarios = false;
    }

    public function updatedBusqueda(): void
    {
        $this->limpiarMarcas();
        $this->revisarSel = true;
    }

    public function updatedEnTodo(): void
    {
        $this->limpiarMarcas();
        $this->revisarSel = true;
    }

    public function alternarMarca(string $id): void
    {
        $this->marcados = in_array($id, $this->marcados, true) ? array_values(array_diff($this->marcados, [$id])) : array_slice([...$this->marcados, $id], -200);
        $this->ancla = $id;
    }

    /** Ctrl+clic: como en Outlook, el que ya estaba abierto entra en la selección. */
    public function marcarCtrl(string $id): void
    {
        if (! $this->marcados && $this->sel && $this->sel !== $id) {
            $this->marcados = [$this->sel];
        }
        $this->alternarMarca($id);
    }

    /** Mayús+clic: desde el último marcado (o el abierto) hasta este. */
    public function marcarRango(string $id): void
    {
        $ids = $this->idsDeLaLista();
        $a = array_search($this->ancla !== '' ? $this->ancla : $this->sel, $ids, true);
        $b = array_search($id, $ids, true);
        if ($b === false) {
            return;
        }
        $a = $a === false ? $b : $a;
        $this->marcados = array_slice(array_values(array_unique(array_merge($this->marcados, array_slice($ids, min($a, $b), abs($a - $b) + 1)))), 0, 200);
    }

    public function marcarTodos(): void
    {
        $this->marcados = array_slice($this->idsDeLaLista(), 0, 200);
    }

    /** El que queda abierto cuando se van $fuera: el primero que les siga en la lista o, si no hay, el anterior. */
    protected function siguienteTras(array $fuera): ?string
    {
        $ids = $this->idsDeLaLista();
        $i = array_search($this->sel, $ids, true);
        if ($i === false) {
            return null;
        }
        foreach (array_merge(array_slice($ids, $i + 1), array_reverse(array_slice($ids, 0, $i))) as $x) {
            if (! in_array($x, $fuera, true)) {
                return $x;
            }
        }

        return null;
    }

    /** Apunta la carpeta como la última usada (se guardan 20; Elementos eliminados no cuenta, tiene su propio botón). */
    protected function apuntarDestino(string $destino): void
    {
        $u = auth()->user();
        $antes = $u->correo_destinos ?? [];
        if (($antes[0] ?? null) === $destino) {
            return;
        }
        try {
            $b = $this->buzon();
            if ($destino === $this->cache()->remember('correo_claude_idelim_'.md5($b), 3600, fn () => (string) GraphMail::carpetaConocida($b, 'deleteditems'))) {
                return;
            }
            $u->forceFill(['correo_destinos' => array_slice(array_values(array_unique(array_merge([$destino], $antes))), 0, 20)])->save();
        } catch (\Throwable $e) {
            report($e);                                  // el correo ya está movido: que falle el histórico no lo estropea
        }
    }

    /** Las últimas carpetas usadas, con su ruta, la más reciente primero. */
    protected function destinosRecientes(): array
    {
        $ids = auth()->user()->correo_destinos ?? [];
        if (! $ids) {
            return [];
        }
        $rutas = array_column($this->todasLasCarpetas(), 'ruta', 'id');

        return array_values(array_map(fn ($id) => ['id' => $id, 'ruta' => $rutas[$id]], array_filter($ids, fn ($id) => isset($rutas[$id]) && ($this->listaMezclada() || $id !== $this->carpeta))));
    }

    /** Mueve un correo (y sus conversaciones con Claude). Devuelve su id nuevo, o null si ha fallado. */
    protected function moverUno(string $destino, string $id, bool $leer): ?string
    {
        $fila = $this->filaParaAprender($destino, $id);
        try {
            $nuevo = GraphMail::moverLote($this->buzon(), [$id], $destino, $leer)[$id] ?? null;     // marcar leído + mover en una sola petición
        } catch (\Throwable $e) {
            return null;
        }

        return $nuevo === null ? null : $this->tras($destino, $id, $nuevo, $fila);
    }

    /** Remitente y asunto, antes de mover, si el destino es un botón del usuario (para aprender a proponer). */
    protected function filaParaAprender(string $destino, string $id): ?array
    {
        return \App\Models\CorreoBoton::where('user_id', auth()->id())->where('carpeta_id', $destino)->exists() ? $this->correoPorId($id) : null;
    }

    /** Lo que se hace una vez movido (carpeta reciente, aprendizaje, conversaciones). */
    protected function tras(string $destino, string $id, string $nuevo, ?array $fila): string
    {
        $this->apuntarDestino($destino);
        try {
            if ($fila) {
                \App\Support\CorreoPropuestas::aprender($this->buzon(), $destino, (string) ($fila['de'] ?? ''), (string) ($fila['asunto'] ?? ''));
            }
        } catch (\Throwable $e) {
            report($e);
        }
        if ($nuevo !== '') {
            ConfidencialidadDoc::where('user_id', auth()->id())->where('correo_id', $id)->update(['correo_id' => $nuevo]);
        }

        return $nuevo;
    }

    public function moverVarios(string $destino, bool $leer = true): void
    {
        abort_unless($destino !== '' && $this->marcados, 422);
        if ($destino === $this->carpeta && ! $this->listaMezclada()) {
            return;
        }
        $ids = $this->marcados;
        $siguiente = in_array($this->sel, $ids, true) ? $this->siguienteTras($ids) : false;
        $fallos = [];
        $filas = [];
        foreach ($ids as $id) {
            $filas[$id] = $this->filaParaAprender($destino, $id);
        }
        try {
            $res = GraphMail::moverLote($this->buzon(), $ids, $destino, $leer);       // todos en pocas peticiones, no dos por correo
        } catch (\Throwable $e) {
            $res = [];
        }
        foreach ($ids as $id) {
            if (($res[$id] ?? null) === null) {
                $fallos[] = $id;
            } else {
                $this->tras($destino, $id, $res[$id], $filas[$id]);
            }
        }
        Cache::forever('correo_claude_v', $this->v() + 1);
        if ($siguiente !== false && ! in_array($this->sel, $fallos, true)) {
            if ($siguiente !== null) {
                $this->seleccionar($siguiente);
            } else {
                $this->cerrarRespuesta();
                $this->sel = null;
                $this->autoPrimero = true;
            }
        }
        $this->limpiarMarcas();
        $this->marcados = $fallos;
        $n = count($ids) - count($fallos);
        $this->aviso = $fallos ? 'No se han podido mover '.count($fallos).' de '.count($ids).' correos (siguen marcados).' : ($n === 1 ? 'Correo movido.' : "{$n} correos movidos.");
    }

    public function eliminarVarios(): void
    {
        $destino = $this->arbol()['eliminados'] ?? null;
        if (! $destino || ! $this->marcados) {
            return;
        }
        $n = count($this->marcados);
        $this->moverVarios($destino);
        if (! $this->marcados) {
            $this->aviso = $n === 1 ? 'Correo enviado a Elementos eliminados.' : "{$n} correos enviados a Elementos eliminados.";
        }
    }

    /** Tecla Supr: los marcados o, si no hay, el abierto. En Elementos eliminados no hace nada (esta pantalla no borra del todo). */
    public function supr(): void
    {
        if (! $this->listaMezclada() && $this->carpeta === ($this->arbol()['eliminados'] ?? null)) {
            return;
        }
        if ($this->marcados) {
            $this->eliminarVarios();
        } elseif ($this->sel && ! $this->hayTextoEscrito()) {
            $this->eliminar();
        }
    }

    /** Arrastrar a una carpeta: si el arrastrado está marcado, van todos los marcados. */
    public function soltar(string $destino, string $id): void
    {
        in_array($id, $this->marcados, true) ? $this->moverVarios($destino) : $this->moverId($destino, $id);
    }

    /** Marca como leídos o no leídos los marcados o, si no hay, el abierto. */
    public function marcarComo(bool $leido): void
    {
        $ids = $this->marcados ?: ($this->sel ? [$this->sel] : []);
        $fallos = 0;
        foreach ($ids as $id) {
            try {
                GraphMail::marcarLeido($this->buzon(), $id, $leido);
            } catch (\Throwable $e) {
                $fallos++;
            }
        }
        if ($ids) {
            Cache::forever('correo_claude_v', $this->v() + 1);
            $this->aviso = $fallos ? "No se han podido cambiar {$fallos} correos." : (count($ids) === 1 ? 'Marcado como '.($leido ? 'leído.' : 'no leído.') : count($ids).' marcados como '.($leido ? 'leídos.' : 'no leídos.'));
        }
        $this->limpiarMarcas();
    }

    /** Al abrir un correo sin leer queda leído (solo se toca Graph si en la lista figura sin leer). */
    protected function marcarAlAbrir(string $id): void
    {
        try {
            $fila = collect($this->listaActual($this->idsConConversacion()))->firstWhere('id', $id);
            if ($fila && ! $fila['leido']) {
                GraphMail::marcarLeido($this->buzon(), $id);
                Cache::forever('correo_claude_v', $this->v() + 1);
            }
        } catch (\Throwable $e) {
        }
    }
}
