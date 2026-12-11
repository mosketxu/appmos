<?php

namespace App\Http\Livewire\Concerns;

use App\Models\CorreoBoton;
use App\Support\CorreoPropuestas;
use App\Support\GraphMail;

/** Botones propios de ✉ Correo (5-dic-2026): marcar leído, mover, reenviar o correo nuevo. Cada usuario ve y toca solo los suyos. */
trait BotonesCorreo
{
    public bool $editandoBotones = false;
    public ?int $bId = null;             // botón que se está editando (null = nuevo)
    public string $btNombre = '';
    public bool $btLeido = true;
    public string $btCarpetaId = '';
    public string $btBuscar = '';
    public string $btTipo = '';
    public string $btPara = '';
    public string $btAsunto = '';

    /** Tras pintar la pantalla: se repasan las carpetas de los botones (como mucho cada 12 h). */
    public function aprenderPropuestas(): void
    {
        try {
            CorreoPropuestas::cosechar($this->buzon(), $this->misBotones()->pluck('carpeta_id')->filter()->all());
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** El botón que se propone para cada correo: [id del correo => [botón, motivo]]. */
    protected function propuestas(array $correos, $botones): array
    {
        $porCarpeta = [];
        foreach ($botones as $b) {
            if ($b->carpeta_id && $b->tipo !== 'nuevo') {
                $porCarpeta[$b->carpeta_id] ??= $b;
            }
        }
        if (! $porCarpeta || ! $correos) {
            return [];
        }
        $p = CorreoPropuestas::para($this->buzon());
        $out = [];
        foreach ($correos as $c) {
            $s = $p->sugerir((string) ($c['de'] ?? ''), (string) ($c['asunto'] ?? ''))
                ?? $p->sugerirPorNombre(array_map(fn ($b) => $b->nombre, $porCarpeta), (string) ($c['de'] ?? ''), (string) ($c['asunto'] ?? ''));
            if ($s && isset($porCarpeta[$s['carpeta']])) {
                $out[$c['id']] = ['boton' => $porCarpeta[$s['carpeta']], 'motivo' => $s['motivo']];
            }
        }

        return $out;
    }

    protected function correoPorId(string $id): ?array
    {
        try {
            return collect($this->listaActual($this->idsConConversacion()))->firstWhere('id', $id);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Aceptar la propuesta de un correo (de la lista o el abierto). Si el botón reenvía, solo abre el cuadro. */
    public function aceptarPropuesta(string $id): void
    {
        $c = $this->correoPorId($id) ?? ($id === $this->sel ? $this->mensaje() : null);
        $s = $c ? ($this->propuestas([['id' => $id] + $c], $this->misBotones()->get())[$id] ?? null) : null;
        if (! $s) {
            $this->aviso = 'No hay ninguna propuesta para ese correo.';

            return;
        }
        $b = $s['boton'];
        if ($b->tipo === 'reenviar') {
            if ($id !== $this->sel) {
                $this->seleccionar($id);
            }
            $this->abrirCorreo('reenvio', (string) $b->para, (string) $b->asunto, $b->id);

            return;
        }
        if ($this->aplicarBoton($b, $id)) {
            $this->aviso = '«'.$b->nombre.'»: hecho.';
        }
    }

    /** ✕ en la propuesta del correo abierto. */
    public function rechazarPropuesta(): void
    {
        abort_unless($this->sel, 422);
        $m = $this->mensaje();
        $s = $this->propuestas([['id' => $this->sel] + $m], $this->misBotones()->get())[$this->sel] ?? null;
        if ($s) {
            CorreoPropuestas::vetar($this->buzon(), $s['boton']->carpeta_id, $m['de']);
            $this->aviso = 'No volveré a proponer «'.$s['boton']->nombre.'» para ese remitente.';
        }
    }

    protected function misBotones()
    {
        return CorreoBoton::where('user_id', auth()->id())->orderBy('orden')->orderBy('id');
    }

    /** Pulsar un botón. Los que mandan correo solo abren el cuadro: se envía con los dos pasos de siempre. */
    public function ejecutarBoton(int $id): void
    {
        $b = $this->misBotones()->findOrFail($id);
        if ($b->tipo === 'nuevo') {
            $this->abrirCorreo('nuevo', (string) $b->para, (string) $b->asunto, $b->id);

            return;
        }
        if ($this->marcados) {                               // varios marcados: los botones de archivar actúan sobre todos
            if ($b->tipo === 'reenviar') {
                $this->aviso = 'No se reenvían varios a la vez: quita la selección y reenvía de uno en uno.';

                return;
            }
            $this->aplicarAVarios($b);

            return;
        }
        if (! $this->sel) {
            $this->aviso = 'No hay ningún correo elegido: elige uno y vuelve a pulsar el botón.';

            return;
        }
        if ($b->tipo === 'reenviar') {
            $this->abrirCorreo('reenvio', (string) $b->para, (string) $b->asunto, $b->id);

            return;
        }
        if ($this->aplicarBoton($b, $this->sel)) {
            $this->aviso = '«'.$b->nombre.'»: hecho.';
        }
    }

    protected function aplicarAVarios(CorreoBoton $b): void
    {
        $n = count($this->marcados);
        if ($b->carpeta_id) {
            $this->moverVarios($b->carpeta_id, $b->marcar_leido);
        } else {
            $this->marcarComo(true);
        }
        if (! $this->marcados) {
            $this->aviso = '«'.$b->nombre.'»: hecho en '.$n.($n === 1 ? ' correo.' : ' correos.');
        }
    }

    /** Marca leído y mueve, según el botón. */
    protected function aplicarBoton(CorreoBoton $b, string $id): bool
    {
        try {
            if ($b->marcar_leido) {
                GraphMail::marcarLeido($this->buzon(), $id);
            }
        } catch (\Throwable $e) {
            report($e);
            $this->aviso = 'No se ha podido marcar el correo como leído.';

            return false;
        }
        if ($b->carpeta_id) {
            $this->aviso = '';
            $this->moverId($b->carpeta_id, $id, $b->marcar_leido);
            if ($this->aviso !== '' && $this->aviso !== 'Correo movido.') {
                $this->aviso = 'No se ha podido mover a «'.$b->carpeta.'» (¿se ha borrado o renombrado la carpeta?).';

                return false;
            }
        } else {
            \Illuminate\Support\Facades\Cache::forever('correo_claude_v', $this->v() + 1);
        }

        return true;
    }

    public function alternarEditorBotones(): void
    {
        $this->editandoBotones = ! $this->editandoBotones;
        $this->limpiarBoton();
    }

    public function limpiarBoton(): void
    {
        $this->bId = null;
        $this->btNombre = $this->btCarpetaId = $this->btBuscar = $this->btTipo = $this->btPara = $this->btAsunto = '';
        $this->btLeido = true;
        $this->resetValidation();
    }

    public function editarBoton(int $id): void
    {
        $b = $this->misBotones()->findOrFail($id);
        $this->limpiarBoton();
        $this->bId = $b->id;
        $this->btNombre = $b->nombre;
        $this->btLeido = $b->marcar_leido;
        $this->btCarpetaId = (string) $b->carpeta_id;
        $this->btTipo = (string) $b->tipo;
        $this->btPara = (string) $b->para;
        $this->btAsunto = (string) $b->asunto;
    }

    public function guardarBoton(): void
    {
        $this->validate(['btNombre' => 'required|string|max:40', 'btTipo' => 'in:,reenviar,nuevo', 'btPara' => 'nullable|string|max:2000', 'btAsunto' => 'nullable|string|max:250'],
            ['btNombre.required' => 'Ponle un nombre al botón.']);
        $actual = $this->bId ? $this->misBotones()->findOrFail($this->bId) : null;
        $ruta = null;
        if ($this->btTipo !== 'nuevo' && $this->btCarpetaId !== '') {
            $ruta = collect($this->todasLasCarpetas())->firstWhere('id', $this->btCarpetaId)['ruta']
                ?? ($actual && $actual->carpeta_id === $this->btCarpetaId ? $actual->carpeta : null);
            if ($ruta === null) {
                $this->addError('btCarpetaId', 'Elige la carpeta de la lista.');

                return;
            }
        }
        if ($this->btTipo === '' && ! $ruta && ! $this->btLeido) {
            $this->addError('btNombre', 'El botón no haría nada: marca como leído, elige carpeta o una acción de correo.');

            return;
        }
        if ($this->btTipo !== '' && ! $this->direcciones($this->btPara)) {
            $this->addError('btPara', 'Pon al menos una dirección de destino.');

            return;
        }
        $datos = ['nombre' => trim($this->btNombre), 'marcar_leido' => $this->btTipo !== 'nuevo' && $this->btLeido,
            'carpeta_id' => $ruta ? $this->btCarpetaId : null, 'carpeta' => $ruta, 'tipo' => $this->btTipo ?: null,
            'para' => $this->btTipo ? implode(', ', $this->direcciones($this->btPara)) : null, 'asunto' => $this->btTipo === 'nuevo' ? trim($this->btAsunto) : null];
        $actual ? $actual->update($datos) : CorreoBoton::create($datos + ['user_id' => auth()->id(), 'orden' => (int) $this->misBotones()->max('orden') + 10]);
        $this->limpiarBoton();
    }

    public function borrarBoton(int $id): void
    {
        $this->misBotones()->findOrFail($id)->delete();
        $this->limpiarBoton();
    }

    /** Sube (-1) o baja (+1) un botón en la fila. */
    public function moverBoton(int $id, int $paso): void
    {
        $ids = $this->misBotones()->pluck('id')->all();
        $i = array_search($id, $ids, true);
        $j = $i === false ? -1 : $i + ($paso < 0 ? -1 : 1);
        if (! isset($ids[$j])) {
            return;
        }
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        foreach ($ids as $n => $x) {
            CorreoBoton::whereKey($x)->update(['orden' => ($n + 1) * 10]);
        }
    }
}
