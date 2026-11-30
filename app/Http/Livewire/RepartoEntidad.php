<?php

namespace App\Http\Livewire;

use App\Models\{Entidad, RepartoPersona};
use Livewire\Component;

/** Botón «Reparto» de la ficha de Entidades: etiquetas con iniciales y %, y un modal para repartir la facturación entre personas (tabla relacionada). */
class RepartoEntidad extends Component
{
    public int $entidadId;
    public bool $showModal = false;
    /** Filas del modal: ['persona_id' => id|'', 'porcentaje' => n]. */
    public array $filas = [];
    /** Alta de persona nueva. */
    public string $nuevoNombre = '';
    public string $nuevoIniciales = '';
    public $nuevoRetencion = 0;
    /** Edición de las personas (iniciales y retención). */
    public array $personas = [];

    public function mount(int $entidadId): void
    {
        $this->entidadId = $entidadId;
    }

    protected function puedeEditar(): bool
    {
        return (bool) auth()->user()?->can('entidades.editar');
    }

    public function abrir(): void
    {
        $this->cargar();
        $this->showModal = true;
    }

    protected function cargar(): void
    {
        $this->filas = Entidad::findOrFail($this->entidadId)->repartos()->orderBy('id')->get()
            ->map(fn ($r) => ['persona_id' => $r->persona_id, 'porcentaje' => $r->porcentaje + 0])->all();
        $this->personas = RepartoPersona::orderBy('nombre')->get()->mapWithKeys(fn ($p) => [$p->id => ['nombre' => $p->nombre, 'iniciales' => $p->iniciales, 'retencion' => $p->retencion + 0]])->all();
    }

    public function anadirFila(): void
    {
        $this->filas[] = ['persona_id' => '', 'porcentaje' => ''];
    }

    public function quitarFila(int $i): void
    {
        unset($this->filas[$i]);
        $this->filas = array_values($this->filas);
    }

    public function guardar(): void
    {
        if (! $this->puedeEditar()) {
            return;
        }
        $this->validate([
            'filas.*.persona_id' => 'required|exists:reparto_personas,id|distinct',
            'filas.*.porcentaje' => 'required|numeric|min:0|max:100',
        ], [
            'filas.*.persona_id.required' => 'Elige la persona.', 'filas.*.persona_id.distinct' => 'Esa persona está repetida.',
            'filas.*.porcentaje.required' => 'Pon el %.', 'filas.*.porcentaje.numeric' => 'El % tiene que ser un número.',
            'filas.*.porcentaje.max' => 'Máximo 100 %.', 'filas.*.porcentaje.min' => 'El % no puede ser negativo.',
        ]);
        $ent = Entidad::findOrFail($this->entidadId);
        $ids = collect($this->filas)->pluck('persona_id')->map(fn ($v) => (int) $v)->all();
        $ent->repartos()->whereNotIn('persona_id', $ids)->delete();
        foreach ($this->filas as $f) {
            if ((float) $f['porcentaje'] > 0) {
                $ent->repartos()->updateOrCreate(['persona_id' => (int) $f['persona_id']], ['porcentaje' => (float) $f['porcentaje']]);
            } else {
                $ent->repartos()->where('persona_id', (int) $f['persona_id'])->delete();
            }
        }
        $this->showModal = false;
    }

    public function crearPersona(): void
    {
        if (! $this->puedeEditar()) {
            return;
        }
        $this->validate([
            'nuevoNombre' => 'required|string|max:80', 'nuevoIniciales' => 'nullable|string|max:6', 'nuevoRetencion' => 'nullable|numeric|min:0|max:100',
        ], ['nuevoNombre.required' => 'Pon el nombre de la persona.']);
        $p = RepartoPersona::nueva($this->nuevoNombre, $this->nuevoIniciales, (float) ($this->nuevoRetencion ?: 0));
        $this->filas[] = ['persona_id' => $p->id, 'porcentaje' => ''];
        $this->reset('nuevoNombre', 'nuevoIniciales', 'nuevoRetencion');
        $this->personas = RepartoPersona::orderBy('nombre')->get()->mapWithKeys(fn ($x) => [$x->id => ['nombre' => $x->nombre, 'iniciales' => $x->iniciales, 'retencion' => $x->retencion + 0]])->all();
    }

    /** Guarda iniciales y retención de las personas editadas (el nombre solo se cambia aquí; la clave de los scripts no cambia). */
    public function guardarPersonas(): void
    {
        if (! $this->puedeEditar()) {
            return;
        }
        $this->validate([
            'personas.*.nombre' => 'required|string|max:80', 'personas.*.iniciales' => 'required|string|max:6', 'personas.*.retencion' => 'nullable|numeric|min:0|max:100',
        ]);
        foreach ($this->personas as $id => $d) {
            RepartoPersona::whereKey($id)->update(['nombre' => trim($d['nombre']), 'iniciales' => mb_strtoupper(trim($d['iniciales'])), 'retencion' => (float) ($d['retencion'] ?: 0)]);
        }
    }

    public function render()
    {
        $repartos = Entidad::findOrFail($this->entidadId)->repartos()->with('persona')->where('porcentaje', '>', 0)->orderBy('id')->get();

        return view('livewire.reparto-entidad', [
            'repartos' => $repartos,
            'catalogo' => RepartoPersona::orderBy('nombre')->get(),
            'suma' => collect($this->filas)->sum(fn ($f) => is_numeric($f['porcentaje'] ?? null) ? (float) $f['porcentaje'] : 0),
            'editar' => $this->puedeEditar(),
        ]);
    }
}
