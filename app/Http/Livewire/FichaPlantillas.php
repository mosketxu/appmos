<?php

namespace App\Http\Livewire;

use App\Models\FichaPlantilla;
use Livewire\Component;

/** Plantillas de ficha (comunes a todas las entidades): subapartados y campos. */
class FichaPlantillas extends Component
{
    public ?int $editId = null;
    public string $nombre = '';
    public string $descripcion = '';
    public array $secciones = [];

    protected function autorizar(): void
    {
        abort_unless(auth()->user()?->can('entidades.editar'), 403);
    }

    public function nueva(): void
    {
        $this->autorizar();
        $this->reset(['nombre', 'descripcion', 'secciones']);
        $this->resetErrorBag();
        $this->editId = 0;
        $this->anadirSeccion();
    }

    public function editar(int $id): void
    {
        $this->autorizar();
        $p = FichaPlantilla::findOrFail($id);
        $this->resetErrorBag();
        $this->editId = $p->id;
        $this->nombre = $p->nombre;
        $this->descripcion = (string) $p->descripcion;
        $this->secciones = $p->secciones;
    }

    public function cancelar(): void
    {
        $this->editId = null;
    }

    public function anadirSeccion(): void
    {
        $this->secciones[] = ['clave' => '', 'nombre' => '', 'repetible' => false, 'campos' => [['clave' => '', 'etiqueta' => '', 'tipo' => 'texto', 'opciones' => '']]];
    }

    public function anadirCampo(int $s): void
    {
        $this->secciones[$s]['campos'][] = ['clave' => '', 'etiqueta' => '', 'tipo' => 'texto', 'opciones' => ''];
    }

    public function quitarSeccion(int $s): void
    {
        unset($this->secciones[$s]);
        $this->secciones = array_values($this->secciones);
    }

    public function quitarCampo(int $s, int $c): void
    {
        unset($this->secciones[$s]['campos'][$c]);
        $this->secciones[$s]['campos'] = array_values($this->secciones[$s]['campos']);
    }

    public function mover(int $s, int $c, int $paso): void
    {
        $campos = $this->secciones[$s]['campos'];
        if (isset($campos[$c], $campos[$c + $paso])) {
            [$campos[$c], $campos[$c + $paso]] = [$campos[$c + $paso], $campos[$c]];
            $this->secciones[$s]['campos'] = $campos;
        }
    }

    public function guardar(): void
    {
        $this->autorizar();
        $this->validate(['nombre' => 'required|string|max:120', 'descripcion' => 'nullable|string|max:500'], ['nombre.required' => 'Ponle nombre a la plantilla.']);
        $secciones = FichaPlantilla::normalizar($this->secciones);
        if (! $secciones) {
            $this->addError('nombre', 'Añade al menos un subapartado con nombre.');

            return;
        }
        $p = $this->editId ? FichaPlantilla::findOrFail($this->editId) : new FichaPlantilla();
        $p->nombre = trim($this->nombre);
        $p->descripcion = trim($this->descripcion) ?: null;
        if ($p->secciones != $secciones) {
            $p->secciones = $secciones;
        }
        $p->save();
        $this->editId = null;
        $this->dispatch('notify', 'Plantilla guardada');
    }

    public function borrar(int $id): void
    {
        $this->autorizar();
        $p = FichaPlantilla::findOrFail($id);
        if (\App\Models\Ficha::withoutGlobalScopes()->where('plantilla_id', $id)->whereNull('deleted_at')->exists()) {
            $this->dispatch('notify', 'No se borra: hay fichas hechas con esta plantilla.');

            return;
        }
        $p->delete();
        $this->editId = null;
    }

    public function render()
    {
        return view('livewire.ficha-plantillas', [
            'plantillas' => FichaPlantilla::orderBy('nombre')->get(),
            'usos' => \App\Models\Ficha::withoutGlobalScopes()->whereNull('deleted_at')->selectRaw('plantilla_id, count(*) n')->groupBy('plantilla_id')->pluck('n', 'plantilla_id'),
            'editar' => auth()->user()->can('entidades.editar'),
        ]);
    }
}
